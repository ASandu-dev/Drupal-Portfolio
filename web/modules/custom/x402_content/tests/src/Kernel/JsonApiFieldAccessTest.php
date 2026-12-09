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
use Drupal\user\Entity\User;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests that body field access is scoped to anonymous JSON:API requests only.
 */
#[Group('x402_content')]
final class JsonApiFieldAccessTest extends KernelTestBase {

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
    'path_alias',
    'serialization',
    'jsonapi',
    'x402_content',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'field', 'filter', 'text', 'user', 'node', 'jsonapi']);

    $anonymous = Role::load(RoleInterface::ANONYMOUS_ID);
    $anonymous->grantPermission('access content')->save();
    $authenticated = Role::load(RoleInterface::AUTHENTICATED_ID);
    $authenticated->grantPermission('access content')->save();

    NodeType::create(['type' => 'blog_post', 'name' => 'Blog post'])->save();
    FieldStorageConfig::create([
      'field_name' => 'body',
      'entity_type' => 'node',
      'type' => 'text_with_summary',
    ])->save();
    FieldConfig::create([
      'field_name' => 'body',
      'entity_type' => 'node',
      'bundle' => 'blog_post',
      'label' => 'Body',
    ])->save();

    $node = Node::create([
      'type' => 'blog_post',
      'title' => 'Human readable article',
      'status' => 1,
      'uid' => 0,
      'body' => ['value' => '<p>Visible in rendered pages.</p>'],
    ]);
    $node->save();
    PathAlias::create([
      'path' => '/node/' . $node->id(),
      'alias' => '/blog/jsonapi-article',
    ])->save();

    $this->container->get('router.builder')->rebuild();
  }

  /**
   * Anonymous JSON:API responses omit the body field.
   */
  public function testAnonymousJsonApiHasNoBody(): void {
    $attributes = $this->jsonApiAttributes();
    self::assertArrayNotHasKey('body', $attributes);
    self::assertArrayHasKey('title', $attributes);
  }

  /**
   * An authenticated service account still receives the body field.
   */
  public function testAuthenticatedJsonApiHasBody(): void {
    $user = User::create(['name' => 'service-account', 'status' => 1]);
    $user->save();
    $this->container->get('current_user')->setAccount($user);

    $attributes = $this->jsonApiAttributes();
    self::assertArrayHasKey('body', $attributes);
  }

  /**
   * The human-facing alias still renders the body to anonymous visitors.
   */
  public function testHumanPageStillRendersBody(): void {
    $this->container->get('current_user')->setAccount(new \Drupal\Core\Session\AnonymousUserSession());
    $response = $this->container->get('http_kernel')->handle(Request::create('/blog/jsonapi-article'));
    self::assertSame(200, $response->getStatusCode());
    self::assertStringContainsString('Visible in rendered pages.', (string) $response->getContent());
  }

  /**
   * Returns the first JSON:API resource attributes.
   *
   * @return array<string, mixed>
   *   The attributes object.
   */
  private function jsonApiAttributes(): array {
    $request = Request::create('/jsonapi/node/blog_post', 'GET');
    $request->headers->set('Accept', 'application/vnd.api+json');
    $response = $this->container->get('http_kernel')->handle($request);
    self::assertSame(200, $response->getStatusCode());
    $payload = json_decode((string) $response->getContent(), TRUE);
    self::assertNotEmpty($payload['data']);
    return $payload['data'][0]['attributes'];
  }

}
