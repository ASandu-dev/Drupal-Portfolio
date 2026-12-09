<?php

declare(strict_types=1);

namespace Drupal\x402_content\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Verifies the frozen x402 origin HMAC contract.
 */
final class OriginSignatureVerifier {

  private const VERSION = 'x402-origin-v1';
  private const HEADER_KEY_ID = 'X-X402-Key-Id';
  private const HEADER_TIMESTAMP = 'X-X402-Timestamp';
  private const HEADER_NONCE = 'X-X402-Nonce';
  private const HEADER_SIGNATURE = 'X-X402-Signature';
  private const TIMESTAMP_TOLERANCE = 300;
  private const NONCE_TTL = 600;

  public function __construct(
    private readonly SecretProviderInterface $secretProvider,
    private readonly NonceStore $nonceStore,
    private readonly TimeInterface $time,
    private readonly LoggerInterface $logger,
  ) {
  }

  /**
   * Verifies request headers, signature freshness and nonce uniqueness.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The incoming request.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   Allowed only for a valid, unclaimed signature.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\HttpException
   *   Thrown with 503 when no origin secrets are configured.
   */
  public function verify(Request $request): AccessResultInterface {
    $headers = $request->headers;
    foreach ([self::HEADER_KEY_ID, self::HEADER_TIMESTAMP, self::HEADER_NONCE, self::HEADER_SIGNATURE] as $name) {
      if (!$headers->has($name)) {
        return $this->forbidden();
      }
    }

    $keyId = (string) $headers->get(self::HEADER_KEY_ID);
    $timestamp = (string) $headers->get(self::HEADER_TIMESTAMP);
    $nonce = (string) $headers->get(self::HEADER_NONCE);
    $signature = (string) $headers->get(self::HEADER_SIGNATURE);

    if ($keyId === '' || preg_match('/^-?\d+$/', $timestamp) !== 1 || preg_match('/^[0-9a-f]{32}$/', $nonce) !== 1 || preg_match('/^[0-9a-f]{64}$/', $signature) !== 1) {
      return $this->forbidden();
    }

    $secrets = $this->secretProvider->getSecrets();
    if ($secrets === []) {
      throw new HttpException(503, 'Origin authentication is not configured');
    }

    $now = (int) $this->time->getCurrentTime();
    if (abs($now - (int) $timestamp) > self::TIMESTAMP_TOLERANCE) {
      return $this->forbidden();
    }
    if (!array_key_exists($keyId, $secrets)) {
      return $this->forbidden();
    }

    $canonical = $this->canonicalString($request, $timestamp, $nonce, $keyId);
    $expected = hash_hmac('sha256', $canonical, $secrets[$keyId]);
    if (!hash_equals($expected, $signature)) {
      return $this->forbidden();
    }

    if (!$this->nonceStore->claim($keyId, $nonce, $now + self::NONCE_TTL)) {
      return $this->forbidden();
    }

    // Signed responses carry no-store headers; make the access decision
    // uncacheable as well so a granted decision cannot be replayed by a cache.
    return AccessResult::allowed()->setCacheMaxAge(0);
  }

  /**
   * Builds the canonical string exactly as specified by the worker contract.
   */
  private function canonicalString(Request $request, string $timestamp, string $nonce, string $keyId): string {
    $queryString = $request->getQueryString() ?? '';
    $params = [];
    if ($queryString !== '') {
      parse_str($queryString, $params);
    }
    ksort($params);
    $canonicalQuery = $params === [] ? '' : http_build_query($params, '', '&', PHP_QUERY_RFC3986);

    $lines = [
      self::VERSION,
      $timestamp,
      $nonce,
      $keyId,
      strtoupper($request->getMethod()),
      $request->getPathInfo(),
      $canonicalQuery,
      hash('sha256', $request->getContent()),
    ];
    return implode("\n", $lines);
  }

  /**
   * Returns an uncacheable forbidden result without leaking failure details.
   */
  private function forbidden(): AccessResultInterface {
    // Avoid distinguishing bad keys, stale timestamps, bad signatures and
    // replayed nonces in either the log or the response body.
    $this->logger->notice('Rejected an x402 signed request.');
    return AccessResult::forbidden()->setCacheMaxAge(0);
  }

}
