<?php

declare(strict_types=1);

namespace Drupal\Tests\x402_paywall\Unit;

use Drupal\x402_paywall\Service\RoutePath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests that route paths match the Worker's safe-segment rules.
 */
#[Group('x402_paywall')]
final class RoutePathTest extends TestCase {

  /**
   * Safe absolute paths are accepted.
   */
  #[DataProvider('validPathProvider')]
  public function testValidPaths(string $path): void {
    self::assertTrue(RoutePath::isValid($path), $path);
  }

  /**
   * Unsafe paths are rejected.
   */
  #[DataProvider('invalidPathProvider')]
  public function testInvalidPaths(string $path): void {
    self::assertFalse(RoutePath::isValid($path), $path);
  }

  /**
   * Invalid paths fall back to the supplied safe default.
   */
  public function testNormaliseFallsBack(): void {
    self::assertSame('/x402/catalog', RoutePath::normalise('/x402/../catalog', '/x402/catalog'));
    self::assertSame('/x402/catalog', RoutePath::normalise('/x402/catalog/', '/x402/catalog'));
    self::assertSame('/x402/catalog', RoutePath::normalise('', '/x402/catalog'));
    self::assertSame('/paid/catalog', RoutePath::normalise('/paid/catalog', '/x402/catalog'));
  }

  /**
   * Returns valid path cases.
   *
   * @return array<string, array{string}>
   *   Test cases keyed by description.
   */
  public static function validPathProvider(): array {
    return [
      'default catalogue' => ['/x402/catalog'],
      'default article' => ['/x402/content'],
      'safe separators' => ['/paid/a.b_c-1'],
      'maximum segment length' => ['/' . str_repeat('a', 64)],
    ];
  }

  /**
   * Returns invalid path cases.
   *
   * @return array<string, array{string}>
   *   Test cases keyed by description.
   */
  public static function invalidPathProvider(): array {
    return [
      'relative' => ['x402/catalog'],
      'root' => ['/'],
      'trailing slash' => ['/x402/catalog/'],
      'empty segment' => ['/x402//catalog'],
      'parent segment' => ['/x402/../catalog'],
      'dot segment' => ['/x402/./catalog'],
      'encoded traversal' => ['/x402/%2e%2e/catalog'],
      'space' => ['/x402/catalog extra'],
      'unsafe symbol' => ['/x402/catalog!'],
      'overlong segment' => ['/' . str_repeat('a', 65)],
    ];
  }

}
