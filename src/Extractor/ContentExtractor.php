<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld\Extractor;

use Drupal\ai_jsonld\Render\RenderedContent;
use Drupal\Component\Utility\Html;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Strips noise from rendered HTML so Claude gets content, not markup.
 */
class ContentExtractor implements ContentExtractorInterface {

  /**
   * Elements removed along with their contents.
   */
  protected const REMOVE = ['script', 'style', 'svg', 'noscript', 'template', 'iframe', 'form', 'button', 'input', 'select', 'textarea', 'label'];

  /**
   * Wrapper elements replaced by their children.
   */
  protected const UNWRAP = ['div', 'span', 'section', 'article'];

  /**
   * Attributes kept, keyed by tag name.
   */
  protected const KEEP_ATTRIBUTES = [
    'a' => ['href'],
    'img' => ['src', 'alt'],
  ];

  public function __construct(
    protected RequestStack $requestStack,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function extract(RenderedContent $content): string {
    $dom = Html::load($content->html);
    $xpath = new \DOMXPath($dom);

    $remove = '//comment()|//' . implode('|//', static::REMOVE);
    foreach ($xpath->query($remove) as $node) {
      $node->parentNode?->removeChild($node);
    }

    foreach ($xpath->query('//body//*[@*]') as $element) {
      assert($element instanceof \DOMElement);
      $keep = static::KEEP_ATTRIBUTES[$element->tagName] ?? [];
      $names = [];
      foreach ($element->attributes as $attribute) {
        $names[] = $attribute->nodeName;
      }
      foreach (array_diff($names, $keep) as $name) {
        $element->removeAttribute($name);
      }
    }

    foreach ($xpath->query('//body//' . implode('|//body//', static::UNWRAP)) as $element) {
      $parent = $element->parentNode;
      if (!$parent) {
        continue;
      }
      // Pad block wrappers so adjacent text does not run together.
      $pad = $element->nodeName !== 'span';
      if ($pad) {
        $parent->insertBefore($dom->createTextNode(' '), $element);
      }
      while ($element->firstChild) {
        $parent->insertBefore($element->firstChild, $element);
      }
      if ($pad) {
        $parent->insertBefore($dom->createTextNode(' '), $element);
      }
      $parent->removeChild($element);
    }

    $html = Html::serialize($dom);

    $request = $this->requestStack->getCurrentRequest();
    if ($request) {
      $html = Html::transformRootRelativeUrlsToAbsolute($html, $request->getSchemeAndHttpHost());
    }

    return trim((string) preg_replace('/\s+/u', ' ', $html));
  }

}
