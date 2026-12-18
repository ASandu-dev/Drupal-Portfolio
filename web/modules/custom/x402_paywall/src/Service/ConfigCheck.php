<?php

declare(strict_types=1);

namespace Drupal\x402_paywall\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Validates the exported paywall configuration without reading secrets.
 */
final class ConfigCheck {

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly SecretProviderInterface $secretProvider,
    private readonly NetworkPolicy $networkPolicy,
  ) {
  }

  /**
   * Returns a structured configuration check.
   *
   * @return array{ok: bool, errors: string[], warnings: string[], info: string[]}
   *   The check result.
   */
  public function check(): array {
    $config = $this->configFactory->get('x402_paywall.settings');
    $errors = [];
    $warnings = [];
    $info = [];

    if (!$config->get('enabled')) {
      $warnings[] = 'The paywall is disabled; signed origin routes will return 403.';
    }

    $bundles = $config->get('bundles');
    if (!is_array($bundles)) {
      $errors[] = 'bundles must be a map of node bundle ids.';
      $bundles = [];
    }
    $enabledBundles = array_keys(array_filter($bundles, static fn ($value): bool => (bool) $value));
    $nodeTypes = $this->entityTypeManager->getStorage('node_type')->loadMultiple();
    foreach ($enabledBundles as $bundle) {
      if (!isset($nodeTypes[$bundle])) {
        $errors[] = sprintf('Enabled bundle "%s" does not exist.', $bundle);
      }
    }
    if ($enabledBundles === []) {
      $warnings[] = 'No node bundles are enabled.';
    }

    $price = $config->get('default_price');
    if (!is_int($price) || $price < 1) {
      $errors[] = 'default_price must be a positive integer in USDC atomic units.';
    }

    $network = (string) ($config->get('network') ?? '');
    $networkError = $this->networkPolicy->validate($network);
    if ($networkError !== NULL) {
      $errors[] = $networkError;
    }

    foreach (['catalogue_prefix' => '/x402/catalog', 'article_prefix' => '/x402/content'] as $key => $fallback) {
      $value = (string) ($config->get($key) ?? '');
      if (!RoutePath::isValid($value)) {
        $errors[] = sprintf('%s must be an absolute, safe route path (for example %s).', $key, $fallback);
      }
    }
    if (RoutePath::normalise((string) ($config->get('catalogue_prefix') ?? ''), '/x402/catalog') === RoutePath::normalise((string) ($config->get('article_prefix') ?? ''), '/x402/content')) {
      $errors[] = 'catalogue_prefix and article_prefix must be different paths.';
    }

    $keyId = (string) ($config->get('key_id') ?? '');
    if ($keyId === '') {
      $errors[] = 'key_id must not be empty.';
    }

    $secrets = $this->secretProvider->getSecrets();
    if ($secrets === []) {
      $errors[] = 'No origin secret is configured. Set $settings[\'x402_paywall\'][\'origin_secret\'] in settings.php.';
    }
    elseif ($keyId !== '' && !array_key_exists($keyId, $secrets)) {
      $errors[] = sprintf('No origin secret is configured for key id "%s".', $keyId);
    }

    $workerUrl = (string) ($config->get('worker_url') ?? '');
    if ($workerUrl === '') {
      $info[] = 'Worker URL is not configured; health checks use the local origin signature self-check only.';
    }
    else {
      $parts = parse_url($workerUrl);
      if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || !in_array($parts['scheme'], ['http', 'https'], TRUE) || isset($parts['user']) || isset($parts['pass'])) {
        $errors[] = 'worker_url must be an http(s) URL without embedded credentials.';
      }
    }

    if (is_string($config->get('asset')) && $config->get('asset') !== '') {
      $info[] = 'Asset identifier is configured.';
    }

    return [
      'ok' => $errors === [],
      'errors' => $errors,
      'warnings' => $warnings,
      'info' => $info,
    ];
  }

}
