<?php

declare(strict_types=1);

namespace Drupal\x402_paywall\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\node\NodeInterface;
use Drupal\path_alias\AliasManagerInterface;

/**
 * Resolves eligible, published, protected nodes from enabled bundles.
 */
final class ContentResolver {

  private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly AliasManagerInterface $aliasManager,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly NetworkPolicy $networkPolicy,
  ) {
  }

  /**
   * Returns enabled bundle ids.
   *
   * @return string[]
   *   The enabled bundle ids.
   */
  public function enabledBundles(): array {
    $bundles = $this->configFactory->get('x402_paywall.settings')->get('bundles') ?? [];
    if (!is_array($bundles)) {
      return [];
    }
    return array_values(array_map('strval', array_keys(array_filter($bundles, static fn ($value): bool => (bool) $value))));
  }

  /**
   * Returns all catalogue-eligible nodes, newest first.
   *
   * @return \Drupal\node\NodeInterface[]
   *   The eligible nodes.
   */
  public function catalogue(): array {
    $bundles = $this->enabledBundles();
    if ($bundles === []) {
      return [];
    }

    $storage = $this->entityTypeManager->getStorage('node');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', $bundles, 'IN')
      ->condition('status', 1)
      ->condition(FieldDefinitionProvider::PROTECTED, 1)
      ->condition(FieldDefinitionProvider::STATUS, 'active')
      ->sort('created', 'DESC')
      ->execute();

    $nodes = [];
    foreach ($storage->loadMultiple($ids) as $node) {
      if ($node instanceof NodeInterface && $this->isEligible($node)) {
        $nodes[] = $node;
      }
    }
    return $nodes;
  }

  /**
   * Resolves an identifier to an eligible node, or NULL.
   */
  public function resolve(string $identifier): ?NodeInterface {
    $storage = $this->entityTypeManager->getStorage('node');
    $node = NULL;

    if (ctype_digit($identifier)) {
      $node = $storage->load((int) $identifier);
    }
    elseif (preg_match(self::UUID_PATTERN, $identifier) === 1) {
      $matches = $storage->loadByProperties(['uuid' => $identifier]);
      $node = $matches === [] ? NULL : reset($matches);
    }
    else {
      $articlePrefix = RoutePath::normalise((string) ($this->configFactory->get('x402_paywall.settings')->get('article_prefix') ?? ''), '/x402/content');
      foreach ([$articlePrefix . '/' . $identifier, '/' . $identifier] as $alias) {
        $path = $this->aliasManager->getPathByAlias($alias);
        if (preg_match('#^/node/(\d+)$#', $path, $parts) === 1) {
          $node = $storage->load((int) $parts[1]);
          break;
        }
      }
    }

    if (!$node instanceof NodeInterface) {
      return NULL;
    }
    return $this->isEligible($node) ? $node : NULL;
  }

  /**
   * Returns a safe catalogue payload item without body content.
   *
   * @return array<string, mixed>
   *   The catalogue item.
   */
  public function catalogueItem(NodeInterface $node): array {
    $config = $this->configFactory->get('x402_paywall.settings');
    $articlePrefix = RoutePath::normalise((string) ($config->get('article_prefix') ?? ''), '/x402/content');
    $asset = $config->get('asset');
    return [
      'id' => (int) $node->id(),
      'identifier' => $node->uuid(),
      'title' => $node->getTitle(),
      'description' => $this->description($node),
      'price' => $this->price($node),
      'network' => $this->networkPolicy->network(),
      'asset' => is_string($asset) && $asset !== '' ? $asset : NULL,
      'endpoint' => $articlePrefix . '/' . rawurlencode($node->uuid()),
      'published' => $node->isPublished(),
      'status' => $this->status($node),
    ];
  }

  /**
   * Returns a safe plain-text description without reading the body.
   */
  public function description(NodeInterface $node): string {
    foreach (['field_excerpt', 'field_description', 'field_summary'] as $fieldName) {
      if (!$node->hasField($fieldName) || $node->get($fieldName)->isEmpty()) {
        continue;
      }
      $value = $this->propertyValue($node, $fieldName);
      if (is_string($value) && trim($value) !== '') {
        return trim(strip_tags($value));
      }
    }
    return '';
  }

  /**
   * Returns the node price override, or the configured default.
   */
  public function price(NodeInterface $node): int {
    if ($node->hasField(FieldDefinitionProvider::PRICE) && !$node->get(FieldDefinitionProvider::PRICE)->isEmpty()) {
      $value = (int) ($this->propertyValue($node, FieldDefinitionProvider::PRICE) ?? 0);
      if ($value > 0) {
        return $value;
      }
    }
    return max(1, (int) ($this->configFactory->get('x402_paywall.settings')->get('default_price') ?? 20000));
  }

  /**
   * Returns the stored paywall status.
   */
  public function status(NodeInterface $node): string {
    if ($node->hasField(FieldDefinitionProvider::STATUS) && !$node->get(FieldDefinitionProvider::STATUS)->isEmpty()) {
      return (string) ($this->propertyValue($node, FieldDefinitionProvider::STATUS) ?? '');
    }
    return '';
  }

  /**
   * Reads a field item's raw property value without typed-data wrappers.
   */
  private function propertyValue(NodeInterface $node, string $fieldName): mixed {
    if (!$node->hasField($fieldName) || $node->get($fieldName)->isEmpty()) {
      return NULL;
    }
    $item = $node->get($fieldName)->first();
    if ($item === NULL) {
      return NULL;
    }
    $values = $item->getValue();
    return is_array($values) ? ($values['value'] ?? NULL) : NULL;
  }

  /**
   * Applies bundle, publication, protection, status and view constraints.
   */
  private function isEligible(NodeInterface $node): bool {
    if (!in_array($node->bundle(), $this->enabledBundles(), TRUE)
      || !$node->isPublished()
      || !$node->hasField(FieldDefinitionProvider::PROTECTED)
      || !(bool) ($this->propertyValue($node, FieldDefinitionProvider::PROTECTED) ?? FALSE)
      || $this->status($node) !== 'active') {
      return FALSE;
    }

    $anonymous = $this->entityTypeManager->getStorage('user')->load(0);
    return $anonymous !== NULL && $node->access('view', $anonymous);
  }

}
