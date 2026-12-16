<?php

declare(strict_types=1);

namespace Drupal\x402_paywall\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Site\Settings;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Enforces the testnet default and explicit mainnet opt-in.
 */
final class NetworkPolicy {

  public const TESTNET = 'base-sepolia';
  public const MAINNET = 'base';

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {
  }

  /**
   * Returns the configured network, or the safe default when unset.
   */
  public function network(): string {
    $network = $this->configFactory->get('x402_paywall.settings')->get('network');
    return is_string($network) && $network !== '' ? $network : self::TESTNET;
  }

  /**
   * Determines whether a network is permitted in this environment.
   */
  public function isAllowed(string $network): bool {
    if ($network === self::TESTNET) {
      return TRUE;
    }
    if ($network !== self::MAINNET) {
      return FALSE;
    }

    $settings = Settings::get('x402_paywall');
    return is_array($settings) && ($settings['allow_mainnet'] ?? FALSE) === TRUE;
  }

  /**
   * Returns a validation error for a network, or NULL when permitted.
   */
  public function validate(string $network): ?string {
    if ($network === self::TESTNET || $network === self::MAINNET) {
      return $this->isAllowed($network) ? NULL : 'Mainnet is disabled. Set $settings[\'x402_paywall\'][\'allow_mainnet\'] = TRUE to opt in explicitly.';
    }
    return 'The network must be base-sepolia (testnet) or base (mainnet with explicit opt-in).';
  }

  /**
   * Fails closed when the configured network is not permitted.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\HttpException
   *   Thrown with 503 when the network is not permitted.
   */
  public function assertAllowed(): void {
    if (!$this->isAllowed($this->network())) {
      throw new HttpException(503, 'x402 paywall network is not permitted');
    }
  }

}
