<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld;

use Drupal\ai_jsonld\Entity\AiJsonldTemplateInterface;
use Drupal\Core\Config\Entity\ConfigEntityListBuilder;
use Drupal\Core\Entity\EntityInterface;

/**
 * Lists JSON-LD templates.
 */
class AiJsonldTemplateListBuilder extends ConfigEntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'label' => $this->t('Template'),
      'bundles' => $this->t('Applies to'),
      'default_for' => $this->t('Default for'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    assert($entity instanceof AiJsonldTemplateInterface);
    return [
      'label' => $entity->label(),
      'bundles' => implode(', ', $entity->getBundles()),
      'default_for' => implode(', ', $entity->getDefaultFor()),
    ] + parent::buildRow($entity);
  }

  /**
   * {@inheritdoc}
   */
  public function render(): array {
    $build = parent::render();
    $build['table']['#empty'] = $this->t('No templates yet. Without one, the AI decides the schema structure.');
    return $build;
  }

}
