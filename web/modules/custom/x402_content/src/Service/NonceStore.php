<?php

declare(strict_types=1);

namespace Drupal\x402_content\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Psr\Log\LoggerInterface;

/**
 * Atomically claims HMAC nonces to prevent replay.
 */
final class NonceStore {

  private const LOCK_PREFIX = 'x402_content:nonce:';

  public function __construct(
    private readonly CacheBackendInterface $cache,
    private readonly LockBackendInterface $lock,
    private readonly TimeInterface $time,
    private readonly LoggerInterface $logger,
  ) {
  }

  /**
   * Claims a nonce for a key id.
   *
   * @param string $keyId
   *   The authenticated key id.
   * @param string $nonce
   *   The request nonce.
   * @param int $expires
   *   Absolute Unix timestamp after which the nonce may be forgotten.
   *
   * @return bool
   *   TRUE when this call claimed the nonce, FALSE when it was already used or
   *   the lock could not be acquired.
   */
  public function claim(string $keyId, string $nonce, int $expires): bool {
    $cid = hash('sha256', $keyId . '|' . $nonce);
    $lockName = self::LOCK_PREFIX . $cid;

    if (!$this->lock->acquire($lockName)) {
      // Do not reveal the nonce, key id or any request data in logs.
      $this->logger->warning('x402 nonce lock could not be acquired; rejecting the request.');
      return FALSE;
    }

    try {
      $cached = $this->cache->get($cid);
      if ($cached !== FALSE && ($cached->data ?? NULL) === $keyId) {
        return FALSE;
      }
      $this->cache->set($cid, $keyId, max($expires, $this->time->getCurrentTime() + 1));
      return TRUE;
    }
    finally {
      $this->lock->release($lockName);
    }
  }

}
