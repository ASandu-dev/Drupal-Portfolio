<?php

declare(strict_types=1);

namespace Drupal\Tests\x402_paywall\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\SchemaCheckTestTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests module installation, exported defaults, schema and uninstall.
 */
#[Group('x402_paywall')]
#[RunTestsInSeparateProcesses]
final class ModuleInstallTest extends KernelTestBase {

  use SchemaCheckTestTrait;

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
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('path_alias');
    $this->installSchema('user', ['users_data']);
    $this->installConfig(['system', 'field', 'filter', 'text', 'user', 'node']);
  }

  /**
   * Installing the module creates safe defaults and base fields.
   */
  public function testInstallAndUninstall(): void {
    $this->container->get('module_installer')->install(['x402_paywall']);
    $this->assertTrue($this->container->get('module_handler')->moduleExists('x402_paywall'));

    $config = $this->config('x402_paywall.settings');
    self::assertFalse($config->get('enabled'));
    self::assertSame([], $config->get('bundles'));
    self::assertSame(20000, $config->get('default_price'));
    self::assertSame('base-sepolia', $config->get('network'));
    self::assertSame('/x402/catalog', $config->get('catalogue_prefix'));
    self::assertSame('/x402/content', $config->get('article_prefix'));
    self::assertSame('default', $config->get('key_id'));
    self::assertSame('', $config->get('worker_url'));
    self::assertNull($config->get('origin_secret'));
    $this->assertConfigSchemaByName('x402_paywall.settings');
    $check = $this->container->get('x402_paywall.config_check')->check();
    self::assertContains('The paywall is disabled; signed origin routes will return 403.', $check['warnings']);

    $field_definitions = $this->container->get('entity_field.manager')->getBaseFieldDefinitions('node');
    foreach (['x402_protected', 'x402_price', 'x402_status'] as $field_name) {
      self::assertArrayHasKey($field_name, $field_definitions);
      self::assertSame('x402_paywall', $field_definitions[$field_name]->getProvider());
    }

    $this->container->get('module_installer')->uninstall(['x402_paywall']);
    self::assertFalse($this->container->get('module_handler')->moduleExists('x402_paywall'));
    self::assertEmpty($this->config('x402_paywall.settings')->getRawData());
  }

  /**
   * The update hook is idempotent on a fresh install.
   */
  public function testUpdateHookIsIdempotent(): void {
    $this->container->get('module_installer')->install(['x402_paywall']);
    $this->container->get('module_handler')->loadInclude('x402_paywall', 'install');
    x402_paywall_update_10001();

    $config = $this->config('x402_paywall.settings');
    self::assertSame('base-sepolia', $config->get('network'));
    self::assertSame(20000, $config->get('default_price'));
    $this->assertConfigSchemaByName('x402_paywall.settings');
  }

}
