<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld\Render;

/**
 * The rendered front-end HTML of an entity.
 */
final class RenderedContent {

  /**
   * Constructs a RenderedContent object.
   *
   * @param string $html
   *   The rendered HTML.
   * @param string[] $cacheTags
   *   Cache tags bubbled up while rendering.
   * @param string $langcode
   *   The langcode of the rendered translation.
   * @param string $label
   *   The entity label.
   * @param string $url
   *   The absolute canonical URL, or an empty string if there is none.
   */
  public function __construct(
    public readonly string $html,
    public readonly array $cacheTags,
    public readonly string $langcode,
    public readonly string $label,
    public readonly string $url,
  ) {}

}
