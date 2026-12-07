<?php

declare(strict_types=1);

namespace Drupal\ai_jsonld;

use Drupal\ai_jsonld\Entity\AiJsonldTemplateInterface;
use Drupal\ai_jsonld\Render\RenderedContent;

/**
 * Everything needed to generate or check JSON-LD for one page.
 */
final class PreparedPage {

  /**
   * Constructs a PreparedPage.
   *
   * @param \Drupal\ai_jsonld\Render\RenderedContent $rendered
   *   The rendered page.
   * @param string $content
   *   Extracted content sent to the AI.
   * @param \Drupal\ai_jsonld\Entity\AiJsonldTemplateInterface|null $template
   *   The template, if any.
   * @param array|null $resolvedTemplate
   *   The template with tokens replaced.
   * @param string $hash
   *   Hash of the content and resolved template.
   */
  public function __construct(
    public readonly RenderedContent $rendered,
    public readonly string $content,
    public readonly ?AiJsonldTemplateInterface $template,
    public readonly ?array $resolvedTemplate,
    public readonly string $hash,
  ) {}

}
