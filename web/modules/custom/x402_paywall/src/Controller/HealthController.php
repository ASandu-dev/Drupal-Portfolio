<?php

declare(strict_types=1);

namespace Drupal\x402_paywall\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\x402_paywall\Service\JsonResponseFactory;
use Drupal\x402_paywall\Service\WorkerHealthCheck;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Exposes an admin-only health result.
 */
final class HealthController extends ControllerBase {

  public function __construct(
    private readonly WorkerHealthCheck $workerHealth,
    private readonly JsonResponseFactory $responseFactory,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('x402_paywall.worker_health'),
      $container->get('x402_paywall.response_factory'),
    );
  }

  /**
   * Returns the health check as JSON.
   */
  public function health(): JsonResponse {
    return $this->responseFactory->create($this->workerHealth->check());
  }

}
