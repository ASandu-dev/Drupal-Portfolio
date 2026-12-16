<?php

declare(strict_types=1);

namespace Drupal\x402_paywall\Drush\Commands;

use Drupal\x402_paywall\Service\ConfigCheck;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Validates exported x402 paywall configuration.
 */
#[AsCommand(name: 'x402:config-check', description: 'Validate x402 paywall configuration.')]
#[CLI\Version(version: '13.7')]
final class ConfigCheckCommand extends Command {

  use AutowireTrait;

  /**
   * Constructs the command.
   */
  public function __construct(
    private readonly ConfigCheck $configCheck,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $result = $this->configCheck->check();
    $output->writeln($result['ok'] ? 'Configuration: OK' : 'Configuration: INVALID');
    foreach ($result['errors'] as $message) {
      $output->writeln('ERROR: ' . $message);
    }
    foreach ($result['warnings'] as $message) {
      $output->writeln('WARNING: ' . $message);
    }
    foreach ($result['info'] as $message) {
      $output->writeln('INFO: ' . $message);
    }
    return $result['ok'] ? self::SUCCESS : self::FAILURE;
  }

}
