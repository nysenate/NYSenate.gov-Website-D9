<?php

namespace Drupal\nys_accumulator\Form;

use Drupal\Core\Config\Config;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configuration form for nys_accumulator module.
 */
class ConfigForm extends ConfigFormBase {

  /**
   * A shortcut to the nys_accumulator.settings config collection.
   *
   * @var \Drupal\Core\Config\Config
   */
  protected Config $localConfig;

  /**
   * {@inheritdoc}
   */
  public function __construct(ConfigFactoryInterface $config_factory, TypedConfigManagerInterface $typedConfigManager) {
    parent::__construct($config_factory, $typedConfigManager);

    $this->localConfig = $this->config('nys_accumulator.settings');
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('config.typed'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'accumulator_settings';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['target_only'] = [
      '#type' => 'textarea',
      '#title' => 'Enforce Submission Ownership',
      '#description' => $this->t('A list of webform IDs, separated by comma, space, or newline.  If a webform appears in this list, any submission from it will be tagged with the "target_only" marker in the event_info section.  The "target_only" marker indicates that a submission should be reported _only_ to the owner of the originating webform.'),
      '#default_value' => implode("\n", $this->localConfig->get('target_only') ?? []),
      '#rows' => 10,
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   *
   * Validates that preg_split() will not fail on the target_only field.
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    // Ensure target_only can be parsed.
    $list = (string) $form_state->getValue('target_only');
    $items = preg_split('/[\s,]+/', $list, -1, PREG_SPLIT_NO_EMPTY);

    // If not, reject, and inform the user.
    if ($items === FALSE) {
      $form_state->setErrorByName(
        'target_only',
        $this->t('Could not parse the submitted list (error: @err).  Please check your input and try again.', [
          '@err' => preg_last_error(),
        ])
      );
    }
    else {
      // To prevent submitForm from having to re-parse, store it in temporary.
      $form_state->setTemporaryValue('parsed_target_only', $items);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $list = $form_state->getTemporaryValue('parsed_target_only') ?? [];

    // Remove duplicates/empty strings, sort, and save.
    $list = array_unique(array_filter($list));
    natcasesort($list);
    $this->config('nys_accumulator.settings')
      ->set('target_only', array_values($list))
      ->save();

    // Report how many form IDs were saved.
    $count = count($list);
    $msg = $count . ' webform' . ($count != 1 ? 's' : '') . ' marked for owner-only reporting.';
    $this->messenger()->addStatus($msg);

    parent::submitForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['nys_accumulator.settings'];
  }

}
