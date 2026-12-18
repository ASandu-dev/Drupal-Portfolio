<?php

declare(strict_types=1);

namespace Drupal\Tests\x402_content\Kernel;

use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\Session\AnonymousUserSession;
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
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tests that body field access is scoped to anonymous JSON:API requests only.
 *
 * The denial is implemented as an `entity_field_access` hook. These tests
 * exercise every JSON:API surface that could otherwise leak the field:
 * collections, individual resources, sparse fieldsets and filters. They also
 * assert the negative space: authenticated clients, other bundles and
 * non-JSON:API routes keep the body.
 */
#[Group('x402_content')]
#[RunTestsInSeparateProcesses]
final class JsonApiFieldAccessTest extends KernelTestBase {

  /**
   * The blog post used by the assertions.
   */
  private Node $blogPost;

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
    'path_alias',
    'serialization',
    'file',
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
    $this->installEntitySchema('path_alias');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'field', 'filter', 'text', 'user', 'node', 'jsonapi']);

    $anonymous = Role::load(RoleInterface::ANONYMOUS_ID);
    $anonymous->grantPermission('access content')->save();
    $authenticated = Role::load(RoleInterface::AUTHENTICATED_ID);
    $authenticated->grantPermission('access content')->save();

    NodeType::create(['type' => 'blog_post', 'name' => 'Blog post'])->save();
    NodeType::create(['type' => 'page', 'name' => 'Basic page'])->save();

    FieldStorageConfig::create([
      'field_name' => 'body',
      'entity_type' => 'node',
      'type' => 'text_with_summary',
    ])->save();
    foreach (['blog_post', 'page'] as $bundle) {
      FieldConfig::create([
        'field_name' => 'body',
        'entity_type' => 'node',
        'bundle' => $bundle,
        'label' => 'Body',
      ])->save();
      EntityViewDisplay::create([
        'targetEntityType' => 'node',
        'bundle' => $bundle,
        'mode' => 'default',
        'status' => TRUE,
      ])->setComponent('body', [
        'type' => 'text_default',
        'label' => 'hidden',
        'settings' => [],
        'third_party_settings' => [],
      ])->save();
    }

    $this->blogPost = Node::create([
      'type' => 'blog_post',
      'title' => 'Human readable article',
      'status' => 1,
      'uid' => 0,
      'body' => ['value' => '<p>Visible in rendered pages.</p>'],
    ]);
    $this->blogPost->save();
    Node::create([
      'type' => 'page',
      'title' => 'Ordinary page',
      'status' => 1,
      'uid' => 0,
      'body' => ['value' => '<p>Not a premium article.</p>'],
    ])->save();
    PathAlias::create([
      'path' => '/node/' . $this->blogPost->id(),
      'alias' => '/blog/jsonapi-article',
    ])->save();

    $this->container->get('router.builder')->rebuild();
  }

  /**
   * Anonymous JSON:API collections omit the body field.
   */
  public function testAnonymousCollectionHasNoBody(): void {
    $attributes = $this->firstCollectionAttributes('/jsonapi/node/blog_post');
    self::assertArrayNotHasKey('body', $attributes);
    self::assertArrayHasKey('title', $attributes);
  }

  /**
   * Anonymous JSON:API individual resources omit the body field.
   */
  public function testAnonymousIndividualResourceHasNoBody(): void {
    $payload = $this->jsonApiPayload('/jsonapi/node/blog_post/' . $this->blogPost->uuid());
    self::assertArrayNotHasKey('body', $payload['data']['attributes']);
    self::assertSame('Human readable article', $payload['data']['attributes']['title']);
  }

  /**
   * A sparse fieldset cannot be used to explicitly request the body.
   */
  public function testAnonymousSparseFieldsetCannotRequestBody(): void {
    $payload = $this->jsonApiPayload('/jsonapi/node/blog_post?fields[node--blog_post]=body,title');
    self::assertNotEmpty($payload['data']);
    $attributes = $payload['data'][0]['attributes'];
    self::assertArrayNotHasKey('body', $attributes);
    self::assertArrayHasKey('title', $attributes);
  }

  /**
   * Anonymous filters on the body are rejected, not silently ignored.
   *
   * JSON:API resolves filter fields through `entity_field_access` and throws
   * an access-denied error when the field is not viewable.
   */
  public function testAnonymousBodyFilterIsDenied(): void {
    $response = $this->jsonApiResponse('/jsonapi/node/blog_post?filter[body.value][operator]=CONTAINS&filter[body.value][value]=Visible');
    self::assertSame(403, $response->getStatusCode());
  }

  /**
   * Authenticated clients (the publishing workflow) can still filter on body.
   */
  public function testAuthenticatedBodyFilterIsAllowed(): void {
    $this->container->get('current_user')->setAccount($this->createAuthenticatedUser());

    $payload = $this->jsonApiPayload('/jsonapi/node/blog_post?filter[body.value][operator]=CONTAINS&filter[body.value][value]=Visible');
    self::assertNotEmpty($payload['data']);
    self::assertArrayHasKey('body', $payload['data'][0]['attributes']);
  }

  /**
   * Authenticated clients still receive the body field.
   */
  public function testAuthenticatedCollectionHasBody(): void {
    $this->container->get('current_user')->setAccount($this->createAuthenticatedUser());

    $attributes = $this->firstCollectionAttributes('/jsonapi/node/blog_post');
    self::assertArrayHasKey('body', $attributes);
  }

  /**
   * The denial is bundle-scoped and does not hide other bundles' bodies.
   */
  public function testBodyIsStillExposedForOtherBundles(): void {
    $attributes = $this->firstCollectionAttributes('/jsonapi/node/page');
    self::assertArrayHasKey('body', $attributes);
  }

  /**
   * The human-facing alias still renders the body to anonymous visitors.
   */
  public function testHumanPageStillRendersBody(): void {
    $this->container->get('current_user')->setAccount(new AnonymousUserSession());
    $response = $this->container->get('http_kernel')->handle(Request::create('/blog/jsonapi-article'));
    self::assertSame(200, $response->getStatusCode());
    self::assertStringContainsString('Visible in rendered pages.', (string) $response->getContent());
  }

  /**
   * Field access is neutral outside JSON:API routes.
   *
   * This is the guarantee that HTML rendering and any other consumer of field
   * access is untouched by the restriction.
   */
  public function testFieldAccessIsNeutralOutsideJsonApi(): void {
    $access = $this->blogPost->get('body')->access('view', new AnonymousUserSession(), TRUE);
    self::assertFalse($access->isForbidden());
    self::assertTrue($access->isAllowed());
  }

  /**
   * Returns the first resource attributes of a JSON:API collection.
   *
   * @return array<string, mixed>
   *   The attributes object.
   */
  private function firstCollectionAttributes(string $uri): array {
    $payload = $this->jsonApiPayload($uri);
    self::assertNotEmpty($payload['data']);
    return $payload['data'][0]['attributes'];
  }

  /**
   * Fetches and decodes a JSON:API resource, asserting a 200 response.
   *
   * @return array<string, mixed>
   *   The decoded JSON:API document.
   */
  private function jsonApiPayload(string $uri): array {
    $response = $this->jsonApiResponse($uri);
    self::assertSame(200, $response->getStatusCode(), 'Unexpected status for ' . $uri . ': ' . (string) $response->getContent());
    return json_decode((string) $response->getContent(), TRUE);
  }

  /**
   * Issues a JSON:API request through the kernel.
   */
  private function jsonApiResponse(string $uri, string $method = 'GET'): Response {
    $request = Request::create($uri, $method);
    $request->headers->set('Accept', 'application/vnd.api+json');
    return $this->container->get('http_kernel')->handle($request);
  }

  /**
   * Creates an authenticated account with the content permission.
   */
  private function createAuthenticatedUser(): User {
    $user = User::create(['name' => 'service-account', 'status' => 1]);
    $user->save();
    return $user;
  }

}
