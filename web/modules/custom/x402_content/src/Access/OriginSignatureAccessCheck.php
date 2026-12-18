<?php

declare(strict_types=1);

namespace Drupal\x402_content\Access;

use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Routing\Access\AccessInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\x402_content\Service\OriginSignatureVerifier;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * Route access checker for the _x402_origin_signature requirement.
 */
final class OriginSignatureAccessCheck implements AccessInterface {

  public function __construct(
    private readonly OriginSignatureVerifier $verifier,
  ) {
  }

  /**
   * Delegates access evaluation to the signature verifier.
   */
  public function access(Route $route, Request $request, AccountInterface $account): AccessResultInterface {
    return $this->verifier->verify($request);
  }

}
