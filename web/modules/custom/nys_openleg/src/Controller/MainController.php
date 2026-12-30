<?php

namespace Drupal\nys_openleg\Controller;

use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\Pager\PagerManagerInterface;
use Drupal\Core\Render\Markup;
use Drupal\nys_openleg\EntryTextFormatter;
use Drupal\nys_openleg\LawTypeContent;
use Drupal\nys_openleg\StatuteHelper;
use Drupal\nys_openleg_api\Plugin\OpenlegApi\Response\Error;
use Drupal\nys_openleg_api\Plugin\OpenlegApi\Response\ResponseSearch;
use Drupal\nys_openleg_api\Service\Api;
use Drupal\nys_openleg_api\Statute;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

/**
 * Class MainController.
 *
 * Handles routing for nys_openleg module.
 */
class MainController extends ControllerBase {

  /**
   * The request context used to direct API and rendering behavior.
   *
   * @var \Symfony\Component\HttpFoundation\Request
   */
  protected Request $request;

  /**
   * The app-level config object.
   *
   * @var \Drupal\Core\Config\ImmutableConfig
   */
  protected ImmutableConfig $config;

  /**
   * The book being requested.
   *
   * @var string
   */
  protected string $book;

  /**
   * The location being requested.
   *
   * @var string
   */
  protected string $location;

  /**
   * The pager manager service.
   *
   * @var \Drupal\Core\Pager\PagerManagerInterface
   */
  protected PagerManagerInterface $pager;

  /**
   * The Openleg API service.
   *
   * @var \Drupal\nys_openleg_api\Service\Api
   */
  protected Api $openLegApi;

  /**
   * The entry text formatter service.
   *
   * @var \Drupal\nys_openleg\EntryTextFormatter
   */
  protected EntryTextFormatter $entryTextFormatter;

  /**
   * The editable law type content.
   *
   * @var \Drupal\nys_openleg\LawTypeContent
   */
  protected LawTypeContent $lawTypeContent;

  /**
   * Constructor.
   *
   * Sets up the request and config objects, and configures the API
   * key to be used by ApiRequest objects.
   */
  public function __construct(RequestStack $request, FormBuilderInterface $formBuilder, PagerManagerInterface $pager, Api $openLegApi, ImmutableConfig $openlegConfig, EntryTextFormatter $entryTextFormatter, LawTypeContent $lawTypeContent) {
    // Set the request context to the current request by default.
    $this->setRequest($request->getCurrentRequest());

    // Set the form builder.
    $this->formBuilder = $formBuilder;

    // Set the pager.
    $this->pager = $pager;

    // Set the API Manager service reference.
    $this->openLegApi = $openLegApi;

    // Set the app config as a local reference.
    $this->config = $openlegConfig;

    // Set the entry text formatter.
    $this->entryTextFormatter = $entryTextFormatter;

    // Set the law type content.
    $this->lawTypeContent = $lawTypeContent;
  }

  /**
   * Sets the request context.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The current request.
   */
  public function setRequest(Request $request): void {
    $this->request = $request;
  }

  /**
   * Injects the request and config objects into construction.
   *
   * @return static
   */
  public static function create(ContainerInterface $container): MainController {
    return new static(
      $container->get('request_stack'),
      $container->get('form_builder'),
      $container->get('pager.manager'),
      $container->get('openleg_api'),
      $container->get('openleg_api.config'),
      $container->get('nys_openleg.entry_text_formatter'),
      $container->get('nys_openleg.law_type_content')
    );
  }

