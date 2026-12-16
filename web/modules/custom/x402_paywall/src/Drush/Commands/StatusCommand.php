<?php

declare(strict_types=1);

namespace Drupal\x402_paywall\Drush\Commands;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\x402_paywall\Service\ContentResolver;
use Drupal\x402_paywall\Service\FieldDefinitionProvider;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Shows the current x402 paywall state.
 */
#[AsCommand(name: 'x402:status', description: 'Show x402 paywall status.')]
#[CLI\Version(version: '13.7')]
final class StatusCommand extends Command {

  use AutowireTrait;

  /**
   * Constructs the command.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ContentResolver $contentResolver,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $config = $this->configFactory->get('x402_paywall.settings');
    $bundles = $this->contentResolver->enabledBundles();
    $count = (int) $this->entityTypeManager->getStorage('node')->getQuery()
      ->accessCheck(FALSE)
      ->condition(FieldDefinitionProvider::PROTECTED, 1)
      ->count()
      ->execute();

    $output->writeln('Enabled: ' . ($config->get('enabled') ? 'yes' : 'no'));
    $output->writeln('Network: ' . (string) ($config->get('network') ?? ''));
    $output->writeln('Bundles: ' . ($bundles === [] ? '(none)' : implode(', ', $bundles)));
    $output->writeln('Default price: ' . (int) ($config->get('default_price') ?? 0));
    $output->writeln('Catalogue path: ' . (string) ($config->get('catalogue_prefix') ?? ''));
    $output->writeln('Article path: ' . (string) ($config->get('article_prefix') ?? ''));
    $output->writeln('Key id: ' . (string) ($config->get('key_id') ?? ''));
    $output->writeln('Protected nodes: ' . $count);
    return self::SUCCESS;
  }

}
