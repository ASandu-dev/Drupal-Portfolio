<?php

declare(strict_types=1);

namespace Drupal\x402_content\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\node\NodeInterface;
use Drupal\path_alias\AliasManagerInterface;

/**
 * Resolves public blog posts by id, UUID or alias.
 */
final class ArticleResolver {

  private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly AliasManagerInterface $aliasManager,
    private readonly AccountInterface $currentUser,
  ) {
  }

  /**
   * Resolves an identifier to a blog post the current account may view.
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
      foreach (['/blog/' . $identifier, '/' . $identifier] as $alias) {
        $path = $this->aliasManager->getPathByAlias($alias);
        if (preg_match('#^/node/(\d+)$#', $path, $parts) === 1) {
          $node = $storage->load((int) $parts[1]);
          break;
        }
      }
    }

    return $this->filter($node);
  }

  /**
   * Returns all published blog posts the current account may view.
   *
   * @return \Drupal\node\NodeInterface[]
   *   Nodes ordered by creation time, newest first.
   */
  public function catalog(): array {
    $storage = $this->entityTypeManager->getStorage('node');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', 'blog_post')
      ->condition('status', 1)
      ->sort('created', 'DESC')
      ->execute();

    $nodes = [];
    foreach ($storage->loadMultiple($ids) as $node) {
      $visible = $this->filter($node);
      if ($visible !== NULL) {
        $nodes[] = $visible;
      }
    }
    return $nodes;
  }

  /**
   * Applies the shared bundle, publication and view-access constraints.
   */
  private function filter(?NodeInterface $node): ?NodeInterface {
    if ($node === NULL || $node->bundle() !== 'blog_post' || !$node->isPublished() || !$node->access('view', $this->currentUser)) {
      return NULL;
    }
    return $node;
  }

}