  /**
   * Route handler for browsing statutes.  Returns a renderable array.
   *
   * Every request will conform to one of three conditions:
   *   - No book or location, or book == 'all'
   *     At the top level, requires rendering all book types.
   *   - A book name matching a law type identifier
   *     At the type level, requires rendering all books within that type.
   *   - Any other book name, and optional location
   *     At the book/location level, requires rendering that location.
   *
   * Note that book entries do have a location specified in OL.  If a
   * valid book is detected, but no location is provided, the location
   * for the book will be used instead.
   *
   * @return array
   *   A renderable array.
   */
  public function browse(string $book = 'all', string $location = ''): array {
    // Standardize the incoming request parts.
    $book = $book ?: 'all';

    // Fetch all the types, initialize the search.
    $law_types = StatuteHelper::getLawTypes();
    $suppress_search = $this->config->get('suppress_search') ?? FALSE;

    // Initialize important paths.
    $base_share_path = $this->request->getSchemeAndHttpHost() . StatuteHelper::baseUrl();
    $share_path = $base_share_path . '/' .
      implode('/', array_filter([$book, $location]));

    // Initialize the return.
    $ret = [
      '#theme' => 'nys_openleg_result',
      '#attached' => ['library' => ['nys_openleg/openleg']],
      '#share_path' => $share_path,
    ];

    // Initialize the breadcrumb sources.
    $law_type = '';
    $parents = NULL;

    // CONDITION ONE: all, or no book type.
    if ($book == 'all') {
      $ret['#level'] = '0';
      // Just need title and a list of book types.
      $ret['#title'] = 'The Laws of New York';
      $ret['#title_parts'] = [$ret['#title'], NULL, $this->t('Browse the laws of New York State.')];
      $ret['#list_items'] = $this->withLawTypeContent($law_types);
    }
    // CONDITION TWO: a list of book types.
    elseif (array_key_exists($book, $law_types)) {
      // Minimal breadcrumb.  Also, title and a list of books.
      $law_type = $book;
      $content = $this->lawTypeContent->get($book);
      $ret['#title'] = $content['name'] ?? StatuteHelper::LAW_TYPE_NAMES[$book] ?? '';
      // The subtitle shows below the title, as the headline detail.
      $ret['#title_parts'] = [$ret['#title'], NULL, $content['subtitle'] ?? NULL];
      $ret['#level'] = '1';
      $ret['#list_items'] = array_map(
        function ($v) use ($base_share_path) {
          return [
            'name' => $v->lawId,
            'description' => $v->name,
            'url' => $base_share_path . '/' . $v->lawId,
          ];
        },
        StatuteHelper::getBooksByType($book)
      );
    }
    // CONDITION THREE: not either of the other two conditions.
    else {
      $ret['#level'] = '2';

      // Get the statute.  Consider any historical milestone being requested.
      $history = $this->request->request->get('history') ?: '';
      try {
        $statute = $this->openLegApi->getStatute($book, $location, $history);
      }
      catch (\Throwable) {
        $statute = NULL;
      }

      // If the entry is not found (or other OL error), render the error page.
      if (!(($statute instanceof Statute) && $statute->tree->success())) {
        return [
          '#theme' => 'nys_openleg_not_found',
          '#attached' => ['library' => ['nys_openleg/openleg']],
          '#browse_url' => $base_share_path,
          '#cache' => [
            // Use a short TTL rather than the full 7-day TTL used for
            // successful pages. The error condition may be a momentary OpenLeg
            // API disruption rather than a permanently missing law/statute;
            // a 5-minute cache is enough to absorb bot traffic without
            // locking in a stale error page for a week if OL recovers quickly.
            'max-age' => 300,
            'tags' => ['nys_openleg:laws'],
          ],
        ];
      }

      // Set up the breadcrumb sources.
      $law_type = $statute->tree->result()->info->lawType;
      $parents = $statute->parents();

      // Set up some template variables.
      $doc_type = $statute->detail->result()->docType ?? EntryTextFormatter::SECTION;
      $ret['#title_parts'] = $statute->fullTitle();
      $ret['#title'] = implode(' ', $ret['#title_parts']);
      // The formatter escapes all text, so its output is safe to print.
      $ret['#entry_text'] = Markup::create($this->entryTextFormatter->format(
        $statute->text(TRUE),
        $doc_type
      ));
      $ret['#doc_type'] = $doc_type;

      // Set the navigation references.
      $ret['#nav'] = array_map(
        function ($v) use ($base_share_path) {
          return $v ? [
            'name' => $v->docType . ' ' . $v->docLevelId,
            'description' => $v->title,
            'url' => $base_share_path . '/' . $v->lawId . '/' . $v->locationId,
          ] : [];
        },
        $statute->siblings() + ['up' => end($parents)]
      );

      // Include the milestone selection form.
      $ret['#history'] = $this->formBuilder
        ->getForm('Drupal\nys_openleg\Form\HistoryForm', $statute);

      // Generate the list_items from the statute children.
      $ret['#list_items'] = array_map(
        function ($v) use ($base_share_path) {
          return [
            'name' => $v->docType . ' ' . $v->docLevelId,
            'description' => $v->title,
            'url' => $base_share_path . '/' . $v->lawId . '/' . $v->locationId,
          ];
        },
        $statute->children()
      );
    }

    // Set up the email sharing variables.
    $ret['#mail_title'] = (is_array($ret['#title']))
      ? reset($ret['#title'])
      : $ret['#title'];
    $ret['#mail_link'] = "mailto:?subject=" . $ret['#mail_title'] .
      " | NY State Senate&body=Check out this law: " . $ret['#share_path'];

    // Get the breadcrumbs.
    $ret['#breadcrumbs'] = StatuteHelper::breadcrumbs($law_type, $parents);

    // Only render the search box if it has not been suppressed.
    if (!$suppress_search) {
      $ret['#search'] = $this->formBuilder
        ->getForm('Drupal\nys_openleg\Form\SearchForm');
    }

    // Cache for 7 days, keyed by the nys_openleg:laws tag so that the admin
    // flush button and any future automated purge can invalidate all OL pages.
    // 2026-12-28 reduce lifetime to 2 days, pending granular controls
    // and automation w/OL's update feed.
    $ret['#cache'] = [
      'max-age' => StatuteHelper::MAX_CACHE_LIFETIME,
      'tags' => ['nys_openleg:laws'],
    ];

    // Levels 0 and 1 show editable law type content.
    if (in_array($ret['#level'], ['0', '1'], TRUE)) {
      $ret['#cache']['tags'][] = LawTypeContent::CACHE_TAG;
    }

    return $ret;
  }

