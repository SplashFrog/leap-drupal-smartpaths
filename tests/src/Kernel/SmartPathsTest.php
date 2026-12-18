<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_smartpaths\Kernel;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\pathauto\Entity\PathautoPattern;
use Drupal\pathauto\PathautoState;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests nested aliases, state prefixes, non-node entities and cache tags.
 */
#[Group('leap_smartpaths')]
#[RunTestsInSeparateProcesses]
final class SmartPathsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'node',
    'taxonomy',
    'path',
    'path_alias',
    'token',
    'pathauto',
    'views',
    'leap_smartpaths',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('path_alias');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'filter', 'node', 'pathauto', 'leap_smartpaths']);

    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_parent_content',
      'entity_type' => 'node',
      'type' => 'entity_reference',
      'settings' => ['target_type' => 'node'],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_parent_content',
      'entity_type' => 'node',
      'bundle' => 'page',
    ])->save();

    $safe_tokens = $this->config('pathauto.settings')->get('safe_tokens');
    $safe_tokens[] = 'parent_path';
    $this->config('pathauto.settings')->set('safe_tokens', $safe_tokens)->save();

    PathautoPattern::create([
      'id' => 'smart_paths',
      'label' => 'Smart paths',
      'type' => 'canonical_entities:node',
      'pattern' => '[node:parent_path]/[node:optional_title]',
    ])->save();
  }

  /**
   * Creates a page, optionally under a parent.
   */
  private function createPage(string $title, ?NodeInterface $parent = NULL): NodeInterface {
    $node = Node::create([
      'type' => 'page',
      'title' => $title,
      'field_parent_content' => $parent?->id(),
      'path' => ['pathauto' => PathautoState::CREATE],
    ]);
    $node->save();
    return $node;
  }

  /**
   * Returns the stored alias for an entity.
   */
  private function aliasOf(EntityInterface $entity): string {
    $this->container->get('entity_type.manager')->getStorage('path_alias')->resetCache();
    $source = '/' . $entity->toUrl()->getInternalPath();
    $this->container->get('path_alias.manager')->cacheClear($source);
    return $this->container->get('path_alias.manager')->getAliasByPath($source);
  }

  /**
   * Nested aliases are built and cascade when the parent is renamed.
   */
  public function testNestedAliasCascades(): void {
    $parent = $this->createPage('Services');
    $child = $this->createPage('Consulting', $parent);
    $this->assertSame('/services/consulting', $this->aliasOf($child));

    $parent->setTitle('Offerings')->save();
    $this->assertSame('/offerings', $this->aliasOf($parent));
    $this->assertSame('/offerings/consulting', $this->aliasOf($child));
  }

  /**
   * A parent in an opted-out state does not cascade to its children.
   */
  public function testOptedOutParentDoesNotCascade(): void {
    $this->config('leap_smartpaths.settings')
      ->set('opt_out_states', ['core__unpublished'])
      ->save();

    $parent = $this->createPage('Services');
    $child = $this->createPage('Consulting', $parent);

    $parent->setUnpublished()->setTitle('Offerings')->save();
    $this->assertSame('/offerings', $this->aliasOf($parent));
    $this->assertSame('/services/consulting', $this->aliasOf($child));
  }

  /**
   * State prefixes are added, swapped and removed without stacking.
   */
  public function testStatePrefix(): void {
    $this->config('leap_smartpaths.settings')
      ->set('state_prefixes', [
        ['state_id' => 'core__unpublished', 'prefix' => 'archived'],
      ])
      ->save();
    $service = $this->container->get('leap_smartpaths.logic');

    $node = $this->createPage('Report');
    $node->setUnpublished();
    $this->assertSame('/archived/report', $service->applyStatePrefix('/report', $node));
    $this->assertSame('/archived/report', $service->applyStatePrefix('/archived/report', $node));

    $node->setPublished();
    $this->assertSame('/report', $service->applyStatePrefix('/archived/report', $node));
  }

  /**
   * Pathauto alias alter finds non-node entities whose data key differs.
   */
  public function testNonNodePathautoStatePrefix(): void {
    $this->config('leap_smartpaths.settings')
      ->set('state_prefixes', [
        ['state_id' => 'core__unpublished', 'prefix' => 'archived'],
      ])
      ->save();

    Vocabulary::create(['vid' => 'tags', 'name' => 'Tags'])->save();
    PathautoPattern::create([
      'id' => 'tags',
      'label' => 'Tags',
      'type' => 'canonical_entities:taxonomy_term',
      'pattern' => '[term:name]',
    ])->save();

    $term = Term::create([
      'vid' => 'tags',
      'name' => 'Legacy',
      'status' => FALSE,
      'path' => ['pathauto' => PathautoState::CREATE],
    ]);
    $term->save();
    $this->assertSame('/archived/legacy', $this->aliasOf($term));

    $term->setPublished()->save();
    $this->assertSame('/legacy', $this->aliasOf($term));
  }

  /**
   * Uniquify resolves canonical source paths and handles entities without one.
   */
  public function testUniquifyUsesCanonicalSourcePath(): void {
    $this->config('leap_smartpaths.settings')
      ->set('state_prefixes', [
        ['state_id' => 'core__unpublished', 'prefix' => 'archived'],
      ])
      ->save();

    $vocabulary = Vocabulary::create(['vid' => 'tags', 'name' => 'Tags']);
    $vocabulary->save();

    // Taxonomy term canonical path is /taxonomy/term/{id}, not
    // /taxonomy_term/{id}.
    $term = Term::create([
      'vid' => 'tags',
      'name' => 'Legacy',
      'status' => FALSE,
      'path' => [
        'alias' => '/legacy',
        'pathauto' => PathautoState::SKIP,
      ],
    ]);
    $term->save();
    $this->assertSame('/archived/legacy', $this->aliasOf($term));

    // Re-saving the same term with an unprefixed manual alias should keep its
    // own /archived/legacy alias rather than colliding with itself (-0).
    $reloaded = Term::load($term->id());
    $reloaded->get('path')->alias = '/legacy';
    $reloaded->save();
    $this->assertSame('/archived/legacy', $this->aliasOf($reloaded));

    // A different entity requesting the same alias must still be uniquified.
    $other = Term::create([
      'vid' => 'tags',
      'name' => 'Legacy Two',
      'status' => FALSE,
      'path' => [
        'alias' => '/legacy',
        'pathauto' => PathautoState::SKIP,
      ],
    ]);
    $other->save();
    $this->assertSame('/archived/legacy-0', $this->aliasOf($other));

    // Entities without a canonical link template fall back without throwing.
    $service = $this->container->get('leap_smartpaths.logic');
    $fallback_alias = '/archived/legacy';
    $service->uniquifyAlias($fallback_alias, $vocabulary);
    $this->assertSame('/archived/legacy-1', $fallback_alias);
  }

  /**
   * Resolving [node:parent_path] bubbles cache tags for all ancestor nodes.
   */
  public function testParentPathTokenBubblesAncestorCacheTags(): void {
    $grandparent = $this->createPage('Company');
    $parent = $this->createPage('Services', $grandparent);
    $child = $this->createPage('Consulting', $parent);

    $metadata = new BubbleableMetadata();
    $token_service = $this->container->get('token');
    $result = $token_service->replace('[node:parent_path]', ['node' => $child], [], $metadata);

    $this->assertSame('company/services', $result);
    $tags = $metadata->getCacheTags();
    $this->assertContains('node:' . $child->id(), $tags);
    $this->assertContains('node:' . $parent->id(), $tags);
    $this->assertContains('node:' . $grandparent->id(), $tags);

    $title_metadata = new BubbleableMetadata();
    $title_result = $token_service->replace('[node:optional_title]', ['node' => $child], [], $title_metadata);
    $this->assertSame('consulting', $title_result);
    $this->assertContains('node:' . $child->id(), $title_metadata->getCacheTags());
  }

}
