<?php

namespace Drupal\ai_jsonld\Controller;

use Drupal\ai_jsonld\AiJsonldSchemaStorage;
use Drupal\ai_jsonld\JsonLdGenerator;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * AJAX endpoints for the edit form's JSON-LD panel.
 */
class GenerateJsonLdController extends ControllerBase {

  public function __construct(
    protected LoggerInterface $logger,
    protected JsonLdGenerator $generator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('logger.channel.ai_jsonld'),
      $container->get('ai_jsonld.generator'),
    );
  }

  /**
   * Generates a draft. Skips the AI call when content is unchanged.
   */
  public function generate(Request $request, EntityInterface $entity): JsonResponse {
    $entity = $this->contentEntity($entity);
    $langcode = $this->langcode($request, $entity);
    try {
      $template_id = $request->request->has('template') ? (string) $request->request->get('template') : NULL;
      [$schema, $generated] = $this->generator->generate($entity, $langcode, (bool) $request->request->get('force'), $template_id);
      return new JsonResponse([
        'generated' => $generated,
        'draft' => $schema->getDraft(),
        'status' => (string) $schema->getStatusLabel(),
        'message' => (string) ($generated
          ? $this->t('Draft generated. Review it, then approve to publish.')
          : $this->t('Content has not changed since the last generation.')),
      ]);
    }
    catch (\InvalidArgumentException $e) {
      return new JsonResponse(['message' => $e->getMessage()], 422);
    }
    catch (\Throwable $e) {
      $this->logger->error('JSON-LD generation failed for @type @id: @error', [
        '@type' => $entity->getEntityTypeId(),
        '@id' => $entity->id(),
        '@error' => $e->getMessage(),
      ]);
      return new JsonResponse(['message' => (string) $this->t('Generation failed. Check the logs for details.')], 500);
    }
  }

  /**
   * Publishes the submitted JSON-LD.
   */
  public function approve(Request $request, EntityInterface $entity): JsonResponse {
    $entity = $this->contentEntity($entity);
    $storage = $this->entityTypeManager()->getStorage('ai_jsonld_schema');
    assert($storage instanceof AiJsonldSchemaStorage);
    $schema = $storage->loadOrCreateForEntity($entity, $this->langcode($request, $entity));
    try {
      $this->generator->approve($schema, (string) $request->request->get('json'), $this->currentUser());
    }
    catch (\InvalidArgumentException $e) {
      return new JsonResponse(['message' => $e->getMessage()], 422);
    }
    return new JsonResponse([
      'approved' => $schema->getJsonLd(),
      'status' => (string) $schema->getStatusLabel(),
      'message' => (string) $this->t('JSON-LD approved and published.'),
    ]);
  }

  /**
   * Ensures the route entity is a content entity.
   */
  protected function contentEntity(EntityInterface $entity): ContentEntityInterface {
    if (!$entity instanceof ContentEntityInterface) {
      throw new NotFoundHttpException();
    }
    return $entity;
  }

  /**
   * Returns the requested langcode if the entity has that translation.
   */
  protected function langcode(Request $request, ContentEntityInterface $entity): string {
    $langcode = (string) $request->request->get('langcode', '');
    return $langcode !== '' && $entity->hasTranslation($langcode) ? $langcode : $entity->language()->getId();
  }

}
