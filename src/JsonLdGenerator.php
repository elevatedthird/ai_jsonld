<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld;

use Drupal\ai\AiProviderPluginManager;
use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\ai_jsonld\Cache\TagFilter;
use Drupal\ai_jsonld\Entity\AiJsonldSchema;
use Drupal\ai_jsonld\Entity\AiJsonldSchemaInterface;
use Drupal\ai_jsonld\Entity\AiJsonldTemplate;
use Drupal\ai_jsonld\Entity\AiJsonldTemplateInterface;
use Drupal\ai_jsonld\Extractor\ContentExtractorInterface;
use Drupal\ai_jsonld\Render\EntityRendererInterface;
use Drupal\ai_jsonld\Template\TemplateProcessor;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Generates JSON-LD drafts and approves them.
 */
class JsonLdGenerator {

  public const SYSTEM_PROMPT = 'You are an AEO analyst focused on generating accurate JSON-LD data. You will be given a page URL and its rendered content. Only respond with the JSON-LD data without any additional text or explanations. Ensure the output is valid JSON-LD and adheres to schema.org standards. If you cannot generate valid JSON-LD, respond with an empty JSON object {}.';

  public const TEMPLATE_PROMPT = 'You are an AEO analyst filling in a JSON-LD template. Use only facts stated in the page content; never guess. Rules: keep every key and fixed value exactly as given. Values that are an empty string or wrapped in {{ }} are for you to fill; text inside {{ }} describes what belongs there. If the page does not state a fact, use an empty string. Do not add keys. An array with one example object means: return one object per matching item on the page. Respond only with the completed JSON, no explanations.';

  public function __construct(
    protected EntityRendererInterface $renderer,
    protected ContentExtractorInterface $extractor,
    protected AiProviderPluginManager $aiProviderManager,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected TagFilter $tagFilter,
    protected TimeInterface $time,
    protected CacheTagsInvalidatorInterface $cacheTagsInvalidator,
    protected TemplateProcessor $templateProcessor,
    protected RequestStack $requestStack,
  ) {}

  /**
   * Renders a page and computes its hash. Never calls the AI.
   *
   * The hash covers the content, plus the resolved template and instructions
   * when a template is used. It ignores the request host.
   */
  public function prepare(ContentEntityInterface $entity, ?string $langcode = NULL, ?AiJsonldTemplateInterface $template = NULL): PreparedPage {
    if ($langcode !== NULL && $entity->hasTranslation($langcode)) {
      $entity = $entity->getTranslation($langcode);
    }
    $rendered = $this->renderer->render($entity, 'full', $entity->language()->getId());
    $content = $this->extractor->extract($rendered);
    $resolved = $template ? $this->templateProcessor->resolve($template, $entity) : NULL;
    $input = $resolved === NULL ? $content : $content . "\n" . json_encode($resolved, JSON_UNESCAPED_SLASHES) . "\n" . $template->getInstructions();
    // Absolute URLs use the request host, which differs between the browser
    // and drush cron; strip it so the hash only changes when content does.
    if ($base = $this->requestStack->getCurrentRequest()?->getSchemeAndHttpHost()) {
      $input = str_replace($base, '', $input);
    }
    $hash = hash('sha256', $input);
    return new PreparedPage($rendered, $content, $template, $resolved, $hash);
  }

  /**
   * Generates a draft for one translation of an entity.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity.
   * @param string|null $langcode
   *   The translation. Defaults to the entity's language.
   * @param bool $force
   *   Call the AI even when nothing changed.
   * @param string|null $template_id
   *   NULL keeps the row's template (or the bundle default for a new row),
   *   '' uses no template, anything else is a template ID.
   *
   * @return array{0: \Drupal\ai_jsonld\Entity\AiJsonldSchemaInterface, 1: bool}
   *   The schema row and whether the AI was called.
   *
   * @throws \InvalidArgumentException
   *   When the template does not apply to the entity.
   */
  public function generate(ContentEntityInterface $entity, ?string $langcode = NULL, bool $force = FALSE, ?string $template_id = NULL): array {
    if ($langcode !== NULL && $entity->hasTranslation($langcode)) {
      $entity = $entity->getTranslation($langcode);
    }
    $schema = $this->storage()->loadOrCreateForEntity($entity, $entity->language()->getId());
    $template = $this->resolveTemplate($schema, $entity, $template_id);
    $page = $this->prepare($entity, NULL, $template);

    if (!$force && !$schema->isNew()) {
      $baseline = $schema->hasDraft() ? $schema->getDraftHash() : $schema->getContentHash();
      $has_value = $schema->hasDraft() || $schema->getJsonLd() !== '';
      if ($has_value && $baseline === $page->hash) {
        return [$schema, FALSE];
      }
    }

    [$json, $model, $input_tokens, $output_tokens] = $this->callAi($page);
    $schema->set('template', $template?->id() ?? '');
    $schema->setDraft(
      $json,
      $page->hash,
      $this->tagFilter->filter($page->rendered->cacheTags),
      $model,
      $input_tokens,
      $output_tokens,
      $this->time->getRequestTime(),
    );
    $schema->save();
    return [$schema, TRUE];
  }

