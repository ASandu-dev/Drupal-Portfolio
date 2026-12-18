<?php

declare(strict_types=1);

namespace Drupal\Tests\x402_content\Functional;

use Drupal\node\Entity\Node;
use Drupal\path_alias\Entity\PathAlias;
use Drupal\Tests\BrowserTestBase;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\Group;

/**
 * Confirms that the JSON:API body restriction does not affect human pages.
 */
#[Group('x402_content')]
final class HumanBlogAccessTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'node',
    'field',
    'text',
    'filter',
    'path_alias',
    'x402_content',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * A public blog page still renders its body for anonymous visitors.
   */
  public function testBlogPageRendersBody(): void {
    Role::load(RoleInterface::ANONYMOUS_ID)->grantPermission('access content')->save();

    $this->drupalCreateContentType(['type' => 'blog_post', 'name' => 'Blog post']);
    $node = Node::create([
      'type' => 'blog_post',
      'title' => 'Human article',
      'status' => 1,
      'uid' => 0,
      'body' => ['value' => '<p>This body is visible to people.</p>'],
    ]);
    $node->save();
    PathAlias::create([
      'path' => '/node/' . $node->id(),
      'alias' => '/blog/human-article',
    ])->save();

    $this->drupalGet('/blog/human-article');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('This body is visible to people.');
  }

}
