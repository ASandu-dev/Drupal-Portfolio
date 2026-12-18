<?php

declare(strict_types=1);

namespace Drupal\Tests\x402_content\Functional;

use Drupal\Component\Serialization\Json;
use Drupal\Core\User\UserInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Representative x402 workflow compatibility test.
 *
 * IMPORTANT: this is NOT a real n8n workflow export. It reproduces the raw
 * JSON:API calls a workflow would make (create, patch, read back) until the
 * actual workflow export is supplied and can be replayed verbatim.
 */
#[Group('x402_content')]
final class N8nCompatibilityTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'node',
    'field',
    'text',
    'filter',
    'taxonomy',
    'serialization',
    'jsonapi',
    'path_alias',
    'x402_content',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  private UserInterface $serviceAccount;

  private string $servicePassword;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalCreateContentType(['type' => 'blog_post', 'name' => 'Blog post']);
    foreach ([
      'field_excerpt' => 'text_long',
      'field_reading_time' => 'integer',
      'field_published_date' => 'datetime',
    ] as $name => $type) {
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

    Vocabulary::create(['vid' => 'tags', 'name' => 'Tags'])->save();
    Term::create(['vid' => 'tags', 'name' => 'Security'])->save();

    $this->serviceAccount = $this->drupalCreateUser([
      'access content',
      'create blog_post content',
      'edit any blog_post content',
    ]);
    $this->servicePassword = (string) $this->serviceAccount->passRaw;
  }

  /**
   * A JSON:API workflow can create and patch all expected fields.
   */
  public function testCreateAndPatchViaJsonApi(): void {
    $term = $this->container->get('entity_type.manager')->getStorage('taxonomy_term')->loadByProperties(['name' => 'Security']);
    $termUuid = reset($term)->uuid();

    $response = $this->jsonApiRequest('POST', '/jsonapi/node/blog_post', [
      'data' => [
        'type' => 'node--blog_post',
        'attributes' => [
          'title' => 'Workflow article',
          'status' => 1,
          'body' => [
            'value' => '<p>Created by a representative workflow.</p>',
            'format' => 'plain_text',
          ],
          'field_excerpt' => 'Created excerpt',
          'field_reading_time' => 3,
          'field_published_date' => '2025-01-15T09:00:00',
        ],
        'relationships' => [
          'field_tags' => [
            'data' => [['type' => 'taxonomy_term--tags', 'id' => $termUuid]],
          ],
        ],
      ],
    ]);
    self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());

    $created = json_decode((string) $response->getContent(), TRUE);
    $nid = (int) $created['data']['id'];
    $node = $this->container->get('entity_type.manager')->getStorage('node')->load($nid);
    self::assertNotNull($node);
    self::assertSame('<p>Created by a representative workflow.</p>', $node->get('body')->value);
    self::assertSame('Created excerpt', $node->get('field_excerpt')->value);
    self::assertSame(3, (int) $node->get('field_reading_time')->value);
    self::assertSame('2025-01-15T09:00:00', $node->get('field_published_date')->value);

    $response = $this->jsonApiRequest('PATCH', '/jsonapi/node/blog_post/' . $created['data']['id'], [
      'data' => [
        'type' => 'node--blog_post',
        'id' => $created['data']['id'],
        'attributes' => [
          'body' => [
            'value' => '<p>Updated by a representative workflow.</p>',
            'format' => 'plain_text',
          ],
          'field_excerpt' => 'Updated excerpt',
          'field_reading_time' => 9,
          'field_published_date' => '2025-02-01T12:30:00',
        ],
      ],
    ]);
    self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

    $this->container->get('entity_type.manager')->getStorage('node')->resetCache([$nid]);
    $node = $this->container->get('entity_type.manager')->getStorage('node')->load($nid);
    self::assertNotNull($node);
    self::assertSame('<p>Updated by a representative workflow.</p>', $node->get('body')->value);
    self::assertSame('Updated excerpt', $node->get('field_excerpt')->value);
    self::assertSame(9, (int) $node->get('field_reading_time')->value);
    self::assertSame('2025-02-01T12:30:00', $node->get('field_published_date')->value);
    self::assertSame('Security', $node->get('field_tags')->referencedEntities()[0]->getName());
  }

  /**
   * Sends a JSON:API request with the service account's basic credentials.
   */
  private function jsonApiRequest(string $method, string $uri, ?array $payload = NULL): Response {
    $request = Request::create($uri, $method, [], [], [], [
      'PHP_AUTH_USER' => $this->serviceAccount->getAccountName(),
      'PHP_AUTH_PW' => $this->servicePassword,
    ], $payload === NULL ? NULL : Json::encode($payload));
    $request->headers->set('Accept', 'application/vnd.api+json');
    $request->headers->set('Content-Type', 'application/vnd.api+json');
    return $this->container->get('http_kernel')->handle($request);
  }

}
