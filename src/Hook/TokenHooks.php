<?php

declare(strict_types=1);

namespace Drupal\leap_smartpaths\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\leap_smartpaths\SmartPathsService;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Token hook implementations for Leap Smart Paths.
 */
final class TokenHooks {

  use StringTranslationTrait;

  /**
   * Constructs a TokenHooks object.
   *
   * @param \Drupal\leap_smartpaths\SmartPathsService $smartPaths
   *   The Smart Paths service.
   */
  public function __construct(
    #[Autowire(service: 'leap_smartpaths.logic')]
    private readonly SmartPathsService $smartPaths,
  ) {}

  /**
   * Implements hook_token_info().
   */
  #[Hook('token_info')]
  public function tokenInfo(): array {
    $token_info = [
      'parent_path' => [
        'name' => $this->t('Parent Paths'),
        'description' => $this->t('Build path from selected parent node. (Custom)'),
      ],
      'optional_title' => [
        'name' => $this->t('Optional Title'),
        'description' => $this->t('Create path from either the optional field or node title. (Custom)'),
      ],
    ];

    return [
      'types' => [
        'node' => [
          'name' => $this->t('Nodes'),
          'description' => $this->t('Tokens related to the current node.'),
          'needs-data' => 'node',
        ],
      ],
      'tokens' => [
        'node' => $token_info,
      ],
    ];
  }

  /**
   * Implements hook_tokens().
   *
   * NOTE: For `[node:parent_path]` to preserve its forward slashes during
   * generation (rather than converting them to hyphens), 'parent_path' MUST
   * be added to the pathauto 'safe_tokens' configuration array. This module
   * registers it on install; see _leap_smartpaths_register_safe_token().
   */
  #[Hook('tokens')]
  public function tokens(string $type, array $tokens, array $data, array $options, BubbleableMetadata $bubbleable_metadata): array {
    $replacements = [];

    if ($type === 'node' && !empty($data['node']) && $data['node'] instanceof NodeInterface) {
      $node = $data['node'];

      foreach ($tokens as $name => $original) {
        if ($name === 'parent_path') {
          $path = $this->smartPaths->buildParentPagePath(NULL, $node, $options, $bubbleable_metadata);
          if ($path) {
            $replacements[$original] = $path;
          }
        }
        elseif ($name === 'optional_title') {
          $bubbleable_metadata->addCacheableDependency($node);
          $title = $this->smartPaths->buildPageTitle($node, $options);
          if ($title) {
            $replacements[$original] = $title;
          }
        }
      }
    }

    return $replacements;
  }

}
