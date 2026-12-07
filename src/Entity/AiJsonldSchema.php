<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld\Entity;

use Drupal\ai_jsonld\AiJsonldSchemaStorage;
use Drupal\ai_jsonld\AiJsonldSchemaStorageSchema;
use Drupal\ai_jsonld\AiJsonldSchemaViewsData;
use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Stores AI-generated JSON-LD for one translation of one entity.
 */
#[ContentEntityType(
  id: 'ai_jsonld_schema',
  label: new TranslatableMarkup('JSON-LD schema'),
  label_collection: new TranslatableMarkup('JSON-LD schemas'),
  label_singular: new TranslatableMarkup('JSON-LD schema'),
  label_plural: new TranslatableMarkup('JSON-LD schemas'),
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'langcode' => 'langcode',
  ],
  handlers: [
    'storage' => AiJsonldSchemaStorage::class,
    'storage_schema' => AiJsonldSchemaStorageSchema::class,
    'views_data' => AiJsonldSchemaViewsData::class,
  ],
  base_table: 'ai_jsonld_schema',
  // Rows are updated with direct queries by the stale checker.
  persistent_cache: FALSE,
  admin_permission: 'administer JSON-LD configuration',
)]
class AiJsonldSchema extends ContentEntityBase implements AiJsonldSchemaInterface {

