<?php

declare(strict_types=1);

namespace Drupal\x402_paywall\Controller;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\x402_paywall\Service\ContentResolver;
use Drupal\x402_paywall\Service\JsonResponseFactory;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Returns the signed, no-store catalogue.
 */
final class CatalogueController implements ContainerInjectionInterface {

  public function __construct(
    private readonly ContentResolver $resolver,
    private readonly JsonResponseFactory $responseFactory,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('x402_paywall.content_resolver'),
      $container->get('x402_paywall.response_factory'),
    );
  }

  /**
   * Builds the catalogue response.
   */
  public function catalogue(): JsonResponse {
    $data = [];
    foreach ($this->resolver->catalogue() as $node) {
      $data[] = $this->resolver->catalogueItem($node);
    }
    return $this->responseFactory->create([
      'data' => $data,
      'meta' => ['count' => count($data)],
    ]);
  }

}
