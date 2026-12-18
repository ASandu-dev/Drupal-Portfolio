<?php

declare(strict_types=1);

namespace Drupal\Tests\x402_paywall\Kernel;

use Drupal\Core\Routing\RouteMatch;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use Drupal\user\RoleInterface;
use Drupal\x402_paywall\Hook\FieldAccessHooks;
use Drupal\x402_paywall\Service\FieldDefinitionProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * Tests generic bundle eligibility and signed origin access.
 */
#[Group('x402_paywall')]
#[RunTestsInSeparateProcesses]
final class ContentAccessTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'text_with_summary',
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

    $this->setSetting('x402_paywall', [
      'origin_secret' => 'test-secret',
    ]);
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('path_alias');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'field', 'filter', 'text', 'user', 'node', 'x402_paywall']);

    User::create([
      'uid' => 0,
      'name' => 'Anonymous',
      'status' => 0,
    ])->save();
    Role::load(RoleInterface::ANONYMOUS_ID)->grantPermission('access content')->save();

    foreach (['report' => 'Report', 'story' => 'Story'] as $id => $label) {
      NodeType::create(['type' => $id, 'name' => $label])->save();
    }
    foreach ([
      'body' => 'text_with_summary',
      'field_excerpt' => 'text_long',
    ] as $fieldName => $fieldType) {
      FieldStorageConfig::create([
        'field_name' => $fieldName,
        'entity_type' => 'node',
        'type' => $fieldType,
      ])->save();
      foreach (['report', 'story'] as $bundle) {
        FieldConfig::create([
          'field_name' => $fieldName,
          'entity_type' => 'node',
          'bundle' => $bundle,
          'label' => $fieldName,
        ])->save();
      }
    }

    $this->config('x402_paywall.settings')
      ->set('enabled', TRUE)
      ->set('bundles', ['report' => TRUE, 'story' => TRUE])
      ->set('key_id', 'default')
      ->set('default_price', 20000)
      ->set('network', 'base-sepolia')
      ->save();
    $this->container->get('router.builder')->rebuild();
  }

  /**
   * Only published, active, protected nodes from enabled bundles are listed.
   */
  public function testCatalogueEligibility(): void {
    $eligible = $this->createNode('report', TRUE, TRUE, 'active', 30000, 'Report excerpt');
    $second = $this->createNode('story', TRUE, TRUE, 'active', 0, 'Story excerpt');
    $this->createNode('report', TRUE, FALSE, 'active', 0, 'Unprotected');
    $this->createNode('report', FALSE, TRUE, 'active', 0, 'Unpublished');
    $this->createNode('report', TRUE, TRUE, 'inactive', 0, 'Inactive');

    $response = $this->handle($this->signedRequest('/x402/catalog'));
    self::assertSame(200, $response->getStatusCode());
    $payload = json_decode((string) $response->getContent(), TRUE);
    self::assertSame(2, $payload['meta']['count']);
    self::assertCount(2, $payload['data']);

    $items = [];
    foreach ($payload['data'] as $item) {
      $items[$item['identifier']] = $item;
    }
    self::assertArrayHasKey($eligible->uuid(), $items);
    self::assertArrayHasKey($second->uuid(), $items);
    self::assertSame(30000, $items[$eligible->uuid()]['price']);
    self::assertSame(20000, $items[$second->uuid()]['price']);
    self::assertSame('Report excerpt', $items[$eligible->uuid()]['description']);
    self::assertTrue($items[$eligible->uuid()]['published']);
    self::assertSame('base-sepolia', $items[$eligible->uuid()]['network']);
    self::assertSame('USDC', $items[$eligible->uuid()]['asset']);
    foreach (['body', 'html', 'markdown', 'uid', 'author'] as $forbidden) {
      self::assertArrayNotHasKey($forbidden, $items[$eligible->uuid()]);
    }
  }

  /**
   * Signed article requests return Markdown; unknown articles return 404.
   */
  public function testArticleResponses(): void {
    $node = $this->createNode('report', TRUE, TRUE, 'active', 25000, 'Excerpt');

    $response = $this->handle($this->signedRequest('/x402/content/' . $node->uuid()));
    self::assertSame(200, $response->getStatusCode());
    $cacheControl = array_map('strtolower', array_map('trim', explode(',', (string) $response->headers->get('Cache-Control'))));
    foreach (['no-store', 'no-cache', 'must-revalidate', 'private'] as $directive) {
      self::assertContains($directive, $cacheControl);
    }
    self::assertSame('noindex, nofollow, noarchive', $response->headers->get('X-Robots-Tag'));
    $payload = json_decode((string) $response->getContent(), TRUE);
    self::assertSame('Eligible report', $payload['data']['title']);
    self::assertSame(25000, $payload['data']['price']);
    self::assertStringContainsString('Article body', $payload['data']['markdown']);

    $missing = $this->handle($this->signedRequest('/x402/content/does-not-exist'));
    self::assertSame(404, $missing->getStatusCode());
    self::assertSame(['error' => 'Article not found'], json_decode((string) $missing->getContent(), TRUE));
  }

  /**
   * Unsigned, malformed and replayed requests are rejected.
   */
  public function testOriginAuthentication(): void {
    $this->createNode('report', TRUE, TRUE, 'active', 0, 'Excerpt');

    self::assertSame(403, $this->handle(Request::create('/x402/catalog'))->getStatusCode());

    $bad = $this->signedRequest('/x402/catalog');
    $bad->headers->set('X-X402-Signature', str_repeat('0', 64));
    self::assertSame(403, $this->handle($bad)->getStatusCode());

    $nonce = '11111111111111111111111111111111';
    self::assertSame(200, $this->handle($this->signedRequest('/x402/catalog', $nonce))->getStatusCode());
    self::assertSame(403, $this->handle($this->signedRequest('/x402/catalog', $nonce))->getStatusCode());
  }

  /**
   * Disabled paywalls and unauthorised mainnet configuration fail closed.
   */
  public function testDisabledPaywallFailsClosed(): void {
    $this->config('x402_paywall.settings')->set('enabled', FALSE)->save();
    $this->container->get('router.builder')->rebuild();
    self::assertSame(403, $this->handle($this->signedRequest('/x402/catalog'))->getStatusCode());

    $this->config('x402_paywall.settings')
      ->set('enabled', TRUE)
      ->set('network', 'base')
      ->save();
    $this->container->get('router.builder')->rebuild();
    self::assertSame(403, $this->handle($this->signedRequest('/x402/catalog'))->getStatusCode());
  }

  /**
   * Anonymous JSON:API body access is denied only on enabled bundles.
   */
  public function testJsonApiBodyAccess(): void {
    $this->config('x402_paywall.settings')->set('bundles', ['report' => TRUE, 'story' => FALSE])->save();
    $this->container->set('current_route_match', new RouteMatch(
      'jsonapi.node--report--individual.get',
      new Route('/jsonapi/node/report/{uuid}', ['_is_jsonapi' => TRUE])
    ));

    $hook = new FieldAccessHooks(
      $this->container->get('current_route_match'),
      $this->container->get('config.factory')
    );
    $anonymous = User::load(0);
    $authenticated = User::create(['uid' => 1, 'name' => 'editor', 'status' => 1]);

    $reportBody = $this->container->get('entity_field.manager')
      ->getFieldDefinitions('node', 'report')['body'];
    $storyBody = $this->container->get('entity_field.manager')
      ->getFieldDefinitions('node', 'story')['body'];

    self::assertTrue($hook->entityFieldAccess('view', $reportBody, $anonymous)->isForbidden());
    self::assertTrue($hook->entityFieldAccess('view', $storyBody, $anonymous)->isNeutral());
    self::assertTrue($hook->entityFieldAccess('view', $reportBody, $authenticated)->isNeutral());
    self::assertTrue($hook->entityFieldAccess('update', $reportBody, $anonymous)->isNeutral());

    $this->container->set('current_route_match', new RouteMatch(
      'entity.node.canonical',
      new Route('/node/{node}')
    ));
    $nonJsonApiHook = new FieldAccessHooks(
      $this->container->get('current_route_match'),
      $this->container->get('config.factory')
    );
    self::assertTrue($nonJsonApiHook->entityFieldAccess('view', $reportBody, $anonymous)->isNeutral());
  }

  /**
   * Creates a node with explicit x402 field values.
   */
  private function createNode(string $bundle, bool $published, bool $protected, string $status, int $price, string $excerpt): Node {
    $node = Node::create([
      'type' => $bundle,
      'title' => 'Eligible report',
      'status' => $published ? 1 : 0,
      'uid' => 0,
      'created' => 1700000000,
      'body' => ['value' => '<p>Article body text.</p>'],
      'field_excerpt' => [['value' => $excerpt]],
      FieldDefinitionProvider::PROTECTED => $protected,
      FieldDefinitionProvider::PRICE => $price,
      FieldDefinitionProvider::STATUS => $status,
    ]);
    $node->save();
    return $node;
  }

  /**
   * Builds a valid signed GET request.
   */
  private function signedRequest(string $path, ?string $nonce = NULL): Request {
    $timestamp = (string) $this->container->get('datetime.time')->getCurrentTime();
    $nonce ??= bin2hex(random_bytes(16));
    $request = Request::create($path, 'GET');
    $canonical = implode("\n", [
      'x402-origin-v1',
      $timestamp,
      $nonce,
      'default',
      'GET',
      $path,
      '',
      hash('sha256', ''),
    ]);
    $request->headers->set('X-X402-Key-Id', 'default');
    $request->headers->set('X-X402-Timestamp', $timestamp);
    $request->headers->set('X-X402-Nonce', $nonce);
    $request->headers->set('X-X402-Signature', hash_hmac('sha256', $canonical, 'test-secret'));
    return $request;
  }

  /**
   * Handles a kernel request.
   */
  private function handle(Request $request) {
    return $this->container->get('http_kernel')->handle($request);
  }

}
