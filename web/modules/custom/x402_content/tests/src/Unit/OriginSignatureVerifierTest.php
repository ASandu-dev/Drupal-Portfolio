<?php

declare(strict_types=1);

namespace Drupal\Tests\x402_content\Unit;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\x402_content\Service\NonceStore;
use Drupal\x402_content\Service\OriginSignatureVerifier;
use Drupal\x402_content\Service\SecretProviderInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Tests the frozen origin signature contract in isolation.
 */
#[Group('x402_content')]
final class OriginSignatureVerifierTest extends TestCase {

  private const NOW = 1700000000;
  private const KEY_ID = 'key-1';
  private const SECRET = 'unit-test-secret';

  /**
   * A valid, fresh signature is allowed.
   */
  public function testValidSignature(): void {
    $request = $this->signedRequest();
    $result = $this->verifier()->verify($request);
    self::assertTrue($result->isAllowed());
    self::assertSame(0, $result->getCacheMaxAge());
  }

  /**
   * A signature computed with the wrong secret is forbidden.
   */
  public function testBadSignature(): void {
    $request = $this->signedRequest();
    $request->headers->set('X-X402-Signature', str_repeat('0', 64));
    self::assertTrue($this->verifier()->verify($request)->isForbidden());
  }

  /**
   * A timestamp outside the five-minute window is forbidden.
   */
  public function testStaleTimestamp(): void {
    $request = $this->signedRequest((string) (self::NOW - 301));
    self::assertTrue($this->verifier()->verify($request)->isForbidden());
  }

  /**
   * A nonce can only be claimed once.
   */
  public function testReplayedNonce(): void {
    $verifier = $this->verifier();
    $request = $this->signedRequest();
    self::assertTrue($verifier->verify($request)->isAllowed());
    self::assertTrue($verifier->verify($request)->isForbidden());
  }

  /**
   * Missing any required header is forbidden.
   */
  public function testMissingHeaders(): void {
    foreach (['X-X402-Key-Id', 'X-X402-Timestamp', 'X-X402-Nonce', 'X-X402-Signature'] as $header) {
      $request = $this->signedRequest();
      $request->headers->remove($header);
      self::assertTrue($this->verifier()->verify($request)->isForbidden(), $header);
    }
  }

  /**
   * A key id without a configured secret is forbidden.
   */
  public function testUnknownKeyId(): void {
    $request = $this->signedRequest();
    $request->headers->set('X-X402-Key-Id', 'unknown-key');
    self::assertTrue($this->verifier()->verify($request)->isForbidden());
  }

  /**
   * Absent configuration produces a 503 rather than an open endpoint.
   */
  public function testNoConfiguredSecrets(): void {
    try {
      $this->verifier([])->verify($this->signedRequest());
      self::fail('Expected a 503 HttpException.');
    }
    catch (HttpException $exception) {
      self::assertSame(503, $exception->getStatusCode());
      self::assertSame('Origin authentication is not configured', $exception->getMessage());
    }
  }

  /**
   * Builds a request signed according to the frozen canonical string.
   */
  private function signedRequest(?string $timestamp = NULL): Request {
    $timestamp ??= (string) self::NOW;
    $nonce = str_repeat('b', 32);
    $request = Request::create('/ai-content/77?b=2&a=1', 'GET');
    $canonical = implode("\n", [
      'x402-origin-v1',
      $timestamp,
      $nonce,
      self::KEY_ID,
      'GET',
      '/ai-content/77',
      'a=1&b=2',
      hash('sha256', ''),
    ]);
    $request->headers->set('X-X402-Key-Id', self::KEY_ID);
    $request->headers->set('X-X402-Timestamp', $timestamp);
    $request->headers->set('X-X402-Nonce', $nonce);
    $request->headers->set('X-X402-Signature', hash_hmac('sha256', $canonical, self::SECRET));
    return $request;
  }

  /**
   * Creates a verifier backed by an in-memory nonce cache.
   */
  private function verifier(array $secrets = [self::KEY_ID => self::SECRET]): OriginSignatureVerifier {
    $claims = [];

    $cache = $this->createMock(CacheBackendInterface::class);
    $cache->method('get')->willReturnCallback(static function (string $cid) use (&$claims) {
      return isset($claims[$cid]) ? (object) ['data' => $claims[$cid]] : FALSE;
    });
    $cache->method('set')->willReturnCallback(static function (string $cid, string $data) use (&$claims): bool {
      $claims[$cid] = $data;
      return TRUE;
    });

    $lock = $this->createMock(LockBackendInterface::class);
    $lock->method('acquire')->willReturn(TRUE);
    $lock->method('release')->willReturn(TRUE);

    $time = $this->createMock(TimeInterface::class);
    $time->method('getCurrentTime')->willReturn(self::NOW);

    $secretsProvider = $this->createMock(SecretProviderInterface::class);
    $secretsProvider->method('getSecrets')->willReturn($secrets);

    return new OriginSignatureVerifier(
      $secretsProvider,
      new NonceStore($cache, $lock, $time, $this->createMock(LoggerInterface::class)),
      $time,
      $this->createMock(LoggerInterface::class),
    );
  }

}
