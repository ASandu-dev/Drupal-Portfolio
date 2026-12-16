<?php

declare(strict_types=1);

namespace Drupal\x402_paywall\Service;

use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines bundle-independent node fields used by the paywall.
 */
final class FieldDefinitionProvider {

  public const PROTECTED = 'x402_protected';
  public const PRICE = 'x402_price';
  public const STATUS = 'x402_status';

  /**
   * Returns the base field definitions for node entities.
   *
   * @return array<string, \Drupal\Core\Field\BaseFieldDefinition>
   *   The field definitions keyed by field name.
   */
  public function baseFields(): array {
    $fields = [];

    $fields[self::PROTECTED] = BaseFieldDefinition::create('boolean')
      ->setLabel(new TranslatableMarkup('x402 protected'))
      ->setDescription(new TranslatableMarkup('Expose this content through the signed x402 origin endpoints.'))
      ->setDefaultValue(FALSE)
      ->setCardinality(1)
      ->setTranslatable(FALSE)
      ->setRevisionable(FALSE)
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => 90,
        'settings' => ['display_label' => TRUE],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields[self::PRICE] = BaseFieldDefinition::create('integer')
      ->setLabel(new TranslatableMarkup('x402 price override'))
      ->setDescription(new TranslatableMarkup('Optional price in USDC atomic units. Leave 0 to use the configured default.'))
      ->setDefaultValue(0)
      ->setSetting('min', 0)
      ->setCardinality(1)
      ->setTranslatable(FALSE)
      ->setRevisionable(FALSE)
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => 91,
        'settings' => ['placeholder' => '0'],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields[self::STATUS] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('x402 status'))
      ->setDescription(new TranslatableMarkup('Only active protected content is eligible for the catalogue.'))
      ->setSetting('allowed_values', [
        'active' => 'Active',
        'inactive' => 'Inactive',
      ])
      ->setDefaultValue('active')
      ->setCardinality(1)
      ->setTranslatable(FALSE)
      ->setRevisionable(FALSE)
      ->setDisplayOptions('form', [
        'type' => 'options_select',
        'weight' => 92,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    return $fields;
  }

}
