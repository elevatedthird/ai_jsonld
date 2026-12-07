<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld;

use Drupal\views\EntityViewsData;

/**
 * Views data for JSON-LD schema rows.
 */
class AiJsonldSchemaViewsData extends EntityViewsData {

  /**
   * {@inheritdoc}
   */
  public function getViewsData(): array {
    $data = parent::getViewsData();
    $data['ai_jsonld_schema']['target_link'] = [
      'title' => $this->t('Target'),
      'help' => $this->t('Link to the page the JSON-LD belongs to.'),
      'field' => ['id' => 'ai_jsonld_target_link'],
    ];
    $data['ai_jsonld_schema']['status_label'] = [
      'title' => $this->t('Status'),
      'help' => $this->t('Current, stale, draft pending or no schema.'),
      'field' => ['id' => 'ai_jsonld_status'],
    ];
    return $data;
  }

}
