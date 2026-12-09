<?php

declare(strict_types=1);

namespace Drupal\x402_content\Hook;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Limits anonymous JSON:API exposure of blog post bodies.
 */
final class FieldAccessHooks {

  public function __construct(
    private readonly RouteMatchInterface $routeMatch,
  ) {
  }

  /**
   * Implements hook_entity_field_access().
   *
   * This only denies anonymous JSON:API view access to the body field of blog
   * posts. HTML rendering and all write operations are unaffected.
   */
  #[Hook('entity_field_access')]
  public function entityFieldAccess(string $operation, FieldDefinitionInterface $field_definition, AccountInterface $account, ?FieldItemListInterface $items = NULL): AccessResultInterface {
    if ($operation !== 'view'
      || $field_definition->getTargetEntityTypeId() !== 'node'
      || $field_definition->getName() !== 'body'
      || $field_definition->getTargetBundle() !== 'blog_post'
      || !$account->isAnonymous()) {
      return AccessResult::neutral();
    }

    $route = $this->routeMatch->getRouteObject();
    if ($route === NULL || $route->getDefault('_is_jsonapi') !== TRUE) {
      return AccessResult::neutral();
    }

    return AccessResult::forbidden('Blog post bodies are not exposed to anonymous JSON:API requests.')
      ->addCacheContexts(['route', 'user.permissions']);
  }

}
