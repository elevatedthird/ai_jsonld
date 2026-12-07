<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld\Form;

use Drupal\ai_jsonld\Entity\AiJsonldTemplate;
use Drupal\ai_jsonld\Entity\AiJsonldTemplateInterface;
use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

/**
 * Add and edit form for JSON-LD templates.
 */
class AiJsonldTemplateForm extends EntityForm {

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);
    $template = $this->entity;
    assert($template instanceof AiJsonldTemplateInterface);

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Label'),
      '#default_value' => $template->label(),
      '#required' => TRUE,
      '#maxlength' => 255,
    ];
    $form['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $template->id(),
      '#machine_name' => ['exists' => [AiJsonldTemplate::class, 'load']],
      '#disabled' => !$template->isNew(),
    ];
    $form['description'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Description'),
      '#default_value' => $template->getDescription(),
      '#rows' => 2,
    ];
    $form['schema'] = [
      '#type' => 'textarea',
      '#title' => $this->t('JSON-LD template'),
      '#default_value' => $template->getSchema(),
      '#required' => TRUE,
      '#rows' => 20,
      '#attributes' => ['class' => ['ai-jsonld-textarea']],
      '#description' => $this->t('<ul><li><code>""</code>: the AI fills it from the page.</li><li><code>"{{ hint }}"</code>: the AI fills it, using the hint.</li><li><code>"[node:title]"</code>: a token, replaced with the real value. The AI cannot change it.</li><li>Any other value is kept exactly as written.</li><li>An array with one object is the shape for each item.</li><li>Keys not in the template are removed from the output, and empty values are dropped.</li><li>Tokens that change on every save, such as <code>[node:changed]</code>, make the page stale after every save.</li></ul>'),
    ];
    if ($this->moduleHandler->moduleExists('token')) {
      $form['token_help'] = [
        '#theme' => 'token_tree_link',
        '#token_types' => $this->tokenTypes(),
      ];
    }
    $form['instructions'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Instructions'),
      '#description' => $this->t('Optional extra guidance for the AI, e.g. "Only list authors named in the byline."'),
      '#default_value' => $template->getInstructions(),
      '#rows' => 3,
    ];

    $options = $this->bundleOptions();
    if (!$options) {
      $form['no_bundles'] = [
        '#markup' => $this->t('No bundles are enabled. <a href=":url">Enable bundles in the settings</a> first.', [
          ':url' => Url::fromRoute('ai_jsonld.settings')->toString(),
        ]),
      ];
    }
    $form['bundles'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Applies to'),
      '#options' => $options,
      '#default_value' => $template->getBundles(),
      '#access' => (bool) $options,
    ];
    $form['default_for'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Default for'),
      '#description' => $this->t('Preselected for new schemas on these bundles. Each bundle can have one default.'),
      '#options' => $options,
      '#default_value' => $template->getDefaultFor(),
      '#access' => (bool) $options,
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    try {
      $schema = json_decode((string) $form_state->getValue('schema'), TRUE, 512, JSON_THROW_ON_ERROR);
    }
    catch (\JsonException $e) {
      $form_state->setErrorByName('schema', $this->t('The template is not valid JSON: @error', ['@error' => $e->getMessage()]));
      return;
    }
    if (!is_array($schema) || array_is_list($schema) || empty($schema['@type'])) {
      $form_state->setErrorByName('schema', $this->t('The template must be a JSON object with an @type.'));
    }

    $bundles = array_filter($form_state->getValue('bundles') ?? []);
    $defaults = array_filter($form_state->getValue('default_for') ?? []);
    if (array_diff($defaults, $bundles)) {
      $form_state->setErrorByName('default_for', $this->t('A template can only be the default for bundles it applies to.'));
    }
    foreach (AiJsonldTemplate::loadMultiple() as $other) {
      if ($other->id() === $this->entity->id()) {
        continue;
      }
      if ($clash = array_intersect($defaults, $other->getDefaultFor())) {
        $form_state->setErrorByName('default_for', $this->t('%template is already the default for @bundles.', [
          '%template' => $other->label(),
          '@bundles' => implode(', ', $clash),
        ]));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function copyFormValuesToEntity(EntityInterface $entity, array $form, FormStateInterface $form_state): void {
    parent::copyFormValuesToEntity($entity, $form, $form_state);
    $entity->set('bundles', array_values(array_filter($form_state->getValue('bundles') ?? [])));
    $entity->set('default_for', array_values(array_filter($form_state->getValue('default_for') ?? [])));
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    $result = parent::save($form, $form_state);
    $this->messenger()->addStatus($this->t('Saved the %label template.', ['%label' => $this->entity->label()]));
    $form_state->setRedirectUrl($this->entity->toUrl('collection'));
    return $result;
  }

  /**
   * Returns enabled bundles as "entity_type:bundle" => label.
   */
  protected function bundleOptions(): array {
    $enabled = $this->config('ai_jsonld.settings')->get('enabled_bundles') ?? [];
    $info = \Drupal::service('entity_type.bundle.info');
    $options = [];
    foreach ($enabled as $entity_type_id => $bundles) {
      if (!$this->entityTypeManager->hasDefinition($entity_type_id)) {
        continue;
      }
      $type_label = $this->entityTypeManager->getDefinition($entity_type_id)->getLabel();
      $bundle_info = $info->getBundleInfo($entity_type_id);
      foreach ($bundles as $bundle) {
        $options["$entity_type_id:$bundle"] = $type_label . ': ' . ($bundle_info[$bundle]['label'] ?? $bundle);
      }
    }
    return $options;
  }

  /**
   * Returns token types for the enabled entity types.
   */
  protected function tokenTypes(): array {
    $mapper = \Drupal::hasService('token.entity_mapper') ? \Drupal::service('token.entity_mapper') : NULL;
    $types = [];
    foreach (array_keys($this->config('ai_jsonld.settings')->get('enabled_bundles') ?? []) as $entity_type_id) {
      $types[] = $mapper ? $mapper->getTokenTypeForEntityType($entity_type_id, TRUE) : $entity_type_id;
    }
    return $types;
  }

}
