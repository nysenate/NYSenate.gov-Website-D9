<?php

namespace Drupal\nys_openleg\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\nys_openleg_api\Statute;

/**
 * Class HistoryForm.
 *
 * Form-handling class for NYS Openleg history selector.
 */
class HistoryForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'nys_openleg_history_form';
  }

  /**
   * {@inheritdoc}
   *
   * Requires an instance of Drupal\nys_openleg\Api\Request\Statute as the
   * first buildInfo argument.
   *
   * Note that this form is meant to embed into a page with its own controller.
   * The caller must deal with any submissions.
   *
   * The 'history' control could be empty, or a selected milestone as "Y-m-d",
   * or the string "current" (indicating "most recent revision").
   *
   * @throws \InvalidArgumentException
   *   If no Statute is received.
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    // Validate the required buildInfo argument.
    $statute = $form_state->getBuildInfo()['args'][0] ?? NULL;
    if (!($statute instanceof Statute)) {
      throw new \InvalidArgumentException('HistoryForm requires a Statute object as an argument');
    }

    // Ensure this form is not cached.
    $form_state->disableCache();

    // Find the publish dates (most recent, and for this history marker)
    $current = $statute->getActiveDate() ?: '--ERROR--';
    $latest = $statute->getLatestActiveDate();

    // Get the relevant publish dates.  Reverse the sort order.
    $dates = $statute->getPublishDates();
    rsort($dates);

    // Viewing the base URL (without a POSTed milestone) shows the latest.
    // Without a URL, the template leaves out the link.
    try {
      $latest_url = Url::fromRoute('<current>')->toString();
    }
    catch (\Throwable) {
      $latest_url = '';
    }

    // Render the history form.
    return [
      'milestone' => [
        '#theme' => 'nys_openleg_history_milestone',
        '#current' => $current,
        '#latest' => $latest,
        '#is_most_recent' => ($current === $latest),
        '#latest_url' => $latest_url,
      ],
      'history' => [
        '#type' => 'select',
        '#empty_option' => $this->t('-- Choose a Date --'),
        '#options' => array_combine($dates, $dates),
        '#default_value' => $current,
        '#title' => $this->t('View historical revision as of:'),
        '#title_display' => 'none',
      ],
      'actions' => [
        '#type' => 'actions',
        'submit' => [
          // Submit elements render via #theme_wrappers (not #theme); this
          // suggestion falls back to input__submit when no template exists.
          '#theme_wrappers' => ['input__submit__nys_openleg_history'],
          '#type' => 'submit',
          '#value' => $this->t('View'),
        ],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   *
   * Submissions are handled by MainController::browse(), which reads the
   * POSTed 'history' value directly.  Redirects must be disabled, otherwise
   * the submit button causes a redirect to a GET request and the selected
   * milestone is lost.
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $form_state->disableRedirect();
  }

}
