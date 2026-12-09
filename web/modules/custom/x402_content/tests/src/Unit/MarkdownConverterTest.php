<?php

declare(strict_types=1);

namespace Drupal\Tests\x402_content\Unit;

use Drupal\x402_content\Service\MarkdownConverter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the deterministic HTML-to-Markdown conversion.
 */
#[Group('x402_content')]
final class MarkdownConverterTest extends TestCase {

  /**
   * Paragraphs and inline emphasis are converted.
   */
  public function testParagraph(): void {
    self::assertSame('Hello **world**.', $this->converter()->convert('<p>Hello <strong>world</strong>.</p>'));
  }

  /**
   * Headings keep their level.
   */
  public function testHeading(): void {
    self::assertSame('## Getting started', $this->converter()->convert('<h2>Getting started</h2>'));
    self::assertSame('### Details', $this->converter()->convert('<h3>Details</h3>'));
  }

  /**
   * Pre blocks become fenced code with a language hint.
   */
  public function testFencedCode(): void {
    $html = '<pre><code class="language-php">echo &quot;hi&quot;;</code></pre>';
    self::assertSame("```php\necho \"hi\";\n```", $this->converter()->convert($html));
  }

  /**
   * Lists keep item order.
   */
  public function testList(): void {
    $html = '<ul><li>One</li><li>Two</li></ul>';
    self::assertSame("- One\n- Two", $this->converter()->convert($html));
  }

  /**
   * Links keep their label and destination.
   */
  public function testLink(): void {
    $html = '<p>See <a href="https://example.com/docs">docs</a>.</p>';
    self::assertSame('See [docs](https://example.com/docs).', $this->converter()->convert($html));
  }

  /**
   * Inline code is delimited with backticks.
   */
  public function testInlineCode(): void {
    $html = '<p>Use <code>npm run build</code> now.</p>';
    self::assertSame('Use `npm run build` now.', $this->converter()->convert($html));
  }

  /**
   * Markdown-significant text characters are escaped.
   */
  public function testEscaping(): void {
    self::assertSame('Cost: 5 \\* 2 \\#tag', $this->converter()->convert('<p>Cost: 5 * 2 #tag</p>'));
  }

  /**
   * Empty input produces empty output.
   */
  public function testEmpty(): void {
    self::assertSame('', $this->converter()->convert(''));
  }

  /**
   * Creates the converter under test.
   */
  private function converter(): MarkdownConverter {
    return new MarkdownConverter();
  }

}
