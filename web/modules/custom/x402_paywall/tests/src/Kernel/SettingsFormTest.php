<?php

declare(strict_types=1);

namespace Drupal\Tests\x402_paywall\Kernel;

use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\NodeType;
use Drupal\x402_paywall\Form\SettingsForm;
use Drupal\x402_paywall\Service\FieldDefinitionProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the admin settings form without exporting secrets.
 */
#[Group('x402_paywall')]
#[RunTestsInSeparateProcesses]
final class SettingsFormTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'node',
    'options',
    'path_alias',
    'x402_paywall',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->setSetting('x402_paywall', ['origin_secret' => 'test-secret']);
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installConfig(['system', 'field', 'filter', 'text', 'user', 'node', 'x402_paywall']);
    NodeType::create(['type' => 'report', 'name' => 'Report'])->save();
  }

  /**
   * The form exposes all generic settings and never shows the secret value.
   */
  public function testFormBuildAndValidation(): void {
    $formObject = $this->container->get('x402_paywall.settings_form');
    $form = $formObject->buildForm([], new FormState());

    foreach ([
      'enabled',
      'bundles',
      'default_price',
      'network',
      'asset',
      'catalogue_prefix',
      'article_prefix',
      'key_id',
      'worker_url',
      'secret_status',
    ] as $key) {
      self::assertArrayHasKey($key, $form, $key);
    }
    self::assertStringNotContainsString('test-secret', (string) $form['secret_status']['#markup']);

    $form_state = new FormState();
    $form_state->setValues([
      'network' => 'base',
      'default_price' => 0,
      'catalogue_prefix' => '/x402/catalog',
      'article_prefix' => '/x402/catalog',
      'key_id' => '',
      'worker_url' => 'not a url',
    ]);
    $formObject->validateForm($form, $form_state);
    $errors = $form_state->getErrors();
    self::assertArrayHasKey('network', $errors);
    self::assertArrayHasKey('default_price', $errors);
    self::assertArrayHasKey('article_prefix', $errors);
    self::assertArrayHasKey('key_id', $errors);
    self::assertArrayHasKey('worker_url', $errors);
  }

  /**
   * A whitespace-only key id is rejected instead of being saved as empty.
   */
  public function testWhitespaceKeyIdIsRejected(): void {
    $formObject = $this->container->get('x402_paywall.settings_form');
    $form_state = new FormState();
    $form_state->setValues([
      'network' => 'base-sepolia',
      'default_price' => 20000,
      'catalogue_prefix' => '/x402/catalog',
      'article_prefix' => '/x402/content',
      'key_id' => "   ",
      'worker_url' => '',
    ]);

    $form = [];
    $formObject->validateForm($form, $form_state);
    self::assertArrayHasKey('key_id', $form_state->getErrors());
  }

  /**
   * Saving the form persists config and synchronises node form widgets.
   */
  public function testSubmitPersistsConfig(): void {
    $formObject = $this->container->get('x402_paywall.settings_form');
    $form_state = new FormState();
    $form_state->setValues([
      'enabled' => 1,
      'bundles' => ['report' => 'report', 'page' => 0],
      'default_price' => 25000,
      'network' => 'base-sepolia',
      'asset' => 'USDC',
      'catalogue_prefix' => '/x402/catalog',
      'article_prefix' => '/x402/content',
      'key_id' => 'default',
      'worker_url' => '',
    ]);
    $form = [];
    $formObject->submitForm($form, $form_state);

    $config = $this->config('x402_paywall.settings');
    self::assertTrue((bool) $config->get('enabled'));
    self::assertSame(['report' => TRUE], $config->get('bundles'));
    self::assertSame(25000, $config->get('default_price'));
    self::assertSame('base-sepolia', $config->get('network'));
    self::assertNull($config->get('origin_secret'));

    $display = EntityFormDisplay::load('node.report.default');
    self::assertNotNull($display);
    foreach ([
      FieldDefinitionProvider::PROTECTED,
      FieldDefinitionProvider::PRICE,
      FieldDefinitionProvider::STATUS,
    ] as $fieldName) {
      self::assertNotNull($display->getComponent($fieldName), $fieldName);
    }
  }

}
