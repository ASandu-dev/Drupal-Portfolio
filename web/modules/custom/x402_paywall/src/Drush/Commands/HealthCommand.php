<?php

declare(strict_types=1);

namespace Drupal\x402_paywall\Drush\Commands;

use Drupal\x402_paywall\Service\WorkerHealthCheck;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Runs the same health check as the admin Test connection action.
 */
#[AsCommand(name: 'x402:health', description: 'Check the Worker catalogue and local signature path.')]
#[CLI\Version(version: '13.7')]
final class HealthCommand extends Command {

  use AutowireTrait;

  /**
   * Constructs the command.
   */
  public function __construct(
    private readonly WorkerHealthCheck $workerHealth,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $result = $this->workerHealth->check();
    $output->writeln('Status: ' . (string) ($result['status'] ?? 'unknown'));
    $output->writeln('Message: ' . (string) ($result['message'] ?? ''));
    foreach ((array) ($result['details'] ?? []) as $key => $value) {
      if (is_scalar($value) || $value === NULL) {
        $output->writeln(ucfirst((string) $key) . ': ' . (string) ($value ?? ''));
      }
    }
    return ($result['status'] ?? 'error') === 'error' ? self::FAILURE : self::SUCCESS;
  }

}
