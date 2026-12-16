<?php

declare(strict_types=1);

namespace Drupal\x402_paywall\Service;

use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Adds or removes paywall fields from node edit forms per enabled bundle.
 */
final class BundleFormConfigurator {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
  }

  /**
   * Synchronises field widgets for all existing node bundles.
   *
   * @param array<string, mixed> $bundles
   *   A map of bundle id => enabled value.
   */
  public function sync(array $bundles): void {
    $enabled = array_keys(array_filter($bundles, static fn ($value): bool => (bool) $value));
    $nodeTypes = $this->entityTypeManager->getStorage('node_type')->loadMultiple();

    foreach ($nodeTypes as $bundle => $nodeType) {
      $display = EntityFormDisplay::load('node.' . $bundle . '.default');
      if ($display === NULL) {
        $display = EntityFormDisplay::create([
          'targetEntityType' => 'node',
          'bundle' => $bundle,
          'mode' => 'default',
          'status' => TRUE,
        ]);
      }

      if (in_array($bundle, $enabled, TRUE)) {
        $display->setComponent(FieldDefinitionProvider::PROTECTED, [
          'type' => 'boolean_checkbox',
          'weight' => 90,
          'settings' => ['display_label' => TRUE],
        ]);
        $display->setComponent(FieldDefinitionProvider::PRICE, [
          'type' => 'number',
          'weight' => 91,
          'settings' => ['placeholder' => '0'],
        ]);
        $display->setComponent(FieldDefinitionProvider::STATUS, [
          'type' => 'options_select',
          'weight' => 92,
        ]);
      }
      else {
        foreach ([FieldDefinitionProvider::PROTECTED, FieldDefinitionProvider::PRICE, FieldDefinitionProvider::STATUS] as $fieldName) {
          $display->removeComponent($fieldName);
        }
      }
      $display->save();
    }
  }

}
