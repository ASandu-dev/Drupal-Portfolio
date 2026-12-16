<?php

declare(strict_types=1);

namespace Drupal\x402_paywall\Service;

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Builds non-cacheable, non-indexable JSON responses.
 */
final class JsonResponseFactory {

  /**
   * Creates a signed-origin response with safe cache headers.
   *
   * @param array<string, mixed> $payload
   *   The JSON payload.
   * @param int $status
   *   The HTTP status.
   */
  public function create(array $payload, int $status = 200): JsonResponse {
    $response = new JsonResponse($payload, $status);
    $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
    $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
    return $response;
  }

}
