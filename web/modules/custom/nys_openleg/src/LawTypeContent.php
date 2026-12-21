<?php

namespace Drupal\nys_openleg;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\taxonomy\TermInterface;

/**
 * Loads the editable content for law types from the law_type vocabulary.
 *
 * Each term is matched to an OpenLeg law type by field_law_type_code.
 */
class LawTypeContent {

  /**
   * The vocabulary holding the law type terms.
   */
  const string VOCABULARY = 'law_type';

  /**
   * Cache tag invalidated when any law_type term changes.
   */
  const string CACHE_TAG = 'taxonomy_term_list:law_type';

  /**
   * The loaded content, keyed by law type code.
   *
   * @var array|null
   */
  protected ?array $content = NULL;

  /**
   * The logger channel.
   *
   * @var \Drupal\Core\Logger\LoggerChannelInterface
   */
  protected LoggerChannelInterface $logger;

  /**
   * Constructor.
   */
  public function __construct(protected EntityTypeManagerInterface $entityTypeManager, LoggerChannelFactoryInterface $loggerFactory) {
    $this->logger = $loggerFactory->get('nys_openleg');
  }

  /**
   * Fetches the content of all published law type terms.
   *
   * If the terms can't be loaded, there is no content and the caller falls
   * back to the API values. A term that can't be read is skipped.
   *
   * @return array
   *   Keyed by law type code, in term weight order. Each value has keys:
   *   name, label, text, button_label, subtitle. Empty fields are NULL.
   */
  public function byCode(): array {
    if ($this->content === NULL) {
      $this->content = [];
      try {
        $storage = $this->entityTypeManager->getStorage('taxonomy_term');
        $ids = $storage->getQuery()
          ->accessCheck(FALSE)
          ->condition('vid', self::VOCABULARY)
          ->condition('status', 1)
          ->sort('weight')
          ->sort('name')
          ->execute();
        $terms = $storage->loadMultiple($ids);
      }
      catch (\Throwable $e) {
        $this->logger->error('Could not load law type terms: @msg', ['@msg' => $e->getMessage()]);
        $terms = [];
      }

      /** @var \Drupal\taxonomy\TermInterface $term */
      foreach ($terms as $term) {
        try {
          $code = $term->get('field_law_type_code')->value;
          if ($code && !isset($this->content[$code])) {
            $this->content[$code] = $this->termContent($term);
          }
        }
        catch (\Throwable $e) {
          $this->logger->error('Could not read law type term @tid: @msg', [
            '@tid' => $term->id(),
            '@msg' => $e->getMessage(),
          ]);
        }
      }
    }

    return $this->content;
  }

  /**
   * Fetches the content for one law type code.
   */
  public function get(string $code): ?array {
    return $this->byCode()[$code] ?? NULL;
  }

  /**
   * Builds the content array for a term.
   *
   * @throws \Drupal\Core\TypedData\Exception\MissingDataException
   *   If the description can't be read.
   * @throws \InvalidArgumentException
   *   If one of the fields doesn't exist.
   */
  protected function termContent(TermInterface $term): array {
    $description = $term->get('description')->first();
    return [
      'name' => $term->getName(),
      'label' => $term->get('field_law_type_label')->value ?: NULL,
      'text' => ($description && $description->value) ? [
        '#type' => 'processed_text',
        '#text' => $description->value,
        '#format' => $description->format,
      ] : NULL,
      'button_label' => $term->get('field_law_type_button_label')->value ?: NULL,
      'subtitle' => $term->get('field_law_type_subtitle')->value ?: NULL,
    ];
  }

}
