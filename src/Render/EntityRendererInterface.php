<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld\Render;

use Drupal\Core\Entity\ContentEntityInterface;

/**
 * Renders an entity as it appears on the live site.
 */
interface EntityRendererInterface {

  /**
   * Renders an entity with the default front-end theme as anonymous.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity to render.
   * @param string $view_mode
   *   The view mode. Keep 'full' to preserve Layout Builder overrides.
   * @param string|null $langcode
   *   The translation to render. Defaults to the entity's current language.
   *
   * @return \Drupal\ai_jsonld\Render\RenderedContent
   *   The rendered content.
   */
  public function render(ContentEntityInterface $entity, string $view_mode = 'full', ?string $langcode = NULL): RenderedContent;

}
