<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld;

use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\Sql\SqlContentEntityStorageSchema;

/**
 * Adds lookup indexes to the JSON-LD schema table.
 */
class AiJsonldSchemaStorageSchema extends SqlContentEntityStorageSchema {

  /**
   * {@inheritdoc}
   */
  protected function getEntitySchema(ContentEntityTypeInterface $entity_type, $reset = FALSE) {
    $schema = parent::getEntitySchema($entity_type, $reset);
    $table = $this->storage->getBaseTable();
    $schema[$table]['unique keys']['ai_jsonld_schema__target'] = ['target_entity_type', 'target_id', 'langcode'];
    $schema[$table]['indexes']['ai_jsonld_schema__needs_check'] = ['needs_check'];
    $schema[$table]['indexes']['ai_jsonld_schema__checked'] = ['checked'];
    return $schema;
  }

}
