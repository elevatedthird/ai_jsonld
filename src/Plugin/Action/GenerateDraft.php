<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld\Plugin\Action;

use Drupal\ai_jsonld\Entity\AiJsonldSchemaInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Action\ActionBase;
use Drupal\Core\Action\Attribute\Action;
use Drupal\Core\Batch\BatchBuilder;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Generates JSON-LD drafts in a batch, one AI call per step.
 */
#[Action(
  id: 'ai_jsonld_generate_draft',
  label: new TranslatableMarkup('Generate JSON-LD draft'),
  type: 'ai_jsonld_schema',
)]
class GenerateDraft extends ActionBase {

  /**
   * {@inheritdoc}
   */
  public function executeMultiple(array $entities): void {
    $batch = (new BatchBuilder())
      ->setTitle(new TranslatableMarkup('Generating JSON-LD drafts'))
      ->setFinishCallback([static::class, 'batchFinished']);
    foreach ($entities as $entity) {
      $batch->addOperation([static::class, 'batchProcess'], [(int) $entity->id()]);
    }
    batch_set($batch->toArray());
  }

  /**
   * {@inheritdoc}
   */
  public function execute($entity = NULL): void {
    if ($entity) {
      $this->executeMultiple([$entity]);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function access($object, ?AccountInterface $account = NULL, $return_as_object = FALSE) {
    $result = AccessResult::allowedIfHasPermission($account ?? \Drupal::currentUser(), 'generate ai jsonld');
    return $return_as_object ? $result : $result->isAllowed();
  }

  /**
   * Batch operation: generates one draft.
   */
  public static function batchProcess(int $id, array &$context): void {
    $schema = \Drupal::entityTypeManager()->getStorage('ai_jsonld_schema')->load($id);
    $target = $schema instanceof AiJsonldSchemaInterface ? $schema->getTarget() : NULL;
    if (!$target) {
      $context['results']['failed'][] = $id;
      return;
    }
    try {
      [, $generated] = \Drupal::service('ai_jsonld.generator')->generate($target, $schema->language()->getId());
      $context['results'][$generated ? 'generated' : 'unchanged'][] = $id;
    }
    catch (\Throwable $e) {
      \Drupal::logger('ai_jsonld')->error('JSON-LD generation failed for schema @id: @error', ['@id' => $id, '@error' => $e->getMessage()]);
      $context['results']['failed'][] = $id;
    }
  }

  /**
   * Batch finished callback.
   */
  public static function batchFinished(bool $success, array $results, array $operations): void {
    $messenger = \Drupal::messenger();
    $messenger->addStatus(new TranslatableMarkup('Drafts generated: @generated. Unchanged, skipped: @unchanged.', [
      '@generated' => count($results['generated'] ?? []),
      '@unchanged' => count($results['unchanged'] ?? []),
    ]));
    if (!empty($results['failed'])) {
      $messenger->addError(new TranslatableMarkup('@count failed. Check the logs.', ['@count' => count($results['failed'])]));
    }
  }

}
