<?php

declare(strict_types=1);

namespace Drupal\Tests\x402_paywall\Kernel;

use Drupal\KernelTests\KernelTestBase;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the admin/Drush health check without contacting a real Worker.
 */
#[Group('x402_paywall')]
#[RunTestsInSeparateProcesses]
final class WorkerHealthCheckTest extends KernelTestBase {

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
   * The mocked HTTP client.
   *
   * @var \GuzzleHttp\ClientInterface&\PHPUnit\Framework\MockObject\MockObject
   */
  private ClientInterface $httpClient;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->setSetting('x402_paywall', ['origin_secret' => 'test-secret']);
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installConfig(['system', 'field', 'filter', 'text', 'user', 'node', 'x402_paywall']);

    $this->httpClient = $this->createMock(ClientInterface::class);
    $this->container->set('http_client', $this->httpClient);

    $this->config('x402_paywall.settings')
      ->set('enabled', TRUE)
      ->set('key_id', 'default')
      ->set('network', 'base-sepolia')
      ->set('default_price', 20000)
      ->save();
  }

  /**
   * Without a Worker URL the local signature self-check still runs.
   */
  public function testSkippedWorkerCheck(): void {
    $result = $this->container->get('x402_paywall.worker_health')->check();
    self::assertSame('skipped', $result['status']);
    self::assertTrue($result['details']['config_ok']);
    self::assertTrue($result['details']['ok']);
    self::assertSame('default', $result['details']['key_id']);
  }

  /**
   * A reachable catalogue and bad Worker responses are reported safely.
   */
  public function testWorkerCatalogueResponses(): void {
    $this->config('x402_paywall.settings')
      ->set('worker_url', 'https://worker.example.com')
      ->set('catalogue_prefix', '/x402/catalog')
      ->save();

    $this->httpClient
      ->expects(self::exactly(2))
      ->method('request')
      ->with('GET', 'https://worker.example.com/x402/catalog', self::anything())
      ->willReturnOnConsecutiveCalls(
        new Response(200, [], '{"data":[{"id":"one"}]}'),
        new Response(500, [], 'upstream secret leaked here'),
      );

    $health = $this->container->get('x402_paywall.worker_health');
    $ok = $health->check();
    self::assertSame('ok', $ok['status']);
    self::assertSame(1, $ok['details']['catalogue_count']);
    self::assertStringNotContainsString('upstream secret leaked here', json_encode($ok));

    $error = $health->check();
    self::assertSame('error', $error['status']);
    self::assertSame(500, $error['details']['worker_http_status']);
    self::assertStringNotContainsString('upstream secret leaked here', json_encode($error));
  }

  /**
   * A custom catalogue route path is preserved in the Worker health request.
   */
  public function testCustomCataloguePathIsUsed(): void {
    $this->config('x402_paywall.settings')
      ->set('worker_url', 'https://worker.example.com')
      ->set('catalogue_prefix', '/paid/catalog')
      ->save();

    $this->httpClient
      ->expects(self::once())
      ->method('request')
      ->with('GET', 'https://worker.example.com/paid/catalog', self::anything())
      ->willReturn(new Response(200, [], '{"data":[]}'));

    $result = $this->container->get('x402_paywall.worker_health')->check();
    self::assertSame('ok', $result['status']);
  }

}
