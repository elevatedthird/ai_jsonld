<?php

namespace Drupal\ai_jsonld\Plugin\Field\FieldType;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Field\Attribute\FieldType;
use Drupal\Core\Field\FieldItemBase;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinition;

/**
 * Plugin implementation of the 'ai_jsonld' field type.
 */
#[FieldType(
 id: "ai_jsonld",
 label: new TranslatableMarkup("AI JSON-LD"),
 description: new TranslatableMarkup("This field stores AI JSON-LD data."),
 default_widget: "ai_jsonld_widget",
 default_formatter: "ai_jsonld_empty_formatter"
)]
class AiJsonldFieldItem extends FieldItemBase {

  /**
   * {@inheritdoc}
   */
  public static function schema(FieldStorageDefinitionInterface $field_definition) {
    return [
      'columns' => [
        'json_ld' => [
          'type' => 'text',
          'size' => 'big',
        ],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function isEmpty() {
    $value = $this->get('json_ld')->getValue();
    return $value === NULL || $value === '' || $value === Json::encode([]);
  }

  /**
   * {@inheritdoc}
   */
  public static function propertyDefinitions(FieldStorageDefinitionInterface $field_definition) {
    $properties['json_ld'] = DataDefinition::create('string')
      ->setLabel(t('JSON-LD'))
      ->setRequired(TRUE);

    return $properties;
  }

}
