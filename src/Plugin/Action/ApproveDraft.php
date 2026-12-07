<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld\Plugin\Action;

use Drupal\ai_jsonld\Entity\AiJsonldSchemaInterface;
use Drupal\ai_jsonld\JsonLdGenerator;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Action\ActionBase;
use Drupal\Core\Action\Attribute\Action;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Approves pending JSON-LD drafts as they are.
 */
#[Action(
  id: 'ai_jsonld_approve_draft',
  label: new TranslatableMarkup('Approve JSON-LD draft'),
  type: 'ai_jsonld_schema',
)]
class ApproveDraft extends ActionBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected JsonLdGenerator $generator,
    protected AccountInterface $currentUser,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('ai_jsonld.generator'),
      $container->get('current_user'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function execute($entity = NULL): void {
    if (!$entity instanceof AiJsonldSchemaInterface || !$entity->hasDraft()) {
      return;
    }
    try {
      $this->generator->approve($entity, $entity->getDraft(), $this->currentUser);
    }
    catch (\InvalidArgumentException $e) {
      $this->messenger()->addError(new TranslatableMarkup('@label: @error', ['@label' => $entity->label(), '@error' => $e->getMessage()]));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function access($object, ?AccountInterface $account = NULL, $return_as_object = FALSE) {
    $result = AccessResult::allowedIfHasPermission($account ?? $this->currentUser, 'approve ai jsonld');
    return $return_as_object ? $result : $result->isAllowed();
  }

}
