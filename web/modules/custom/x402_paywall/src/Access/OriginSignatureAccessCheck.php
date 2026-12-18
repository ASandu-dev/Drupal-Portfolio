<?php

declare(strict_types=1);

namespace Drupal\x402_paywall\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Routing\Access\AccessInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\x402_paywall\Service\NetworkPolicy;
use Drupal\x402_paywall\Service\OriginSignatureVerifier;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * Route access checker for signed x402 origin endpoints.
 */
final class OriginSignatureAccessCheck implements AccessInterface {

  public function __construct(
    private readonly OriginSignatureVerifier $verifier,
    private readonly NetworkPolicy $networkPolicy,
    private readonly ConfigFactoryInterface $configFactory,
  ) {
  }

  /**
   * Delegates access evaluation to the signature verifier.
   */
  public function access(Route $route, Request $request, AccountInterface $account): AccessResultInterface {
    if (!$this->configFactory->get('x402_paywall.settings')->get('enabled')) {
      return AccessResult::forbidden()->setCacheMaxAge(0);
    }
    if (!$this->networkPolicy->isAllowed($this->networkPolicy->network())) {
      return AccessResult::forbidden()->setCacheMaxAge(0);
    }
    return $this->verifier->verify($request);
  }

}
