<?php

declare(strict_types=1);

namespace Drupal\x402_paywall\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\node\NodeInterface;
use Drupal\x402_paywall\Service\FieldDefinitionProvider;

/**
 * Adds generic paywall fields and controls their node form visibility.
 */
final class NodeHooks {

  public function __construct(
    private readonly FieldDefinitionProvider $fieldDefinitions,
    private readonly ConfigFactoryInterface $configFactory,
  ) {
  }

  /**
   * Implements hook_entity_base_field_info().
   */
  #[Hook('entity_base_field_info')]
  public function entityBaseFieldInfo(EntityTypeInterface $entity_type): array {
    return $entity_type->id() === 'node' ? $this->fieldDefinitions->baseFields() : [];
  }

  /**
   * Implements hook_form_BASE_FORM_ID_alter() for node forms.
   */
  #[Hook('form_node_form_alter')]
  public function formNodeFormAlter(array &$form, FormStateInterface $form_state): void {
    $entity = $form_state->getFormObject()?->getEntity();
    if (!$entity instanceof NodeInterface) {
      return;
    }

    $bundles = $this->configFactory->get('x402_paywall.settings')->get('bundles') ?? [];
    $enabled = is_array($bundles) && !empty($bundles[$entity->bundle()]);
    foreach ([FieldDefinitionProvider::PROTECTED, FieldDefinitionProvider::PRICE, FieldDefinitionProvider::STATUS] as $fieldName) {
      if (isset($form[$fieldName])) {
        $form[$fieldName]['#access'] = $enabled;
      }
    }
  }

}
