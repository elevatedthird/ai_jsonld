<?php

namespace Drupal\ai_jsonld\Controller;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Drupal\path_alias\AliasManagerInterface;
use Drupal\ai\AiProviderPluginManager;
use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Main class that generates JSON-LD using AI.
 */
class GenerateJsonLdController extends ControllerBase {

  /**
   * Stores error messages.
   *
   * @var array
   */
  private $errors = [];

  /**
   * Stores Drupal logger.
   *
   * @var \Psr\Log\LoggerInterface
   */
  private $logger;

  /**
   * Stores Drupal configuration.
   *
   * @var \Drupal\Core\Config\ImmutableConfig
   */
  private $config;

  /**
   * Config factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * Logger factory.
   *
   * @var \Drupal\Core\Logger\LoggerChannelFactoryInterface
   */
  protected $loggerFactory;

  /**
   * AI Provider Manager service.
   *
   * @var \Drupal\ai\AiProviderPluginManager
   */
  protected $aiProviderManager;

  /**
   * Alias manager service.
   *
   * @var \Drupal\path_alias\AliasManagerInterface
   */
  protected $aliasManager;

  /**
   * Schema type discovery service.
   *
   * @var \Drupal\schema_metatag_ai\SchemaTypeDiscoveryService
   */
  protected $schemaDiscovery;

  /**
   * GenerateSchemaMetatag constructor.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $logger_factory
   *   The logger factory.
   * @param \Drupal\ai\AiProviderPluginManager $ai_provider_manager
   *   The AI provider manager service.
   */
  public function __construct(LoggerChannelFactoryInterface $logger_factory, AiProviderPluginManager $ai_provider_manager) {
    $this->loggerFactory = $logger_factory;
    $this->aiProviderManager = $ai_provider_manager;
    $this->logger = $logger_factory->get('ai_jsonld');
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('logger.factory'),
      $container->get('ai.provider')
    );
  }

  /**
   * Generate JSON-LD data using AI.
   */
  public function generate(NodeInterface $node): JsonResponse {
    // dump($node); die;

    try {
      $prompt = 'https://www.internationalpaper.com/recycling';
      
      // Create AI chat input
      $messages = new ChatInput([
        new ChatMessage('user', $prompt),
      ]);
      // Set a system message.
      $messages->setSystemPrompt('You are an AEO analyst focused on generating accurate JSON-LD data. You will be given a url to analyze. Only respond with the JSON-LD data without any additional text or explanations. Ensure the output is valid JSON-LD and adheres to schema.org standards. If you cannot generate valid JSON-LD, respond with an empty JSON object {}.');
      
      // Get AI provider settings for Chat operation.
      $chat_provider = $this->aiProviderManager->getSetProvider('chat');
      $ai_provider = $chat_provider['provider_id']->getPluginDefinition();
      $ai_provider = $ai_provider['id'];
      $ai_model = $chat_provider['model_id'];
      
      // Use the AI service to generate schema data
      // dump($ai_provider, $ai_model); die;
      $provider = $this->aiProviderManager->createInstance($ai_provider);
      $response = $provider->chat($messages, $ai_model);

      if (!$response) {
        $this->errors[] = 'Failed to get response from AI service.';
        return NULL;
      }

      $generated_data = $response->getNormalized();

      if (!$generated_data) {
        $this->errors[] = 'Failed to parse AI response.';
        return NULL;
      }

      $text = $generated_data->getText();
      // Extract any text between ```json and ``` if it exists, otherwise use the full response text
      if (preg_match('/```json\s*(.*?)\s*```/s', $text, $matches)) {
        $json_text = $matches[1];
      } else {
        $json_text = $text;
      }
      return new JsonResponse(['data' => $json_text], 200, ['Content-Type' => 'application/json']);

    } catch (\Exception $e) {
      $this->errors[] = 'Error generating schema data: ' . $e->getMessage();
      $this->logger->error('Schema metatag AI generation failed: @error', ['@error' => $e->getMessage()]);
      return new JsonResponse(['data' => 'Error, please check logs for details.'], 500, ['Content-Type' => 'application/json']);
    }
  }

}
