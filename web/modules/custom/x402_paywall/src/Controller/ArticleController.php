<?php

declare(strict_types=1);

namespace Drupal\x402_paywall\Controller;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\node\NodeInterface;
use Drupal\x402_paywall\Service\ContentResolver;
use Drupal\x402_paywall\Service\JsonResponseFactory;
use Drupal\x402_paywall\Service\MarkdownConverter;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Returns one protected article as Markdown/JSON.
 */
final class ArticleController implements ContainerInjectionInterface {

  public function __construct(
    private readonly ContentResolver $resolver,
    private readonly MarkdownConverter $markdownConverter,
    private readonly JsonResponseFactory $responseFactory,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('x402_paywall.content_resolver'),
      $container->get('x402_paywall.markdown_converter'),
      $container->get('x402_paywall.response_factory'),
    );
  }

  /**
   * Builds the article response for an id, UUID or alias slug.
   */
  public function article(string $identifier): JsonResponse {
    $node = $this->resolver->resolve($identifier);
    if ($node === NULL) {
      return $this->responseFactory->create(['error' => 'Article not found'], 404);
    }

    return $this->responseFactory->create([
      'data' => $this->resolver->catalogueItem($node) + [
        'markdown' => $this->markdownConverter->convert($this->body($node)),
      ],
    ]);
  }

  /**
   * Returns the stored body HTML without applying text-format filters twice.
   */
  private function body(NodeInterface $node): string {
    if (!$node->hasField('body') || $node->get('body')->isEmpty()) {
      return '';
    }
    $item = $node->get('body')->first();
    if ($item === NULL) {
      return '';
    }
    $values = $item->getValue();
    return is_array($values) ? (string) ($values['value'] ?? '') : '';
  }

}
