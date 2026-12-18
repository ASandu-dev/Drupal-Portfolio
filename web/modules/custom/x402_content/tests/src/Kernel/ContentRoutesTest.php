<?php

declare(strict_types=1);

namespace Drupal\Tests\x402_content\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\path_alias\Entity\PathAlias;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the signed catalog and article routes.
 *
 * Settings are injected with KernelTestBase::setSetting() because Drupal
 * 11.4 does not expose a Settings::set() method.
 */
#[Group('x402_content')]
#[RunTestsInSeparateProcesses]
final class ContentRoutesTest extends KernelTestBase {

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
    'datetime',
    'node',
    'path_alias',
    'taxonomy',
    'x402_content',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->setSetting('x402_origin_secrets', ['test-key' => 'test-secret']);

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('path_alias');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'field', 'filter', 'text', 'user', 'node', 'taxonomy']);

    Role::load(RoleInterface::ANONYMOUS_ID)->grantPermission('access content')->save();

    NodeType::create(['type' => 'blog_post', 'name' => 'Blog post'])->save();
    $this->createTextField('body', 'text_with_summary');
    $this->createTextField('field_excerpt', 'text_long');
    $this->createField('field_reading_time', 'integer');
    $this->createField('field_published_date', 'datetime');
    FieldStorageConfig::create([
      'field_name' => 'field_tags',
      'entity_type' => 'node',
      'type' => 'entity_reference',
      'settings' => ['target_type' => 'taxonomy_term'],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_tags',
      'entity_type' => 'node',
      'bundle' => 'blog_post',
      'label' => 'Tags',
    ])->save();

    $this->container->get('router.builder')->rebuild();
  }

  /**
   * Unsigned requests receive a 403.
   */
  public function testUnsignedRequestIsForbidden(): void {
    $response = $this->handle(Request::create('/ai-content/catalog'));
    self::assertSame(403, $response->getStatusCode());
  }

  /**
   * A valid signature returns article and catalog payloads with safe headers.
   */
  public function testSignedRequests(): void {
    $node = $this->createArticle(TRUE);
    PathAlias::create([
      'path' => '/node/' . $node->id(),
      'alias' => '/blog/signed-article',
    ])->save();

    $response = $this->handle($this->signedRequest('/ai-content/' . $node->id()));
    self::assertSame(200, $response->getStatusCode());
    $cacheControl = array_map('strtolower', array_map('trim', explode(',', (string) $response->headers->get('Cache-Control'))));
    sort($cacheControl);
    self::assertSame(['must-revalidate', 'no-cache', 'no-store', 'private'], $cacheControl);
    self::assertSame('noindex, nofollow, noarchive', $response->headers->get('X-Robots-Tag'));

    $payload = json_decode((string) $response->getContent(), TRUE);
    self::assertSame('Signed article', $payload['data']['title']);
    self::assertSame('/blog/signed-article', $payload['data']['alias']);
    self::assertSame('signed-article', $payload['data']['slug']);
    self::assertSame(4, $payload['data']['reading_time']);
    self::assertSame('Article body text.', $payload['data']['excerpt']);
    self::assertStringContainsString('<p>Article body text.</p>', $payload['data']['html']);
    self::assertStringContainsString('Article body text.', $payload['data']['markdown']);

    $catalogResponse = $this->handle($this->signedRequest('/ai-content/catalog'));
    self::assertSame(200, $catalogResponse->getStatusCode());
    $catalog = json_decode((string) $catalogResponse->getContent(), TRUE);
    self::assertSame(1, $catalog['meta']['count']);
    $expectedKeys = ['id', 'uuid', 'alias', 'slug', 'title', 'published', 'excerpt', 'reading_time', 'tags'];
    self::assertSame($expectedKeys, array_keys($catalog['data'][0]));
    foreach (['body', 'html', 'markdown'] as $forbiddenKey) {
      self::assertArrayNotHasKey($forbiddenKey, $catalog['data'][0]);
    }
  }

  /**
   * Unknown and unpublished articles return a signed 404.
   */
  public function testMissingArticles(): void {
    $unpublished = $this->createArticle(FALSE);
    foreach (['/ai-content/999999', '/ai-content/' . $unpublished->id()] as $path) {
      $response = $this->handle($this->signedRequest($path));
      self::assertSame(404, $response->getStatusCode(), $path);
      self::assertSame(['error' => 'Article not found'], json_decode((string) $response->getContent(), TRUE));
      $cacheControl = array_map('strtolower', array_map('trim', explode(',', (string) $response->headers->get('Cache-Control'))));
      sort($cacheControl);
      self::assertSame(['must-revalidate', 'no-cache', 'no-store', 'private'], $cacheControl);
    }
  }

  /**
   * Creates a blog post for the tests.
   */
  private function createArticle(bool $published): Node {
    $node = Node::create([
      'type' => 'blog_post',
      'title' => 'Signed article',
      'status' => $published ? 1 : 0,
      'uid' => 0,
      'created' => 1700000000,
      'body' => ['value' => '<p>Article body text.</p>'],
      'field_excerpt' => 'Article body text.',
      'field_reading_time' => 4,
    ]);
    $node->save();
    return $node;
  }

  /**
   * Creates a text field on blog posts.
   */
  private function createTextField(string $name, string $type): void {
    $this->createField($name, $type);
  }

  /**
   * Creates a field on blog posts.
   */
  private function createField(string $name, string $type): void {
    FieldStorageConfig::create([
      'field_name' => $name,
      'entity_type' => 'node',
      'type' => $type,
    ])->save();
    FieldConfig::create([
      'field_name' => $name,
      'entity_type' => 'node',
      'bundle' => 'blog_post',
      'label' => $name,
    ])->save();
  }

  /**
   * Creates a request signed with the test key.
   */
  private function signedRequest(string $path): Request {
    $timestamp = (string) $this->container->get('datetime.time')->getCurrentTime();
    $nonce = bin2hex(random_bytes(16));
    $request = Request::create($path, 'GET');
    $canonical = implode("\n", [
      'x402-origin-v1',
      $timestamp,
      $nonce,
      'test-key',
      'GET',
      $path,
      '',
      hash('sha256', ''),
    ]);
    $request->headers->set('X-X402-Key-Id', 'test-key');
    $request->headers->set('X-X402-Timestamp', $timestamp);
    $request->headers->set('X-X402-Nonce', $nonce);
    $request->headers->set('X-X402-Signature', hash_hmac('sha256', $canonical, 'test-secret'));
    return $request;
  }

  /**
   * Handles a request through the Drupal HTTP kernel.
   */
  private function handle(Request $request) {
    return $this->container->get('http_kernel')->handle($request);
  }

}
