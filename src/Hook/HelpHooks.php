<?php

declare(strict_types=1);

namespace Drupal\leap_smartpaths\Hook;

use Drupal\Component\Utility\Html;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Help hook implementations for Leap Smart Paths.
 */
final class HelpHooks {

  use StringTranslationTrait;

  /**
   * Constructs a HelpHooks object.
   *
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleExtensionList
   *   The module extension list service.
   */
  public function __construct(
    private readonly ModuleExtensionList $moduleExtensionList,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name !== 'help.page.leap_smartpaths') {
      return '';
    }

    $module_path = $this->moduleExtensionList->getPath('leap_smartpaths');
    $command = "drush recipe $module_path/recipes/leap_smartpaths";

    $output = '<h3>' . $this->t('About') . '</h3>';
    $output .= '<p>' . $this->t('The Splash Frog Smart Paths module enables robust nested URL path functionality for nodes using parent content references, making it easy to create hierarchical site structures.') . '</p>';
    $output .= '<h3>' . $this->t('Installation Instructions') . '</h3>';
    $output .= '<p>' . $this->t('To configure the required parent content fields on your nodes, you must run the following Drush command from your project root:') . '</p>';
    $output .= '<pre><code>' . Html::escape($command) . '</code></pre>';
    $output .= '<h3>' . $this->t('Custom Tokens') . '</h3>';
    $output .= '<p>' . $this->t('The module provides two custom tokens for use in Pathauto patterns:') . '</p>';
    $output .= '<ul>';
    $output .= '<li><code>[node:parent_path]</code>: ' . $this->t('Recursively builds the URL prefix by traversing up the "Parent Page" (field_parent_content) entity reference chain.') . '</li>';
    $output .= '<li><code>[node:optional_title]</code>: ' . $this->t('Uses the "Optional Path" (field_optional_path) if provided, otherwise falls back to the standard node title. This allows editors to have long page titles but short URL slugs.') . '</li>';
    $output .= '</ul>';
    $output .= '<h3>' . $this->t('Automated Alias Updates') . '</h3>';
    $output .= '<p>' . $this->t("When a parent node's alias is updated, the module automatically cascades the change down to all of its children, ensuring the entire hierarchical URL structure remains consistent.") . '</p>';
    $output .= '<h3>' . $this->t('Configuration & Ignored States') . '</h3>';
    $output .= '<p>' . $this->t('Site administrators can configure which Workflow States (e.g., Draft, Archived) should be ignored by the Smart Paths engine. An ignored node will not update its URL when its parent moves, nor will moving a parent into an ignored state trigger updates to its children. To configure this, visit the <a href=":url">Smart Paths Settings page</a>.', [
      ':url' => Url::fromRoute('leap_smartpaths.settings')->toString(),
    ]) . '</p>';
    $output .= '<h3>' . $this->t('Smart Paths Service') . '</h3>';
    $output .= '<p>' . $this->t('Developers can access the URL generation and bulk-update logic via the <code>leap_smartpaths.logic</code> service.') . '</p>';

    return $output;
  }

}
