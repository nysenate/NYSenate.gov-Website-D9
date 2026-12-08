<?php

namespace Drupal\nys_openleg;

use Drupal\Core\Entity\EntityTypeManagerInterface;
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
   * Constructor.
   */
  public function __construct(protected EntityTypeManagerInterface $entityTypeManager) {}

  /**
   * Fetches the content of all published law type terms.
   *
   * @return array
   *   Keyed by law type code, in term weight order. Each value has keys:
   *   name, label, text, button_label, subtitle. Empty fields are NULL.
   */
  public function byCode(): array {
    if ($this->content === NULL) {
      $this->content = [];
      $storage = $this->entityTypeManager->getStorage('taxonomy_term');
      $ids = $storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('vid', self::VOCABULARY)
        ->condition('status', 1)
        ->sort('weight')
        ->sort('name')
        ->execute();

      /** @var \Drupal\taxonomy\TermInterface $term */
      foreach ($storage->loadMultiple($ids) as $term) {
        $code = $term->get('field_law_type_code')->value;
        if ($code && !isset($this->content[$code])) {
          $this->content[$code] = $this->termContent($term);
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
