<?php

declare(strict_types=1);

namespace Drupal\x402_paywall\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Site\Settings;

/**
 * Reads origin secrets from Drupal settings (never from exported config).
 */
final class SettingsSecretProvider implements SecretProviderInterface {

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public function getSecrets(): array {
    $settings = Settings::get('x402_paywall', []);
    $configured = is_array($settings) ? ($settings['origin_secrets'] ?? []) : [];
    if (!is_array($configured)) {
      $configured = [];
    }

    $single = is_array($settings) ? ($settings['origin_secret'] ?? NULL) : NULL;
    $keyId = (string) ($this->configFactory->get('x402_paywall.settings')->get('key_id') ?? 'default');
    if (is_string($single) && $single !== '' && !array_key_exists($keyId, $configured)) {
      $configured[$keyId] = $single;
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
