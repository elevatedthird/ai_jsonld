<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld\Cache;

use Drupal\ai_jsonld\AiJsonldSchemaStorage;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Database\Connection;

/**
 * Flags JSON-LD for a staleness check when a tracked cache tag is invalidated.
 *
 * Only sets needs_check; cron confirms with a content hash. No AI calls.
 */
class SchemaTagInvalidator implements CacheTagsInvalidatorInterface {

  public function __construct(
    protected Connection $database,
    protected TagFilter $tagFilter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function invalidateTags(array $tags): void {
    $tags = $this->tagFilter->filter($tags);
    if (!$tags) {
      return;
    }
    try {
      foreach (array_chunk($tags, 500) as $chunk) {
        $ids = $this->database->select(AiJsonldSchemaStorage::TAG_TABLE, 't')
          ->fields('t', ['schema_id'])
          ->condition('t.tag', $chunk, 'IN');
        $this->database->update('ai_jsonld_schema')
          ->fields(['needs_check' => 1])
          ->condition('needs_check', 0)
          ->condition('id', $ids, 'IN')
          ->execute();
      }
    }
    catch (\Exception) {
      // Tables do not exist while the module is being installed. Never let
      // staleness tracking break cache invalidation.
    }
  }

}
