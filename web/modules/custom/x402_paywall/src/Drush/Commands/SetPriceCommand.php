<?php

declare(strict_types=1);

namespace Drupal\x402_paywall\Drush\Commands;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\node\NodeInterface;
use Drupal\x402_paywall\Service\FieldDefinitionProvider;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Sets a node-specific price override.
 */
#[AsCommand(name: 'x402:set-price', description: 'Set a node price override in USDC atomic units.')]
#[CLI\Version(version: '13.7')]
final class SetPriceCommand extends Command {

  use AutowireTrait;

  /**
   * Constructs the command.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    #[Autowire('logger.channel.x402_paywall')]
    private readonly LoggerChannelInterface $logger,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this
      ->addArgument('nid', InputArgument::REQUIRED, 'Node id.')
      ->addArgument('price', InputArgument::REQUIRED, 'Positive atomic price; 0 clears the override.')
      ->addUsage('x402:set-price 123 20000');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $nid = (int) $input->getArgument('nid');
    $price = (int) $input->getArgument('price');
    if ($price < 0) {
      $output->writeln('Price must be zero or positive.');
      return self::FAILURE;
    }

    $node = $this->entityTypeManager->getStorage('node')->load($nid);
    if (!$node instanceof NodeInterface || !$node->hasField(FieldDefinitionProvider::PRICE)) {
      $this->logger->error('Node @nid was not found or does not have x402 base fields.', ['@nid' => $nid]);
      return self::FAILURE;
    }

    $node->set(FieldDefinitionProvider::PRICE, $price)->save();
    $output->writeln(sprintf('Node %d price override set to %d.', $nid, $price));
    return self::SUCCESS;
  }

}
