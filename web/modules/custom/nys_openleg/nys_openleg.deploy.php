<?php

/**
 * @file
 * Deploy hooks for nys_openleg.
 *
 * Runs in "drush deploy" after the config import.
 */

use Drupal\nys_openleg\LawTypeContent;

/**
 * Creates the law_type terms with their initial content.
 */
function nys_openleg_deploy_create_law_type_terms(): string {
  $terms = [
    'CONSOLIDATED' => [
      'name' => 'Consolidated Laws',
      'label' => 'Consolidated laws of New York (e.g. codes or statutes)',
      'description' => '<p>Consolidated laws are the official compilation of permanent, general statutory laws enacted by the New York State Legislature, organized by subject matter into distinct chapters.</p>',
      'button_label' => 'Explore consolidated laws',
      'subtitle' => 'Codes & Statutes enacted by New York State.',
    ],
    'UNCONSOLIDATED' => [
      'name' => 'Unconsolidated Laws',
      'label' => 'Unconsolidated laws of New York (e.g. session laws or acts)',
      'description' => '<p>Unconsolidated laws contain the annotated text of laws of a general and permanent nature, which were not classified by the Legislature to the Consolidated laws of the State of New York.</p>',
      'button_label' => 'Explore unconsolidated laws',
      'subtitle' => 'Laws of a general and permanent nature',
    ],
    'COURT_ACTS' => [
      'name' => 'Court Acts',
      'label' => 'Court Acts of New York',
      'description' => '<p>Text TBD</p>',
      'button_label' => 'Explore court acts',
      'subtitle' => NULL,
    ],
    'RULES' => [
      'name' => 'Legislative House Rules',
      'label' => 'Legislative House Rules',
      'description' => '<p>The Rules of the Senate list the procedures that Senators must follow for bills to make it through the lawmaking process. They are crafted to ensure that the Senate stays focused and productive.</p>',
      'button_label' => 'Explore house rules',
      'subtitle' => 'The rules that Senators must follow',
    ],
    'MISC' => [
      'name' => 'Miscellaneous',
      'label' => 'Miscellaneous / Other',
      'description' => '<p>The New York State Constitution is the foundation of New York State Government. Moreover, it is the document that gives the Senate - together with the Assembly and the Executive - the power and responsibility to create and maintain the Laws of New York.</p>',
      'button_label' => 'Explore Miscellaneous',
      'subtitle' => NULL,
    ],
  ];

  $storage = \Drupal::entityTypeManager()->getStorage('taxonomy_term');
  $created = [];
  $weight = 0;
  foreach ($terms as $code => $term) {
    // Skip codes that already have a term, e.g. one added by hand.
    $existing = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('vid', LawTypeContent::VOCABULARY)
      ->condition('field_law_type_code', $code)
      ->count()
      ->execute();
    if (!$existing) {
      $storage->create([
        'vid' => LawTypeContent::VOCABULARY,
        'name' => $term['name'],
        'weight' => $weight,
        'description' => [
          'value' => $term['description'],
          'format' => 'basic_html',
        ],
        'field_law_type_code' => $code,
        'field_law_type_label' => $term['label'],
        'field_law_type_button_label' => $term['button_label'],
        'field_law_type_subtitle' => $term['subtitle'],
      ])->save();
      $created[] = $code;
    }
    $weight++;
  }

  return $created
    ? 'Created law type terms: ' . implode(', ', $created)
    : 'All law type terms already exist.';
}
