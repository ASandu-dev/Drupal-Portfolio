<?php

declare(strict_types=1);

namespace Drupal\Tests\x402_paywall\Unit;

use Drupal\x402_paywall\Drush\Commands\ConfigCheckCommand;
use Drupal\x402_paywall\Drush\Commands\DisableProtectionCommand;
use Drupal\x402_paywall\Drush\Commands\EnableProtectionCommand;
use Drupal\x402_paywall\Drush\Commands\HealthCommand;
use Drupal\x402_paywall\Drush\Commands\SetPriceCommand;
use Drupal\x402_paywall\Drush\Commands\StatusCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;

/**
 * Checks that Drush 13 discovers the expected console commands.
 */
#[Group('x402_paywall')]
final class DrushCommandRegistrationTest extends TestCase {

  /**
   * Command classes expose the expected Symfony command names.
   */
  #[DataProvider('commandProvider')]
  public function testCommandAttributes(string $class, string $name): void {
    $reflection = new \ReflectionClass($class);
    self::assertTrue($reflection->isSubclassOf(Command::class));

    $attributes = $reflection->getAttributes(AsCommand::class);
    self::assertCount(1, $attributes, $class);
    self::assertSame($name, $attributes[0]->newInstance()->name);
    self::assertTrue($reflection->hasMethod('execute'));
  }

  /**
   * Returns command class/name pairs.
   *
   * @return array<string, array{class-string, string}>
   *   Test cases keyed by command name.
   */
  public static function commandProvider(): array {
    return [
      'status' => [StatusCommand::class, 'x402:status'],
      'health' => [HealthCommand::class, 'x402:health'],
      'config-check' => [ConfigCheckCommand::class, 'x402:config-check'],
      'enable-protection' => [EnableProtectionCommand::class, 'x402:enable-protection'],
      'disable-protection' => [DisableProtectionCommand::class, 'x402:disable-protection'],
      'set-price' => [SetPriceCommand::class, 'x402:set-price'],
    ];
  }

}
