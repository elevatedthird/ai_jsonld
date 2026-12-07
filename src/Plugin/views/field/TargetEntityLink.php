<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld\Plugin\views\field;

use Drupal\ai_jsonld\Entity\AiJsonldSchemaInterface;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

/**
 * Links to the entity a JSON-LD row belongs to.
 */
#[ViewsField('ai_jsonld_target_link')]
class TargetEntityLink extends FieldPluginBase {

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    $this->ensureMyTable();
  }

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values): array|string {
    $schema = $this->getEntity($values);
    if (!$schema instanceof AiJsonldSchemaInterface) {
      return '';
    }
    $target = $schema->getTarget();
    if (!$target) {
      return $this->t('Missing (@type @id)', [
        '@type' => $schema->getTargetEntityTypeId(),
        '@id' => $schema->getTargetId(),
      ]);
    }
    $url = $target->hasLinkTemplate('edit-form') ? $target->toUrl('edit-form') : $target->toUrl();
    return [
      '#type' => 'link',
      '#title' => $target->label(),
      '#url' => $url,
      '#cache' => ['tags' => $target->getCacheTags()],
    ];
  }

}
