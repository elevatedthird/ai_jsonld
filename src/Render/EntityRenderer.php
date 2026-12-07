<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld\Render;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Session\AccountSwitcherInterface;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\Core\Theme\ThemeInitializationInterface;
use Drupal\Core\Theme\ThemeManagerInterface;

/**
 * Renders an entity the way core Search's node indexer does.
 *
 * @see \Drupal\search_node\Plugin\Search\SearchNode::indexNode()
 */
class EntityRenderer implements EntityRendererInterface {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected RendererInterface $renderer,
    protected ThemeManagerInterface $themeManager,
    protected ThemeInitializationInterface $themeInitialization,
    protected ConfigFactoryInterface $configFactory,
    protected AccountSwitcherInterface $accountSwitcher,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function render(ContentEntityInterface $entity, string $view_mode = 'full', ?string $langcode = NULL): RenderedContent {
    if ($langcode !== NULL && $entity->hasTranslation($langcode)) {
      $entity = $entity->getTranslation($langcode);
    }
    $langcode = $entity->language()->getId();

    // Admin routes (e.g. the edit form) negotiate the admin theme; render with
    // the front-end theme so the markup matches the live site.
    $original_theme = $this->themeManager->getActiveTheme();
    $default_theme = (string) $this->configFactory->get('system.theme')->get('default');
    $switch_theme = $default_theme !== '' && $original_theme->getName() !== $default_theme;

    $build = [];
    if ($switch_theme) {
      $this->themeManager->setActiveTheme($this->themeInitialization->getActiveThemeByName($default_theme));
    }
    $this->accountSwitcher->switchTo(new AnonymousUserSession());
    try {
      $build = $this->entityTypeManager
        ->getViewBuilder($entity->getEntityTypeId())
        ->view($entity, $view_mode, $langcode);
      $html = (string) $this->renderer->renderInIsolation($build);
    }
    finally {
      $this->accountSwitcher->switchBack();
      if ($switch_theme) {
        $this->themeManager->setActiveTheme($original_theme);
      }
    }

    $label = (string) $entity->label();
    $url = '';
    if ($entity->hasLinkTemplate('canonical')) {
      $url = $entity->toUrl('canonical', ['absolute' => TRUE, 'language' => $entity->language()])
        ->toString(TRUE)
        ->getGeneratedUrl();
    }

    return new RenderedContent(
      $html,
      CacheableMetadata::createFromRenderArray($build)->getCacheTags(),
      $langcode,
      $label,
      $url,
    );
  }

}
