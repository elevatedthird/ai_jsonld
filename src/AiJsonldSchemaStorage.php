<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld;

use Drupal\ai_jsonld\Entity\AiJsonldSchemaInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\Sql\SqlContentEntityStorage;

/**
 * Storage for JSON-LD schema rows and their cache tag index.
 */
class AiJsonldSchemaStorage extends SqlContentEntityStorage {

  /**
   * The cache tag index table.
   */
  public const TAG_TABLE = 'ai_jsonld_tag';

  /**
   * Loads the row for one translation of an entity.
   */
  public function loadForEntity(ContentEntityInterface $entity, ?string $langcode = NULL): ?AiJsonldSchemaInterface {
    $schemas = $this->loadByTarget($entity->getEntityTypeId(), $entity->id(), $langcode ?? $entity->language()->getId());
    return $schemas ? reset($schemas) : NULL;
  }

  /**
   * Loads the row for one translation of an entity, or creates an unsaved one.
   */
  public function loadOrCreateForEntity(ContentEntityInterface $entity, ?string $langcode = NULL): AiJsonldSchemaInterface {
    $langcode ??= $entity->language()->getId();
    return $this->loadForEntity($entity, $langcode) ?? $this->create([
      'target_entity_type' => $entity->getEntityTypeId(),
      'target_id' => $entity->id(),
      'langcode' => $langcode,
    ]);
  }

  /**
   * Loads all rows for a target, optionally limited to one language.
   *
   * @return \Drupal\ai_jsonld\Entity\AiJsonldSchemaInterface[]
   *   Schema rows keyed by ID.
   */
  public function loadByTarget(string $entity_type_id, int|string $entity_id, ?string $langcode = NULL): array {
    $query = $this->getQuery()
      ->accessCheck(FALSE)
      ->condition('target_entity_type', $entity_type_id)
      ->condition('target_id', $entity_id);
    if ($langcode !== NULL) {
      $query->condition('langcode', $langcode);
    }
    $ids = $query->execute();
    return $ids ? $this->loadMultiple($ids) : [];
  }

  /**
   * Replaces the cache tags tracked for a row.
   *
   * @param int $id
   *   The schema row ID.
   * @param string[] $tags
   *   Cache tags, already filtered.
   */
  public function setTags(int $id, array $tags): void {
    $transaction = $this->database->startTransaction();
    $this->database->delete(self::TAG_TABLE)->condition('schema_id', $id)->execute();
    $tags = array_unique($tags);
    if ($tags) {
      $insert = $this->database->insert(self::TAG_TABLE)->fields(['schema_id', 'tag']);
      foreach ($tags as $tag) {
        $insert->values(['schema_id' => $id, 'tag' => $tag]);
      }
      $insert->execute();
    }
    unset($transaction);
  }

  /**
   * Deletes the cache tags tracked for rows.
   *
   * @param int[] $ids
   *   Schema row IDs.
   */
  public function deleteTags(array $ids): void {
    if ($ids) {
      $this->database->delete(self::TAG_TABLE)->condition('schema_id', $ids, 'IN')->execute();
    }
  }

}
