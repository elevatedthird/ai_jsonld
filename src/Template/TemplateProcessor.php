<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld\Template;

use Drupal\ai_jsonld\Entity\AiJsonldTemplateInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Utility\Token;
use Drupal\token\TokenEntityMapperInterface;

/**
 * Resolves template tokens and strictly merges AI output into templates.
 *
 * Template values:
 * - "" or "{{ hint }}": filled by the AI.
 * - A string with tokens: replaced before the prompt; fixed.
 * - Anything else: fixed.
 * - A token that resolves to nothing becomes NULL and is dropped.
 */
class TemplateProcessor {

  public function __construct(
    protected Token $token,
    protected ?TokenEntityMapperInterface $tokenEntityMapper = NULL,
  ) {}

  /**
   * Decodes a template and replaces its tokens for an entity.
   *
   * @return array
   *   The resolved template.
   */
  public function resolve(AiJsonldTemplateInterface $template, ContentEntityInterface $entity): array {
    $schema = json_decode($template->getSchema(), TRUE);
    if (!is_array($schema)) {
      throw new \InvalidArgumentException(sprintf('Template %s is not valid JSON.', $template->id()));
    }
    $type = $this->tokenEntityMapper?->getTokenTypeForEntityType($entity->getEntityTypeId(), TRUE) ?? $entity->getEntityTypeId();
    $data = [$type => $entity];
    $options = ['langcode' => $entity->language()->getId(), 'clear' => TRUE];

    array_walk_recursive($schema, function (&$value) use ($data, $options) {
      if (is_string($value) && !$this->isFill($value) && $this->token->scan($value)) {
        $value = trim($this->token->replacePlain($value, $data, $options));
        if ($value === '') {
          $value = NULL;
        }
      }
    });
    return $schema;
  }

  /**
   * Keeps only the template's structure, forcing its fixed values.
   *
   * @param mixed $template
   *   A resolved template, or part of one.
   * @param mixed $output
   *   The AI output at the same position.
   *
   * @return mixed
   *   The merged value, or NULL when empty.
   */
  public function merge(mixed $template, mixed $output): mixed {
    if (is_array($template) && array_is_list($template)) {
      return $this->mergeList($template, $output);
    }
    if (is_array($template)) {
      return $this->mergeObject($template, $output);
    }
    if (is_string($template) && $this->isFill($template)) {
      return is_scalar($output) && $output !== '' ? $output : NULL;
    }
    return $template;
  }

  /**
   * Encodes a merged result as pretty JSON.
   */
  public function encode(mixed $merged): string {
    if ($merged === NULL || $merged === []) {
      return '{}';
    }
    return json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
  }

  /**
   * Whether a template value is for the AI to fill.
   */
  public function isFill(string $value): bool {
    $value = trim($value);
    return $value === '' || (str_starts_with($value, '{{') && str_ends_with($value, '}}'));
  }

  /**
   * Merges an object.
   */
  protected function mergeObject(array $template, mixed $output): ?array {
    $output = is_array($output) && !array_is_list($output) ? $output : [];
    $result = [];
    foreach ($template as $key => $value) {
      $merged = $this->merge($value, $output[$key] ?? NULL);
      if ($merged !== NULL && $merged !== '' && $merged !== []) {
        $result[$key] = $merged;
      }
    }
    // An object left with only its type has no facts in it.
    $meaningful = array_diff(array_keys($result), ['@context', '@type', '@id']);
    $had_fields = array_diff(array_keys($template), ['@context', '@type', '@id']);
    if (!$meaningful && $had_fields) {
      return NULL;
    }
    return $result ?: NULL;
  }

  /**
   * Merges a list.
   */
  protected function mergeList(array $template, mixed $output): ?array {
    if (!$template) {
      return NULL;
    }
    if (is_array($output) && !array_is_list($output)) {
      $output = [$output];
    }
    elseif (!is_array($output)) {
      $output = $output === NULL || $output === '' ? [] : [$output];
    }

    // One object: the shape for every item the AI returns.
    if (count($template) === 1 && is_array($template[0])) {
      $items = array_map(fn($item) => $this->merge($template[0], $item), $output);
      $items = array_values(array_filter($items, fn($item) => $item !== NULL && $item !== []));
      return $items ?: NULL;
    }

    // Scalars: fixed values stay, fill slots take the AI's scalars.
    $is_fill = fn($value) => is_string($value) && $this->isFill($value);
    $fixed = array_values(array_filter($template, fn($value) => $value !== NULL && !$is_fill($value)));
    if (!array_filter($template, $is_fill)) {
      return $fixed ?: NULL;
    }
    $filled = array_values(array_filter($output, fn($value) => is_scalar($value) && $value !== ''));
    $items = array_values(array_unique(array_merge($fixed, $filled), SORT_REGULAR));
    return $items ?: NULL;
  }

}
