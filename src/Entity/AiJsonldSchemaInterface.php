<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * JSON-LD for one translation of one target entity.
 */
interface AiJsonldSchemaInterface extends ContentEntityInterface {

  public const STATUS_CURRENT = 'current';
  public const STATUS_STALE = 'stale';
  public const STATUS_DRAFT = 'draft';
  public const STATUS_STALE_DRAFT = 'stale_draft';
  public const STATUS_NONE = 'none';

  /**
   * Returns the cache tag attached wherever the approved JSON-LD is output.
   */
  public static function outputCacheTag(string $entity_type_id, int|string $entity_id): string;

  /**
   * Returns the target entity type ID.
   */
  public function getTargetEntityTypeId(): string;

  /**
   * Returns the target entity ID.
   */
  public function getTargetId(): int;

  /**
   * Loads the target entity in this schema's language, if it still exists.
   */
  public function getTarget(): ?ContentEntityInterface;

  /**
   * Returns the template ID used for generation, or '' for none.
   */
  public function getTemplateId(): string;

  /**
   * Returns the approved JSON-LD, the only value output on the page.
   */
  public function getJsonLd(): string;

  /**
   * Returns the content hash the approved JSON-LD was generated from.
   */
  public function getContentHash(): string;

  /**
   * Returns the pending draft.
   */
  public function getDraft(): string;

  /**
   * Returns the content hash the draft was generated from.
   */
  public function getDraftHash(): string;

  /**
   * Returns the cache tags captured when the draft was generated.
   *
   * @return string[]
   *   Cache tags.
   */
  public function getDraftTags(): array;

  /**
   * Whether a draft is waiting for review.
   */
  public function hasDraft(): bool;

  /**
   * Whether the page content changed since generation.
   */
  public function isStale(): bool;

  /**
   * Stores a generated draft. Never changes the approved value.
   *
   * @param string $json
   *   The draft JSON-LD.
   * @param string $hash
   *   Hash of the content it was generated from.
   * @param string[] $tags
   *   Cache tags of that render.
   * @param string $model
   *   Provider and model used.
   * @param int|null $input_tokens
   *   Input tokens used.
   * @param int|null $output_tokens
   *   Output tokens used.
   * @param int $timestamp
   *   Generation time.
   */
  public function setDraft(string $json, string $hash, array $tags, string $model, ?int $input_tokens, ?int $output_tokens, int $timestamp): static;

  /**
   * Publishes JSON-LD as the approved value and clears the draft.
   */
  public function approve(string $json, int $uid, int $timestamp): static;

  /**
   * Returns one of the STATUS_* constants.
   */
  public function getStatus(): string;

  /**
   * Returns a human-readable status.
   */
  public function getStatusLabel(): TranslatableMarkup;

}