  /**
   * Loads a template by ID, or NULL when empty or deleted.
   */
  public function loadTemplate(?string $id): ?AiJsonldTemplateInterface {
    return $id ? AiJsonldTemplate::load($id) : NULL;
  }

  /**
   * Publishes JSON-LD on the page. The only path that changes live output.
   *
   * @throws \InvalidArgumentException
   *   When the JSON is invalid.
   */
  public function approve(AiJsonldSchemaInterface $schema, string $json, AccountInterface $account): void {
    $json = static::normalizeJson($json);
    $tags = $schema->hasDraft() ? $schema->getDraftTags() : NULL;
    $schema->approve($json, (int) $account->id(), $this->time->getRequestTime());
    $schema->save();
    if ($tags !== NULL) {
      $this->storage()->setTags((int) $schema->id(), $tags);
    }
    $this->cacheTagsInvalidator->invalidateTags([
      AiJsonldSchema::outputCacheTag($schema->getTargetEntityTypeId(), $schema->getTargetId()),
    ]);
  }

  /**
   * Validates and pretty-prints JSON.
   *
   * @throws \InvalidArgumentException
   *   When the JSON is invalid.
   */
  public static function normalizeJson(string $json): string {
    try {
      $decoded = json_decode($json, FALSE, 512, JSON_THROW_ON_ERROR);
    }
    catch (\JsonException $e) {
      throw new \InvalidArgumentException('Invalid JSON: ' . $e->getMessage(), 0, $e);
    }
    return json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
  }

  /**
   * Picks the template for a generation.
   */
  protected function resolveTemplate(AiJsonldSchemaInterface $schema, ContentEntityInterface $entity, ?string $template_id): ?AiJsonldTemplateInterface {
    if ($template_id === NULL) {
      return $schema->isNew()
        ? AiJsonldTemplate::loadDefault($entity)
        : $this->loadTemplate($schema->getTemplateId());
    }
    if ($template_id === '') {
      return NULL;
    }
    $template = $this->loadTemplate($template_id);
    if (!$template || !$template->appliesTo($entity)) {
      throw new \InvalidArgumentException(sprintf('Template "%s" does not apply to this content.', $template_id));
    }
    return $template;
  }

  /**
   * Sends the page to the configured chat provider.
   *
   * @return array{0: string, 1: string, 2: int|null, 3: int|null}
   *   JSON-LD, model, input tokens, output tokens.
   */
  protected function callAi(PreparedPage $page): array {
    $prompt = "URL: {$page->rendered->url}\nLanguage: {$page->rendered->langcode}\n\n";
    if ($page->resolvedTemplate !== NULL) {
      $prompt .= "Template:\n" . json_encode($page->resolvedTemplate, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n\n";
      if ($instructions = trim($page->template->getInstructions())) {
        $prompt .= "Additional instructions:\n$instructions\n\n";
      }
    }
    $prompt .= "Page content (HTML):\n{$page->content}";

    $input = new ChatInput([new ChatMessage('user', $prompt)]);
    $input->setSystemPrompt($page->resolvedTemplate !== NULL ? static::TEMPLATE_PROMPT : static::SYSTEM_PROMPT);

    $chat_provider = $this->aiProviderManager->getSetProvider('chat');
    $provider_id = $chat_provider['provider_id']->getPluginDefinition()['id'];
    $model_id = $chat_provider['model_id'];
    $output = $this->aiProviderManager->createInstance($provider_id)->chat($input, $model_id);

    $text = (string) $output->getNormalized()?->getText();
    if ($text === '') {
      throw new \RuntimeException('Empty response from AI provider.');
    }
    // Use the text inside a ```json fence when present.
    $json = preg_match('/```(?:json)?\s*(.*?)\s*```/s', $text, $matches) ? $matches[1] : $text;

    if ($page->resolvedTemplate !== NULL) {
      $decoded = json_decode($json, TRUE);
      if (!is_array($decoded)) {
        throw new \RuntimeException('The AI response was not valid JSON.');
      }
      $json = $this->templateProcessor->encode($this->templateProcessor->merge($page->resolvedTemplate, $decoded));
    }
    else {
      try {
        $json = static::normalizeJson($json);
      }
      catch (\InvalidArgumentException) {
        // Keep the raw text so the reviewer can fix it.
      }
    }

    return [$json, "$provider_id:$model_id", $output->getInputTokenUsage(), $output->getOutputTokenUsage()];
  }

  /**
   * Returns the schema storage.
   */
  protected function storage(): AiJsonldSchemaStorage {
    return $this->entityTypeManager->getStorage('ai_jsonld_schema');
  }

}
