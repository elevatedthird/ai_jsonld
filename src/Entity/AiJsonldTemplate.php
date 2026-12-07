<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld\Entity;

use Drupal\ai_jsonld\Form\AiJsonldTemplateForm;
use Drupal\ai_jsonld\AiJsonldTemplateListBuilder;
use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\Entity\EntityDeleteForm;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A JSON-LD skeleton the AI fills in.
 */
#[ConfigEntityType(
  id: 'ai_jsonld_template',
  label: new TranslatableMarkup('JSON-LD template'),
  label_collection: new TranslatableMarkup('JSON-LD templates'),
  label_singular: new TranslatableMarkup('JSON-LD template'),
  label_plural: new TranslatableMarkup('JSON-LD templates'),
  config_prefix: 'template',
  entity_keys: [
    'id' => 'id',
    'label' => 'label',
  ],
  handlers: [
    'list_builder' => AiJsonldTemplateListBuilder::class,
    'form' => [
      'add' => AiJsonldTemplateForm::class,
      'edit' => AiJsonldTemplateForm::class,
      'delete' => EntityDeleteForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
  ],
  links: [
    'collection' => '/admin/config/search/ai-jsonld/templates',
    'add-form' => '/admin/config/search/ai-jsonld/templates/add',
    'edit-form' => '/admin/config/search/ai-jsonld/templates/{ai_jsonld_template}',
    'delete-form' => '/admin/config/search/ai-jsonld/templates/{ai_jsonld_template}/delete',
  ],
  admin_permission: 'administer JSON-LD templates',
  config_export: [
    'id',
    'label',
    'description',
    'schema',
    'instructions',
    'bundles',
    'default_for',
  ],
)]
class AiJsonldTemplate extends ConfigEntityBase implements AiJsonldTemplateInterface {

  protected $id;

  protected $label;

  protected $description = '';

  protected $schema = '{}';

  protected $instructions = '';

  protected $bundles = [];

  protected $default_for = [];

  /**
   * Returns the "entity_type:bundle" key for an entity.
   */
  public static function bundleKey(EntityInterface $entity): string {
    return $entity->getEntityTypeId() . ':' . $entity->bundle();
  }

  /**
   * Loads the templates that apply to an entity, sorted by label.
   *
   * @return static[]
   *   Templates keyed by ID.
   */
  public static function loadApplicable(EntityInterface $entity): array {
    $templates = array_filter(static::loadMultiple(), fn(self $template) => $template->appliesTo($entity));
    uasort($templates, [static::class, 'sort']);
    return $templates;
  }

  /**
   * Loads the default template for an entity's bundle.
   */
  public static function loadDefault(EntityInterface $entity): ?static {
    $key = static::bundleKey($entity);
    foreach (static::loadApplicable($entity) as $template) {
      if (in_array($key, $template->getDefaultFor(), TRUE)) {
        return $template;
      }
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return (string) $this->description;
  }

  /**
   * {@inheritdoc}
   */
  public function getSchema(): string {
    return (string) $this->schema;
  }

  /**
   * {@inheritdoc}
   */
  public function getInstructions(): string {
    return (string) $this->instructions;
  }

  /**
   * {@inheritdoc}
   */
  public function getBundles(): array {
    return (array) $this->bundles;
  }

  /**
   * {@inheritdoc}
   */
  public function getDefaultFor(): array {
    return (array) $this->default_for;
  }

  /**
   * {@inheritdoc}
   */
  public function appliesTo(EntityInterface $entity): bool {
    return in_array(static::bundleKey($entity), $this->getBundles(), TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public function postSave(EntityStorageInterface $storage, $update = TRUE): void {
    parent::postSave($storage, $update);
    if ($update) {
      // Re-check pages built from this template; its hash is part of theirs.
      static::flagSchemas([$this->id()], FALSE);
    }
  }

  /**
   * {@inheritdoc}
   */
  public static function postDelete(EntityStorageInterface $storage, array $entities): void {
    parent::postDelete($storage, $entities);
    static::flagSchemas(array_keys($entities), TRUE);
  }

  /**
   * Flags schema rows that use templates for a staleness check.
   *
   * @param string[] $ids
   *   Template IDs.
   * @param bool $detach
   *   Whether to also clear the template from those rows.
   */
  protected static function flagSchemas(array $ids, bool $detach): void {
    $fields = ['needs_check' => 1];
    if ($detach) {
      $fields['template'] = '';
    }
    try {
      \Drupal::database()->update('ai_jsonld_schema')
        ->fields($fields)
        ->condition('template', $ids, 'IN')
        ->execute();
    }
    catch (\Exception) {
      // The schema table may not exist yet during install.
    }
  }

}
