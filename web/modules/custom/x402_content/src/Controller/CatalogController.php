<?php

declare(strict_types=1);

namespace Drupal\x402_content\Controller;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\node\NodeInterface;
use Drupal\path_alias\AliasManagerInterface;
use Drupal\taxonomy\TermInterface;
use Drupal\x402_content\Service\ArticleResolver;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Returns the signed, no-store AI content catalog.
 */
final class CatalogController implements ContainerInjectionInterface {

  public function __construct(
    private readonly ArticleResolver $resolver,
    private readonly AliasManagerInterface $aliasManager,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('x402_content.article_resolver'),
      $container->get('path_alias.manager'),
    );
  }

  /**
   * Builds the catalog response.
   */
  public function catalog(): JsonResponse {
    $data = [];
    foreach ($this->resolver->catalog() as $node) {
      $data[] = $this->buildData($node);
    }
    return $this->response(['data' => $data, 'meta' => ['count' => count($data)]]);
  }

  /**
   * Builds one catalog item without any body content.
   *
   * @return array<string, mixed>
   *   The item payload.
   */
  private function buildData(NodeInterface $node): array {
    $alias = $this->aliasManager->getAliasByPath('/node/' . $node->id());
    return [
      'id' => (int) $node->id(),
      'uuid' => $node->uuid(),
      'alias' => $alias,
      'slug' => substr($alias, (int) strrpos($alias, '/') + 1),
      'title' => $node->getTitle(),
      'published' => $this->published($node),
      'excerpt' => $this->excerpt($node),
      'reading_time' => $this->readingTime($node),
      'tags' => $this->tags($node),
    ];
  }

  /**
   * Returns the ISO 8601 publication date.
   */
  private function published(NodeInterface $node): string {
    $value = $this->fieldValue($node, 'field_published_date');
    if (is_string($value) && $value !== '') {
      $timestamp = strtotime($value);
      return $timestamp !== FALSE ? gmdate('c', $timestamp) : $value;
    }
    return gmdate('c', (int) $node->getCreatedTime());
  }

  /**
   * Returns the stored excerpt.
   *
   * The catalogue must never contain body text, so the excerpt is taken only
   * from the dedicated `field_excerpt` field. When that field is empty the
   * catalogue reports an empty excerpt rather than deriving one from the body.
   */
  private function excerpt(NodeInterface $node): string {
    $value = $this->fieldValue($node, 'field_excerpt');
    if (is_string($value) && trim($value) !== '') {
      return $value;
    }
    return '';
  }

  /**
   * Returns the stored reading time, or NULL when absent.
   */
  private function readingTime(NodeInterface $node): ?int {
    $value = $this->fieldValue($node, 'field_reading_time');
    if (is_scalar($value) && $value !== '') {
      return (int) $value;
    }
    return NULL;
  }

  /**
   * Returns tag names.
   *
   * @return string[]
   *   The tag names.
   */
  private function tags(NodeInterface $node): array {
    $names = [];
    if ($node->hasField('field_tags') && !$node->get('field_tags')->isEmpty()) {
      foreach ($node->get('field_tags')->referencedEntities() as $term) {
        if ($term instanceof TermInterface) {
          $names[] = $term->getName();
        }
      }
    }
    return $names;
  }

  /**
   * Creates a non-cacheable, non-indexable JSON response.
   */
  private function response(array $payload, int $status = 200): JsonResponse {
    $response = new JsonResponse($payload, $status);
    $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
    $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
    return $response;
  }

  /**
   * Reads a scalar field property without depending on typed-data string casts.
   */
  private function fieldValue(NodeInterface $node, string $fieldName): mixed {
    if (!$node->hasField($fieldName) || $node->get($fieldName)->isEmpty()) {
      return NULL;
    }
    $values = $node->get($fieldName)->first()?->getValue();
    return is_array($values) ? ($values['value'] ?? NULL) : NULL;
  }

}
