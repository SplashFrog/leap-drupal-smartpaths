<?php

declare(strict_types=1);

namespace Drupal\leap_smartpaths\Hook;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\leap_smartpaths\SmartPathsService;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Entity and Pathauto hook implementations for Leap Smart Paths.
 */
final class EntityHooks {

  /**
   * Constructs an EntityHooks object.
   *
   * @param \Drupal\leap_smartpaths\SmartPathsService $smartPaths
   *   The Smart Paths service.
   */
  public function __construct(
    #[Autowire(service: 'leap_smartpaths.logic')]
    private readonly SmartPathsService $smartPaths,
  ) {}

  /**
   * Implements hook_pathauto_alias_alter().
   *
   * Applies state-based prefixes (e.g. /archived) and delegates cascading
   * updates for hierarchical nodes.
   */
  #[Hook('pathauto_alias_alter')]
  public function pathautoAliasAlter(string &$alias, array &$context): void {
    // Identify the entity being processed by Pathauto. $context['data'] is
    // keyed by token type (e.g. 'term', 'canvas_page'), not $context['module'].
    $entity = NULL;
    foreach ($context['data'] ?? [] as $item) {
      if ($item instanceof ContentEntityInterface) {
        $entity = $item;
        break;
      }
    }

    if ($entity === NULL) {
      return;
    }

    // Apply the configured state prefix (e.g. /archived) to the alias. This
    // works for any content entity (Node, Media, etc.) that uses Pathauto.
    $alias = $this->smartPaths->applyStatePrefix($alias, $entity);

    // The following cascading logic is specifically for hierarchical
    // structures. Currently, only Nodes use the field_parent_content field.
    if (!$entity instanceof NodeInterface || $context['op'] !== 'update') {
      return;
    }

    // A parent in an opted-out state does not cascade to its children.
    if ($this->smartPaths->isStateOptedOut($entity)) {
      return;
    }

    $node_alias = $entity->get('path')->alias;
    $node_source = '/node/' . $entity->id();

    // If the alias hasn't changed or is just the raw system path, there's
    // nothing new to cascade down to children.
    if ($node_alias === $node_source || $node_alias === $alias) {
      return;
    }

    // The parent's URL has definitively changed (structurally).
    // Cascade the update downwards to all children recursively.
    $this->smartPaths->updateChildrenAliases($entity);
  }

  /**
   * Implements hook_entity_presave().
   *
   * Enforces state-based alias prefixes for manual aliases (where Pathauto
   * is disabled or the user has manually edited the alias field).
   */
  #[Hook('entity_presave')]
  public function entityPresave(EntityInterface $entity): void {
    // Support any content entity (Node, Media, Term, etc.) with a path field.
    if (!$entity instanceof ContentEntityInterface || !$entity->hasField('path')) {
      return;
    }

    $path_item = $entity->get('path')->first();

    // Only process if the path item exists and has a manual alias.
    if ($path_item && !empty($path_item->alias)) {
      $current_alias = $path_item->alias;

      // Clean and decorate the manual alias based on the current state.
      $new_alias = $this->smartPaths->applyStatePrefix($current_alias, $entity);

      // Update the entity property if a change is required.
      if ($current_alias !== $new_alias) {
        $this->smartPaths->uniquifyAlias($new_alias, $entity);
        $path_item->alias = $new_alias;
      }
    }
  }

}
