<?php

namespace Drupal\ai_jsonld\Plugin\Field\FieldWidget;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\WidgetBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Advanced widget for AI JSON-LD field.
 */
#[FieldWidget(
  id: 'ai_jsonld_widget',
  label: new TranslatableMarkup('AI JSON-LD form'),
  field_types: [
    'ai_jsonld'
  ]
)]
class AiJsonldFieldWidget extends WidgetBase {

  use StringTranslationTrait;

  /**
   * {@inheritdoc}
   */
  public static function defaultSettings() {
    return parent::defaultSettings();
  }

  /**
   * {@inheritdoc}
   */
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state): array {
    $items = $items->getValue();
    // Add this to the sidebar.
    $element += [
      '#type' => 'details',
      '#group' => 'advanced',
    ];
    // Overwrite the field description with our custom description.
    $element['#description'] = $this->t('Generate JSON-LD for this content using AI. Click the button below to generate JSON-LD based on the content of this entity. The generated JSON-LD will be displayed in the textarea below, where you can review and edit it before saving.');
    $element['#attached']['library'][] = 'ai_jsonld/ai_jsonld_admin';
    // Do not overwrite the name of the field, as it is needed for the submit handler to identify which field to update.
    $element['generate_jsonld'] = [
      '#value' => $this->t('Generate JSON-LD'),
      '#attributes' => [
        'class' => ['ai-generate-jsonld-button'],
      ],
      '#type' => 'submit',
    ];

    $element['json_ld'] = [
      '#title' => $this->t('JSON-LD'),
      '#type' => 'textarea',
      '#required' => TRUE,
      '#placeholder' => '{}',
      '#attributes' => [
        'class' => ['ai-jsonld-textarea'],
        'rows' => 10,
      ],
      '#default_value' => !empty($items[0]['json_ld']) ? $items[0]['json_ld'] : '',
      '#description' => 'json ld output.',
    ];

    // dump($element); die;
    return $element;
  }


}
