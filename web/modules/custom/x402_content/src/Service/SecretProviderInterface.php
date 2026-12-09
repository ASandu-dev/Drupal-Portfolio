<?php

declare(strict_types=1);

namespace Drupal\x402_content\Service;

/**
 * Provides the configured origin key id to secret map.
 */
interface SecretProviderInterface {

  /**
   * Returns key id => shared secret pairs.
   *
   * @return array<string, string>
   *   The configured secrets, never logged or exported.
   */
  public function getSecrets(): array;

}
