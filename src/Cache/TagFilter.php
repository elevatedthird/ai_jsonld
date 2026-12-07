<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld\Cache;

/**
 * Drops cache tags too broad to signal that one page changed.
 */
class TagFilter {

  /**
   * Used when the module's config is not available yet.
   */
  public const DEFAULT_IGNORED = [
    '*_list',
    '*_list:*',
    'config:*',
    'rendered',
    'http_response',
    'library_info',
    'route_match',
    '4xx-response',
    'local_task',
    'theme_registry',
    'entity_types',
    'entity_bundles',
    'entity_field_info',
  ];

  /**
   * Constructs a TagFilter.
   *
   * @param \Closure $configFactory
   *   Returns the config factory. A closure avoids a circular dependency,
   *   since this runs inside cache tag invalidation.
   */
  public function __construct(
    protected \Closure $configFactory,
  ) {}

  /**
   * Returns only the tags worth tracking.
   *
   * @param string[] $tags
   *   Cache tags.
   *
   * @return string[]
   *   Tracked tags.
   */
  public function filter(array $tags): array {
    $patterns = $this->patterns();
    $kept = [];
    foreach (array_unique($tags) as $tag) {
      $tag = (string) $tag;
      // Skip this module's own tags and anything too long for the index.
      if ($tag === '' || strlen($tag) > 255 || str_starts_with($tag, 'ai_jsonld')) {
        continue;
      }
      foreach ($patterns as $pattern) {
        if (fnmatch($pattern, $tag)) {
          continue 2;
        }
      }
      $kept[] = $tag;
    }
    return $kept;
  }

  /**
   * Returns the configured ignore patterns.
   *
   * @return string[]
   *   Glob patterns.
   */
  protected function patterns(): array {
    $patterns = ($this->configFactory)()->get('ai_jsonld.settings')->get('ignored_tags');
    return is_array($patterns) ? $patterns : self::DEFAULT_IGNORED;
  }

}
