<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_smartpaths\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\pathauto\Entity\PathautoPattern;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests nested aliases, state prefixes and the opt-out cascade guard.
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
    $this->installEntitySchema('path_alias');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['filter', 'node', 'pathauto', 'leap_smartpaths']);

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
      'path' => ['pathauto' => TRUE],
    ]);
    $node->save();
    return $node;
  }

  /**
   * Returns the stored alias for a node.
   */
  private function aliasOf(NodeInterface $node): string {
    $this->container->get('entity_type.manager')->getStorage('path_alias')->resetCache();
    return $this->container->get('path_alias.manager')->getAliasByPath('/node/' . $node->id());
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

}
