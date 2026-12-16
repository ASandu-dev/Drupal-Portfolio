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
 * Marks a node as unprotected without deleting content or fields.
 */
#[AsCommand(name: 'x402:disable-protection', description: 'Unprotect a node from the signed x402 origin.')]
#[CLI\Version(version: '13.7')]
final class DisableProtectionCommand extends Command {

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
      ->addArgument('nid', InputArgument::REQUIRED, 'Node id to unprotect.')
      ->addUsage('x402:disable-protection 123');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $node = $this->loadNode((int) $input->getArgument('nid'));
    if ($node === NULL) {
      return self::FAILURE;
    }

    $node->set(FieldDefinitionProvider::PROTECTED, FALSE);
    $node->save();
    $output->writeln(sprintf('Node %d protection disabled.', $node->id()));
    return self::SUCCESS;
  }

  /**
   * Loads a node that has the x402 base fields.
   */
  private function loadNode(int $nid): ?NodeInterface {
    $node = $this->entityTypeManager->getStorage('node')->load($nid);
    if (!$node instanceof NodeInterface || !$node->hasField(FieldDefinitionProvider::PROTECTED)) {
      $this->logger->error('Node @nid was not found or does not have x402 base fields.', ['@nid' => $nid]);
      return NULL;
    }
    return $node;
  }

}
