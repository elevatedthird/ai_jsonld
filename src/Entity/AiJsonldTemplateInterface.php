<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld\Entity;

use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Entity\EntityInterface;

/**
 * A JSON-LD skeleton the AI fills in.
 */
interface AiJsonldTemplateInterface extends ConfigEntityInterface {

  /**
   * Returns the description.
   */
  public function getDescription(): string;

  /**
   * Returns the JSON-LD skeleton.
   */
  public function getSchema(): string;

  /**
   * Returns extra instructions for the AI.
   */
  public function getInstructions(): string;

  /**
   * Returns the bundles this template applies to, as "entity_type:bundle".
   *
   * @return string[]
   *   Bundle keys.
   */
  public function getBundles(): array;

  /**
   * Returns the bundles this template is the default for.
   *
   * @return string[]
   *   Bundle keys.
   */
  public function getDefaultFor(): array;

  /**
   * Whether the template can be used for an entity.
   */
  public function appliesTo(EntityInterface $entity): bool;

}
