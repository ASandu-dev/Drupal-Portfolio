<?php

declare(strict_types=1);

namespace Drupal\x402_paywall\Hook;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\x402_paywall\Service\FieldDefinitionProvider;

/**
 * Prevents anonymous JSON:API access to protected article bodies.
 */
final class FieldAccessHooks {

  public function __construct(
    private readonly RouteMatchInterface $routeMatch,
    private readonly ConfigFactoryInterface $configFactory,
  ) {
  }

  /**
   * Implements hook_entity_field_access().
   */
  #[Hook('entity_field_access')]
  public function entityFieldAccess(string $operation, FieldDefinitionInterface $field_definition, AccountInterface $account, ?FieldItemListInterface $items = NULL): AccessResultInterface {
    if ($operation !== 'view'
      || $field_definition->getTargetEntityTypeId() !== 'node'
      || $field_definition->getName() !== 'body'
      || !$account->isAnonymous()) {
      return AccessResult::neutral();
    }

    $bundle = $field_definition->getTargetBundle();
    $bundles = $this->configFactory->get('x402_paywall.settings')->get('bundles') ?? [];
    if (!is_string($bundle) || !is_array($bundles) || empty($bundles[$bundle])) {
      return AccessResult::neutral();
    }

    $route = $this->routeMatch->getRouteObject();
    if ($route === NULL || $route->getDefault('_is_jsonapi') !== TRUE) {
      return AccessResult::neutral();
    }

    return AccessResult::forbidden('Protected x402 content is not exposed to anonymous JSON:API requests.')
      ->addCacheContexts(['route', 'user.permissions']);
  }

}