  /**
   * Merges the editable law type content into the API law types.
   *
   * The API decides which law types exist. A term without a matching API type
   * is skipped, and an API type without a term keeps its API values. Types
   * with a term are listed first, in term weight order. The card and teaser
   * title (description) comes from the term label, and the name from the
   * term name.
   *
   * @param array $law_types
   *   The law types from StatuteHelper::getLawTypes().
   *
   * @return array
   *   The law types, each with added keys: text, button_label.
   */
  protected function withLawTypeContent(array $law_types): array {
    $ret = [];
    foreach ($this->lawTypeContent->byCode() as $code => $content) {
      if (isset($law_types[$code])) {
        $ret[$code] = [
          'description' => $content['label'] ?? $content['name'],
          'name' => $content['name'],
          'text' => $content['text'],
          'button_label' => $content['button_label'],
        ] + $law_types[$code];
      }
    }
    // Keep API types with no term (new type, unpublished term, typo in code).
    foreach ($law_types as $code => $law_type) {
      $ret[$code] ??= $law_type + [
        'text' => NULL,
        'button_label' => NULL,
      ];
    }
    return $ret;
  }

  /**
   * Route handler for searching statutes.  Returns a renderable array.
   */
  public function search($search_term = ''): array|Response {
    // If search_term is not in the URL, try to find it in form POST or the
    // query string.
    if (!$search_term) {
      $search_term = $this->request->request->get('search_term')
        ?? ($this->request->query->get('search_term') ?? '');

      // If one has been found, redirect to ensure the URL is proper.
      if ($search_term) {
        return $this->redirect('nys_openleg.search', ['search_term' => $search_term]);
      }
    }

    // Get the search form.
    // @phpstan-ignore-next-line
    $form = $this->formBuilder
      ->getForm('Drupal\nys_openleg\Form\SearchForm', $search_term);

    // Initialize the pager values.  Pager is zero-based, search is not.
    $use_pager = FALSE;
    $page = $this->pager->findPage() + 1;
    $per_page = (int) $this->request->query->get('per_page', 25);
    $results = [];
    $total = 0;
    $error = '';

    // Execute the search and reformat into the results array.
    if ($search_term) {
      $search = $this->openLegApi->getSearch(
        'statute',
        StatuteHelper::buildSearchQuery($search_term),
        [
          'page' => $page,
          'per_page' => $per_page,
        ]
      );

      // OpenLeg answers a malformed query (e.g., "alcohol AND", "foo:") with
      // an Error, and a query with no hits with an EmptyList. Neither is a
      // search response: show zero results and, for an Error, say why.
      if ($search instanceof Error) {
        $error = $this->t('Your search could not be completed. Check the search terms and try again.');
      }
    }

    if (($search ?? NULL) instanceof ResponseSearch) {
      $total = $search->total();
      foreach ($search->items() as $item) {
        // Find the important data points.
        $lawId = $item->result->lawId ?? '';
        $docType = $item->result->docType ?? '';
        $docLevelId = $item->result->docLevelId ?? '';
        $locationId = $item->result->locationId ?? '';
        $title = current($item->highlights->title ?? []) ?: ($item->result->title ?? '');
        $activeDate = $item->result->activeDate ?? '';

        // To ensure presentation, these four data points must be populated.
        // Location could be empty.
        if ($lawId && $docType && $docLevelId && $title) {
          // Create the data structure for the template.
          $url = StatuteHelper::baseUrl() . '/' .
            implode('/', array_filter([$lawId, $locationId]));
          $highlights = implode('', array_map(
            fn(string $text): string => '<p>' . $this->entryTextFormatter->formatSnippet($text) . '</p>',
            $item->highlights->text ?? []
          ));
          $results[] = [
            'name' => implode(' ', [$lawId, $docType, $docLevelId]),
            // Highlighted titles contain <em>; the formatter escapes the rest.
            'description' => Markup::create($this->entryTextFormatter->formatSnippet($title)),
            'text' => $highlights,
            'byline' => $activeDate,
            'url' => $url,
          ];
        }
      }

      // Only use the pager theme if the results make sense.
      $offsets = $search->offset();
      if ($use_pager = ($search->count() > 0) && ($offsets['start'] < $offsets['end'])) {
        $this->pager->createPager($offsets['total'], $per_page);
      }
    }

    return [
      '#theme' => 'nys_openleg_search_results',
      '#attached' => ['library' => ['nys_openleg/openleg']],
      // Arbitrary law_type to get the top level link.
      '#breadcrumbs' => StatuteHelper::breadcrumbs('MISC'),
      '#search_form' => $form,
      '#results' => $results,
      '#pager' => $use_pager ? ['#type' => 'pager', '#tags' => [4 => $this->pager->getPager()->getTotalPages()]] : '',
      '#total' => $total,
      '#error' => $error,
      '#term' => $search_term,
      '#url' => $form['#action'],
    ];
  }

}
