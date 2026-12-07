<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld\Extractor;

use Drupal\ai_jsonld\Render\RenderedContent;

/**
 * Reduces rendered HTML to compact markup for an LLM prompt.
 */
interface ContentExtractorInterface {

  /**
   * Cleans rendered HTML.
   *
   * @param \Drupal\ai_jsonld\Render\RenderedContent $content
   *   The rendered content.
   *
   * @return string
   *   Attribute-free semantic HTML with collapsed whitespace.
   */
  public function extract(RenderedContent $content): string;

}
