<?php

namespace Drupal\ai_jsonld\Plugin\Field\FieldFormatter;

use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Plugin implementation of the 'ai_jsonld_empty_formatter' formatter.
 */
#[FieldFormatter(
  id: 'ai_jsonld_empty_formatter',
  label: new TranslatableMarkup('Empty formatter'),
  field_types: [
    'ai_jsonld'
  ]
)]
class AiJsonldEmptyFormatter extends FormatterBase {

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode) {
    // Does not actually output anything.
    return [];
  }

}
