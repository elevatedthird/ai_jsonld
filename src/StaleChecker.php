<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld;

use Drupal\ai_jsonld\Entity\AiJsonldSchemaInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Confirms staleness by re-rendering pages and comparing content hashes.
 *
 * Runs on cron. Never calls the AI provider.
 */
class StaleChecker {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected JsonLdGenerator $generator,
    protected Connection $database,
    protected ConfigFactoryInterface $configFactory,
    protected TimeInterface $time,
    protected LoggerInterface $logger,
  ) {}

  /**
   * Checks flagged rows, then sweeps the least recently checked.
   *
   * @return int
   *   Number of rows checked.
   */
  public function run(): int {
    $config = $this->configFactory->get('ai_jsonld.settings');
    $deadline = $this->time->getCurrentMicroTime() + (int) ($config->get('time_limit') ?? 60);
    $storage = $this->storage();
    $count = 0;

    $limit = (int) ($config->get('check_limit') ?? 50);
    if ($limit > 0) {
      $ids = $storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('needs_check', 1)
        ->sort('id')
        ->range(0, $limit)
        ->execute();
      $count += $this->checkMultiple($ids, $deadline);
    }

    $limit = (int) ($config->get('sweep_limit') ?? 20);
    if ($limit > 0 && $this->time->getCurrentMicroTime() < $deadline) {
      $ids = $storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('needs_check', 0)
        ->sort('checked')
        ->range(0, $limit)
        ->execute();
      $count += $this->checkMultiple($ids, $deadline);
    }

    return $count;
  }

  /**
   * Checks one row and records the result.
   *
   * @return bool
   *   TRUE when the row is stale.
   */
  public function check(AiJsonldSchemaInterface $schema): bool {
    $target = $schema->getTarget();
    if (!$target) {
      $schema->delete();
      return FALSE;
    }

    $baseline = $schema->getJsonLd() !== '' ? $schema->getContentHash() : $schema->getDraftHash();
    $stale = $schema->isStale();
    try {
      $template = $this->generator->loadTemplate($schema->getTemplateId());
      $hash = $this->generator->prepare($target, NULL, $template)->hash;
      $stale = $baseline !== '' && $hash !== $baseline;
    }
    catch (\Throwable $e) {
      $this->logger->error('Staleness check failed for @type @id: @error', [
        '@type' => $schema->getTargetEntityTypeId(),
        '@id' => $schema->getTargetId(),
        '@error' => $e->getMessage(),
      ]);
    }

    // A direct update avoids invalidating the row's cache tags on every check.
    $this->database->update('ai_jsonld_schema')
      ->fields([
        'stale' => (int) $stale,
        'needs_check' => 0,
        'checked' => $this->time->getRequestTime(),
      ])
      ->condition('id', $schema->id())
      ->execute();
    $this->storage()->resetCache([$schema->id()]);

    return $stale;
  }

  /**
   * Checks rows until the deadline.
   */
  protected function checkMultiple(array $ids, float $deadline): int {
    $count = 0;
    foreach ($ids as $id) {
      if ($this->time->getCurrentMicroTime() >= $deadline) {
        break;
      }
      $schema = $this->storage()->load($id);
      if ($schema instanceof AiJsonldSchemaInterface) {
        $this->check($schema);
        $count++;
      }
    }
    return $count;
  }

  /**
   * Returns the schema storage.
   */
  protected function storage(): AiJsonldSchemaStorage {
    return $this->entityTypeManager->getStorage('ai_jsonld_schema');
  }

}
