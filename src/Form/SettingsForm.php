<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld\Form;

use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Settings for AI JSON-LD.
 */
class SettingsForm extends ConfigFormBase {

  protected EntityTypeManagerInterface $entityTypeManager;

  protected EntityTypeBundleInfoInterface $bundleInfo;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    $instance = parent::create($container);
    $instance->entityTypeManager = $container->get('entity_type.manager');
    $instance->bundleInfo = $container->get('entity_type.bundle.info');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ai_jsonld_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['ai_jsonld.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('ai_jsonld.settings');
    $enabled = $config->get('enabled_bundles') ?? [];

    $form['enabled_bundles'] = [
      '#type' => 'details',
      '#title' => $this->t('Enabled bundles'),
      '#description' => $this->t('Content that gets the JSON-LD panel on its edit form and JSON-LD output on its full page.'),
      '#open' => TRUE,
      '#tree' => TRUE,
    ];
    foreach ($this->entityTypeManager->getDefinitions() as $entity_type_id => $definition) {
      if (!$definition instanceof ContentEntityTypeInterface || !$definition->hasLinkTemplate('canonical') || $entity_type_id === 'ai_jsonld_schema') {
        continue;
      }
      $options = array_map(fn(array $info) => $info['label'], $this->bundleInfo->getBundleInfo($entity_type_id));
      if (!$options) {
        continue;
      }
      $form['enabled_bundles'][$entity_type_id] = [
        '#type' => 'checkboxes',
        '#title' => $definition->getLabel(),
        '#options' => $options,
        '#default_value' => $enabled[$entity_type_id] ?? [],
      ];
    }

    $form['staleness'] = [
      '#type' => 'details',
      '#title' => $this->t('Staleness checks'),
      '#description' => $this->t('Cron re-renders pages and compares a content hash. No AI tokens are used.'),
      '#open' => TRUE,
    ];
    $form['staleness']['check_limit'] = [
      '#type' => 'number',
      '#title' => $this->t('Flagged pages checked per cron run'),
      '#description' => $this->t('Pages flagged because something they display changed.'),
      '#min' => 0,
      '#default_value' => $config->get('check_limit'),
    ];
    $form['staleness']['sweep_limit'] = [
      '#type' => 'number',
      '#title' => $this->t('Pages swept per cron run'),
      '#description' => $this->t('The least recently checked pages, to catch changes cache tags miss.'),
      '#min' => 0,
      '#default_value' => $config->get('sweep_limit'),
    ];
    $form['staleness']['time_limit'] = [
      '#type' => 'number',
      '#title' => $this->t('Time budget per cron run (seconds)'),
      '#min' => 1,
      '#default_value' => $config->get('time_limit'),
    ];
    $form['staleness']['ignored_tags'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Ignored cache tags'),
      '#description' => $this->t('One pattern per line; * is a wildcard. Invalidating these never flags a page, because they change too often to mean one page changed.'),
      '#default_value' => implode("\n", $config->get('ignored_tags') ?? []),
      '#rows' => 8,
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $enabled = [];
    foreach ($form_state->getValue('enabled_bundles') ?? [] as $entity_type_id => $bundles) {
      $bundles = array_values(array_filter($bundles));
      if ($bundles) {
        $enabled[$entity_type_id] = $bundles;
      }
    }
    $ignored = array_values(array_filter(array_map('trim', explode("\n", (string) $form_state->getValue('ignored_tags')))));

    $this->config('ai_jsonld.settings')
      ->set('enabled_bundles', $enabled)
      ->set('check_limit', (int) $form_state->getValue('check_limit'))
      ->set('sweep_limit', (int) $form_state->getValue('sweep_limit'))
      ->set('time_limit', (int) $form_state->getValue('time_limit'))
      ->set('ignored_tags', $ignored)
      ->save();

    parent::submitForm($form, $form_state);
  }

}
