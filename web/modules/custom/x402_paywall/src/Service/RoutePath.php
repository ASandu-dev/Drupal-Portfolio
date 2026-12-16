<?php

declare(strict_types=1);

namespace Drupal\x402_paywall\Service;

/**
 * Validates and normalises configurable route paths.
 */
final class RoutePath {

  /**
   * Returns a safe path, or the supplied fallback.
   */
  public static function normalise(string $path, string $fallback): string {
    $path = '/' . trim($path, '/');
    if ($path === '/' || !self::isValid($path)) {
      return $fallback;
    }
    return $path;
  }

  /**
   * Determines whether a path is safe to use as a route prefix.
   */
  public static function isValid(string $path): bool {
    if ($path === '' || $path[0] !== '/' || str_ends_with($path, '/') || str_contains($path, '//')) {
      return FALSE;
    }
    foreach (explode('/', substr($path, 1)) as $segment) {
      if ($segment === '.' || $segment === '..' || preg_match('/^[A-Za-z0-9._-]{1,64}$/', $segment) !== 1) {
        return FALSE;
      }
    }
    return TRUE;
  }

}