  /**
   * {@inheritdoc}
   */
  public static function outputCacheTag(string $entity_type_id, int|string $entity_id): string {
    return "ai_jsonld:$entity_type_id:$entity_id";
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['target_entity_type'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Target entity type'))
      ->setRequired(TRUE)
      ->setSetting('max_length', EntityTypeInterface::ID_MAX_LENGTH);

    $fields['target_id'] = BaseFieldDefinition::create('integer')
      ->setLabel(new TranslatableMarkup('Target entity ID'))
      ->setRequired(TRUE)
      ->setSetting('unsigned', TRUE);

    $fields['json_ld'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Approved JSON-LD'));

    $fields['content_hash'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Approved content hash'))
      ->setSetting('max_length', 64)
      ->setSetting('is_ascii', TRUE);

    $fields['draft'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Draft JSON-LD'));

    $fields['draft_hash'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Draft content hash'))
      ->setSetting('max_length', 64)
      ->setSetting('is_ascii', TRUE);

    $fields['draft_tags'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Draft cache tags'))
      ->setDescription(new TranslatableMarkup('JSON list of cache tags captured with the draft.'));

    $fields['has_draft'] = BaseFieldDefinition::create('boolean')
      ->setLabel(new TranslatableMarkup('Draft pending'))
      ->setDefaultValue(FALSE)
      ->setSetting('on_label', new TranslatableMarkup('Yes'))
      ->setSetting('off_label', new TranslatableMarkup('No'));

    $fields['stale'] = BaseFieldDefinition::create('boolean')
      ->setLabel(new TranslatableMarkup('Stale'))
      ->setDefaultValue(FALSE)
      ->setSetting('on_label', new TranslatableMarkup('Yes'))
      ->setSetting('off_label', new TranslatableMarkup('No'));

    $fields['needs_check'] = BaseFieldDefinition::create('boolean')
      ->setLabel(new TranslatableMarkup('Needs check'))
      ->setDefaultValue(FALSE);

    $fields['checked'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(new TranslatableMarkup('Last checked'));

    $fields['generated'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(new TranslatableMarkup('Draft generated'));

    $fields['approved'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(new TranslatableMarkup('Approved'));

    $fields['approved_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Approved by'))
      ->setSetting('target_type', 'user');

    $fields['template'] = static::templateFieldDefinition();

    $fields['model'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Model'))
      ->setSetting('max_length', 255);

    $fields['input_tokens'] = BaseFieldDefinition::create('integer')
      ->setLabel(new TranslatableMarkup('Input tokens'))
      ->setSetting('unsigned', TRUE);

    $fields['output_tokens'] = BaseFieldDefinition::create('integer')
      ->setLabel(new TranslatableMarkup('Output tokens'))
      ->setSetting('unsigned', TRUE);

    return $fields;
  }

  /**
   * Defines the template field. Shared with the update hook that adds it.
   */
  public static function templateFieldDefinition(): BaseFieldDefinition {
    return BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Template'))
      ->setDescription(new TranslatableMarkup('The JSON-LD template ID, or empty for none.'))
      ->setSetting('max_length', 255)
      ->setSetting('is_ascii', TRUE)
      ->setDefaultValue('');
  }

  /**
   * {@inheritdoc}
   */
  public function getTemplateId(): string {
    return (string) $this->get('template')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    $target = $this->getTarget();
    return $target ? (string) $target->label() : $this->getTargetEntityTypeId() . ':' . $this->getTargetId();
  }

  /**
   * {@inheritdoc}
   */
  public function preSave(EntityStorageInterface $storage): void {
    parent::preSave($storage);
    $this->set('has_draft', $this->getDraft() !== '');
  }

  /**
   * {@inheritdoc}
   */
  public static function postDelete(EntityStorageInterface $storage, array $entities): void {
    parent::postDelete($storage, $entities);
    if ($storage instanceof AiJsonldSchemaStorage) {
      $storage->deleteTags(array_keys($entities));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getTargetEntityTypeId(): string {
    return (string) $this->get('target_entity_type')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function getTargetId(): int {
    return (int) $this->get('target_id')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function getTarget(): ?ContentEntityInterface {
    $type = $this->getTargetEntityTypeId();
    if (!$this->entityTypeManager()->hasDefinition($type)) {
      return NULL;
    }
    $target = $this->entityTypeManager()->getStorage($type)->load($this->getTargetId());
    if (!$target instanceof ContentEntityInterface) {
      return NULL;
    }
    $langcode = $this->language()->getId();
    if ($target->language()->getId() !== $langcode) {
      if (!$target->hasTranslation($langcode)) {
        return NULL;
      }
      $target = $target->getTranslation($langcode);
    }
    return $target;
  }

  /**
   * {@inheritdoc}
   */
  public function getJsonLd(): string {
    return (string) $this->get('json_ld')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function getContentHash(): string {
    return (string) $this->get('content_hash')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function getDraft(): string {
    return (string) $this->get('draft')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function getDraftHash(): string {
    return (string) $this->get('draft_hash')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function getDraftTags(): array {
    $tags = json_decode((string) $this->get('draft_tags')->value, TRUE);
    return is_array($tags) ? $tags : [];
  }

  /**
   * {@inheritdoc}
   */
  public function hasDraft(): bool {
    return $this->getDraft() !== '';
  }

  /**
   * {@inheritdoc}
   */
  public function isStale(): bool {
    return (bool) $this->get('stale')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function setDraft(string $json, string $hash, array $tags, string $model, ?int $input_tokens, ?int $output_tokens, int $timestamp): static {
    $this->set('draft', $json);
    $this->set('draft_hash', $hash);
    $this->set('draft_tags', json_encode(array_values($tags)));
    $this->set('model', $model);
    $this->set('input_tokens', $input_tokens);
    $this->set('output_tokens', $output_tokens);
    $this->set('generated', $timestamp);
    // With nothing approved yet, staleness is measured against the draft.
    if ($this->getJsonLd() === '') {
      $this->set('stale', FALSE);
    }
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function approve(string $json, int $uid, int $timestamp): static {
    $this->set('json_ld', $json);
    if ($this->hasDraft()) {
      $this->set('content_hash', $this->getDraftHash());
    }
    $this->set('draft', '');
    $this->set('draft_hash', '');
    $this->set('draft_tags', '');
    $this->set('stale', FALSE);
    // Let cron confirm the approved draft still matches the page.
    $this->set('needs_check', TRUE);
    $this->set('approved', $timestamp);
    $this->set('approved_by', $uid);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getStatus(): string {
    $stale = $this->isStale();
    if ($this->hasDraft()) {
      return $stale ? self::STATUS_STALE_DRAFT : self::STATUS_DRAFT;
    }
    if ($this->getJsonLd() === '') {
      return self::STATUS_NONE;
    }
    return $stale ? self::STATUS_STALE : self::STATUS_CURRENT;
  }

  /**
   * {@inheritdoc}
   */
  public function getStatusLabel(): TranslatableMarkup {
    return match ($this->getStatus()) {
      self::STATUS_CURRENT => new TranslatableMarkup('Current'),
      self::STATUS_STALE => new TranslatableMarkup('Stale'),
      self::STATUS_DRAFT => new TranslatableMarkup('Draft pending'),
      self::STATUS_STALE_DRAFT => new TranslatableMarkup('Stale + draft pending'),
      default => new TranslatableMarkup('No schema'),
    };
  }

}
