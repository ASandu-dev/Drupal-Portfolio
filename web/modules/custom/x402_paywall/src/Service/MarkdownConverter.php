<?php

declare(strict_types=1);

namespace Drupal\x402_paywall\Service;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Converts a small, deterministic subset of HTML into Markdown.
 *
 * This intentionally uses only PHP's DOM extension; no Markdown library is
 * required. Unknown elements are unwrapped so that their text is preserved.
 */
final class MarkdownConverter {

  private const ESCAPE_MAP = [
    '\\' => '\\\\',
    '`' => '\\`',
    '*' => '\\*',
    '_' => '\\_',
    '[' => '\\[',
    ']' => '\\]',
    '<' => '\\<',
    '>' => '\\>',
    '#' => '\\#',
    '!' => '\\!',
    '|' => '\\|',
  ];

  private const INLINE_ELEMENTS = [
    'a', 'b', 'br', 'code', 'em', 'i', 's', 'small', 'span', 'strong', 'sub', 'sup', 'u',
  ];

  /**
   * Converts stored body HTML to Markdown.
   */
  public function convert(string $html): string {
    if (trim($html) === '') {
      return '';
    }

    $previous = libxml_use_internal_errors(TRUE);
    try {
      $dom = new DOMDocument();
      $dom->loadHTML('<meta http-equiv="content-type" content="text/html; charset=utf-8">' . $html, LIBXML_HTML_NODEFDTD);
      libxml_clear_errors();
      $body = $dom->getElementsByTagName('body')->item(0);
      $markdown = $body instanceof DOMNode ? $this->renderChildren($body) : '';
    }
    finally {
      libxml_clear_errors();
      libxml_use_internal_errors($previous);
    }

    $markdown = preg_replace('/[ \t]+\n/', "\n", $markdown) ?? $markdown;
    $markdown = preg_replace("/\n{3,}/", "\n\n", $markdown) ?? $markdown;
    return trim($markdown);
  }

  /**
   * Renders child nodes, separating block-level output with blank lines.
   */
  private function renderChildren(DOMNode $parent): string {
    $blocks = [];
    $inline = '';

    foreach ($parent->childNodes as $child) {
      if ($child instanceof DOMText || $this->isInline($child)) {
        $inline .= $this->renderNode($child);
        continue;
      }

      if ($inline !== '') {
        $blocks[] = trim($inline);
        $inline = '';
      }
      $block = $this->renderNode($child);
      if ($block !== '') {
        $blocks[] = $block;
      }
    }

    if ($inline !== '') {
      $blocks[] = trim($inline);
    }
    return implode("\n\n", array_filter($blocks, static fn (string $block): bool => $block !== ''));
  }

  /**
   * Renders a single node according to its element name.
   */
  private function renderNode(DOMNode $node): string {
    if ($node instanceof DOMText) {
      return $this->escapeText($node->textContent ?? '');
    }
    if (!$node instanceof DOMElement) {
      return $this->renderChildren($node);
    }

    $name = strtolower($node->nodeName);
    switch ($name) {
      case 'p':
      case 'div':
      case 'section':
      case 'article':
      case 'small':
      case 'span':
        return $this->renderChildren($node);

      case 'h1':
      case 'h2':
      case 'h3':
      case 'h4':
      case 'h5':
      case 'h6':
        $level = (int) substr($name, 1);
        $text = trim(preg_replace('/\s+/u', ' ', $this->renderChildren($node)) ?? '');
        return $text === '' ? '' : str_repeat('#', $level) . ' ' . $text;

      case 'pre':
        return $this->renderPre($node);

      case 'code':
        return $this->renderInlineCode($node->textContent ?? '');

      case 'ul':
      case 'ol':
        return $this->renderList($node, 0);

      case 'li':
        $text = $this->renderChildren($node);
        return $text === '' ? '' : '- ' . $text;

      case 'a':
        $text = trim($this->renderChildren($node));
        if ($text === '') {
          return '';
        }
        $href = trim($node->getAttribute('href'));
        if ($href === '') {
          return $text;
        }
        $href = str_replace([' ', '(', ')'], ['%20', '%28', '%29'], $href);
        return '[' . $text . '](' . $href . ')';

      case 'strong':
      case 'b':
        $text = $this->renderChildren($node);
        return $text === '' ? '' : '**' . $text . '**';

      case 'em':
      case 'i':
        $text = $this->renderChildren($node);
        return $text === '' ? '' : '*' . $text . '*';

      case 'br':
        return "  \n";

      case 'blockquote':
        $lines = explode("\n", trim($this->renderChildren($node)));
        return implode("\n", array_map(static fn (string $line): string => '> ' . $line, $lines));

      case 'hr':
        return '---';

      default:
        return $this->renderChildren($node);
    }
  }

