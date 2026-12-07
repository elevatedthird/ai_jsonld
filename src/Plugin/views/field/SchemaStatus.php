<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld\Plugin\views\field;

use Drupal\ai_jsonld\Entity\AiJsonldSchemaInterface;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

/**
 * Shows the computed status of a JSON-LD row.
 */
#[ViewsField('ai_jsonld_status')]
class SchemaStatus extends FieldPluginBase {

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    $this->ensureMyTable();
  }

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values): string {
    $schema = $this->getEntity($values);
    return $schema instanceof AiJsonldSchemaInterface ? (string) $schema->getStatusLabel() : '';
  }

}
