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
    if ($node->hasField('field_published_date') && !$node->get('field_published_date')->isEmpty()) {
      $value = $node->get('field_published_date')->first()?->get('value');
      if (is_string($value) && $value !== '') {
        $timestamp = strtotime($value);
        return $timestamp !== FALSE ? gmdate('c', $timestamp) : $value;
      }
    }
    return gmdate('c', $node->getCreatedTime());
  }

  /**
   * Returns the stored excerpt or a short plain-text body extract.
   */
  private function excerpt(NodeInterface $node): string {
    if ($node->hasField('field_excerpt') && !$node->get('field_excerpt')->isEmpty()) {
      $value = $node->get('field_excerpt')->first()?->get('value');
      if (is_string($value) && trim($value) !== '') {
        return $value;
      }
    }

    $body = '';
    if ($node->hasField('body') && !$node->get('body')->isEmpty()) {
      $body = (string) ($node->get('body')->first()?->get('value') ?? '');
    }
    $text = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
    return mb_substr(trim($text), 0, 200);
  }

  /**
   * Returns the stored reading time, or NULL when absent.
   */
  private function readingTime(NodeInterface $node): ?int {
    if ($node->hasField('field_reading_time') && !$node->get('field_reading_time')->isEmpty()) {
      $value = $node->get('field_reading_time')->first()?->get('value');
      if ($value !== NULL && $value !== '') {
        return (int) $value;
      }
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

}