  /**
   * Renders a pre block as a fenced code block.
   */
  private function renderPre(DOMElement $pre): string {
    $code = NULL;
    foreach ($pre->childNodes as $child) {
      if ($child instanceof DOMElement && strtolower($child->nodeName) === 'code') {
        $code = $child;
        break;
      }
    }

    $raw = rtrim(($code ?? $pre)->textContent ?? '', "\r\n");
    $language = '';
    if ($code instanceof DOMElement) {
      foreach (preg_split('/\s+/', trim($code->getAttribute('class'))) ?: [] as $class) {
        if (str_starts_with($class, 'language-')) {
          $language = preg_replace('/[^A-Za-z0-9_.+#-]/', '', substr($class, 9)) ?? '';
          break;
        }
      }
    }

    $fence = $this->fence($raw, 3);
    return $fence . $language . "\n" . $raw . "\n" . $fence;
  }

  /**
   * Renders inline code with a delimiter longer than any internal run.
   */
  private function renderInlineCode(string $raw): string {
    if ($raw === '') {
      return '';
    }
    $fence = $this->fence($raw, 1);
    $padded = str_starts_with($raw, '`') || str_ends_with($raw, '`');
    return $fence . ($padded ? ' ' : '') . $raw . ($padded ? ' ' : '') . $fence;
  }

  /**
   * Returns a run of backticks that cannot occur inside the content.
   */
  private function fence(string $content, int $minimum): string {
    $longest = 0;
    if (preg_match_all('/`+/', $content, $matches) > 0) {
      foreach ($matches[0] as $run) {
        $longest = max($longest, strlen($run));
      }
    }
    return str_repeat('`', max($minimum, $longest + 1));
  }

  /**
   * Renders ordered and unordered lists, including nested lists.
   */
  private function renderList(DOMElement $list, int $depth): string {
    $ordered = strtolower($list->nodeName) === 'ol';
    $indexAttr = trim($list->getAttribute('start'));
    $index = $ordered && $indexAttr !== '' && ctype_digit($indexAttr) ? (int) $indexAttr : 1;
    $lines = [];

    foreach ($list->childNodes as $child) {
      if (!$child instanceof DOMElement || strtolower($child->nodeName) !== 'li') {
        continue;
      }
      $prefix = $ordered ? $index . '. ' : '- ';
      if ($ordered) {
        $index++;
      }

      $parts = [];
      $inline = '';
      foreach ($child->childNodes as $itemChild) {
        if ($itemChild instanceof DOMElement && in_array(strtolower($itemChild->nodeName), ['ul', 'ol'], TRUE)) {
          if ($inline !== '') {
            $parts[] = trim($inline);
            $inline = '';
          }
          $parts[] = $this->renderList($itemChild, $depth + 1);
          continue;
        }
        $inline .= $this->renderNode($itemChild);
      }
      if ($inline !== '') {
        $parts[] = trim($inline);
      }

      $content = implode("\n", array_filter($parts, static fn (string $part): bool => $part !== ''));
      $lines[] = $prefix . $content;
    }

    if ($depth > 0) {
      $lines = array_map(static fn (string $line): string => '  ' . $line, $lines);
    }
    return implode("\n", $lines);
  }

  /**
   * Escapes Markdown-significant characters in text nodes.
   */
  private function escapeText(string $text): string {
    $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
    return strtr($text, self::ESCAPE_MAP);
  }

  /**
   * Determines whether a node is inline and should not force a block break.
   */
  private function isInline(DOMNode $node): bool {
    return $node instanceof DOMElement && in_array(strtolower($node->nodeName), self::INLINE_ELEMENTS, TRUE);
  }

}
