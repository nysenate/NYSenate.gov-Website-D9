<?php

namespace Drupal\nys_openleg\Form;

use Drupal\Component\Utility\Xss;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Markup;
use Drupal\nys_openleg\StatuteHelper;

/**
 * Class SearchForm.
 *
 * Form-handling class for NYS Openleg search.
 */
class SearchForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'nys_openleg_search_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    // In order of precedence, look for a search term in build_info,
    // form post, and query string parameter.  First one wins.
    $search_term = (string) ($form_state->getBuildInfo()['args'][0] ?? '');

    return [
      'title' => ['#markup' => Markup::create('<h3 class="search-title-heading"><button id="openleg-search-toggle" type="button" class="search-title" aria-controls="edit-search-form-container" aria-expanded="false">Search OpenLegislation Statutes</button></h3>')],
      'search_form_container' => [
        '#type' => 'container',
        '#attributes' => [
          'id' => 'edit-search-form-container',
          'aria-labelledby' => 'openleg-search-toggle',
        ],
        'search_term' => [
          '#type' => 'textfield',
          '#title' => 'Search Term',
          // The nys theme prints the label in nys:keyword-search.
          '#title_display' => 'none',
          '#default_value' => Xss::filter($search_term),
        ],
        'go' => [
          // Submit elements render via #theme_wrappers (not #theme); this
          // suggestion falls back to input__submit when no template exists.
          '#theme_wrappers' => ['input__submit__nys_openleg_search'],
          '#type' => 'submit',
          '#value' => 'Search',
        ],
      ],
      '#action' => StatuteHelper::baseUrl() . '/search',
    ];

  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $form_state->disableRedirect();
  }

}
