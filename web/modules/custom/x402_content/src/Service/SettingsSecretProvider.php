<?php

declare(strict_types=1);

namespace Drupal\x402_content\Service;

use Drupal\Core\Site\Settings;

/**
 * Reads origin secrets from Drupal settings (never from exported config).
 */
final class SettingsSecretProvider implements SecretProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getSecrets(): array {
    $configured = Settings::get('x402_origin_secrets', []);
    if (!is_array($configured)) {
      $configured = [];
    }

    // Allow a single legacy shared secret to be configured as a plain string.
    $single = Settings::get('x402_origin_secret', NULL);
    if (is_string($single) && $single !== '' && !array_key_exists('default', $configured)) {
      $configured['default'] = $single;
    }

    $secrets = [];
    foreach ($configured as $keyId => $secret) {
      if (is_string($secret) && $secret !== '') {
        $secrets[(string) $keyId] = $secret;
      }
    }
    return $secrets;
  }

}
