<?php

namespace Drupal\nys_senators\Service;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\taxonomy\Entity\Term;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Provides access to the microsite themes defined in CSS.
 */
class Microsites {

  /**
   * The cache key for the compiled theme information.
   */
  const string CACHE_NAME_MICROSITES = 'nys_senators.microsite_urls';

  /**
   * The cache key for the compiled theme information.
   */
  const string CACHE_NAME_THEMES = 'nys_senators.microsite_themes';

  /**
   * The maximum age in seconds of the theme compilation.
   */
  const int CACHE_MAX_AGE_THEMES = 86400;

  /**
   * The path to the relevant SCSS file.
   */
  const string SCSS_FILE = 'src/patterns/global/colors/_colors.scss';

  /**
   * The regex pattern used to parse color assignments in SCSS.
   */
  const string SCSS_PATTERN = '/\\$([A-Za-z_0-9]+)_(%%parts%%): (#[a-fA-F0-9]{6})/';

  /**
   * A default theme to use if anything goes wrong.
   */
  const array DEFAULT_THEME = [
    'name' => 'default',
    'lgt' => '#FFFFFF',
    'med' => '#FFFFFF',
    'drk' => '#FFFFFF',
  ];

  /**
   * Drupal's Default Cache service.
   *
   * @var \Drupal\Core\Cache\CacheBackendInterface
   */
  protected CacheBackendInterface $cache;

  /**
   * Drupal's Theme Handler service.
   *
   * @var \Drupal\Core\Extension\ThemeHandlerInterface
   */
  protected ThemeHandlerInterface $theme;

  /**
   * Drupal's Entity Type Manager service.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * Symfony's RequestStack service.
   *
   * @var \Symfony\Component\HttpFoundation\RequestStack
   */
  protected RequestStack $requestStack;

  /**
   * Class-level cache for microsite compilations.
   *
   * @var array
   */
  protected array $cachedMicrosites = [];

  /**
   * Class-level cache for theme compilations.
   *
   * @var array
   */
  protected array $cachedThemes = [];

  /**
   * Constructor.
   */
  public function __construct(
    EntityTypeManagerInterface $entityTypeManager,
    CacheBackendInterface $cache,
    ThemeHandlerInterface $theme,
    RequestStack $requestStack,
  ) {
    $this->cache = $cache;
    $this->theme = $theme;
    $this->entityTypeManager = $entityTypeManager;
    $this->requestStack = $requestStack;
  }

  /**
   * Reads the defined themes from the SCSS file.
   *
   * @return array
   *   In which each key is a theme name, and each value is an array with keys
   *   for each of the theme's properties (including 'name', which is the same
   *   as the key).  The return will always include the 'default' entry.
   *
   * @see static::DEFAULT_THEME
   */
  protected function readScssPalettes(): array {
    // The default theme holds the acceptable parts.
    $theme_parts = implode('|', array_diff(array_keys(static::DEFAULT_THEME), ['name']));
    // Use the discovered parts to build the pattern.
    $pattern = str_replace('%%parts%%', $theme_parts, static::SCSS_PATTERN);

    // Read the file.
    $theme_dir = $this->theme->getTheme($this->theme->getDefault())->getPath();
    $css = file_get_contents($theme_dir . '/' . static::SCSS_FILE) ?: '';

    // Match the file contents against the regex.
    $results = [];
    preg_match_all($pattern, $css, $results);

    // Initialize with the default theme.
    $palettes = ['default' => static::DEFAULT_THEME];
    if (is_array($results) && count($results) == 4) {
      // Compile the results.
      foreach ($results[1] as $key => $val) {
        // Every palette is initialized the default as well.
        if (!array_key_exists($val, $palettes)) {
          $palettes[$val] = array_merge(static::DEFAULT_THEME, ['name' => $val]);
        }
        $palettes[$val][$results[2][$key]] = $results[3][$key];
      }
    }

    return $palettes;
  }

  /**
   * Fetch the array of themes, either from cache, or from the file.
   */
  protected function getThemes(bool $refresh = FALSE): array {
    // If class-level cache is empty, pull from the database.
    if (!$this->cachedThemes) {
      $this->cachedThemes = $this->cache->get(static::CACHE_NAME_THEMES)->data ?? [];
    }

    // If still empty, rebuild from source.
    if (!$this->cachedThemes || $refresh) {
      $this->compileThemes();
    }

    return $this->cachedThemes;
  }

  /**
   * Fetches a single theme by name, or all themes if no name is given.
   */
  public function getTheme(string $name = ''): array {
    return $name
      ? (($this->getThemes()[$name]) ?? static::DEFAULT_THEME)
      : $this->getThemes();
  }

  /**
   * Rebuilds the cache entry for the compiled array of themes.
   */
  public function compileThemes(): void {
    $this->cachedThemes = $this->readScssPalettes();
    $this->cache->set(static::CACHE_NAME_THEMES, $this->cachedThemes, time() + static::CACHE_MAX_AGE_THEMES);
  }

  /**
   * Gets the URL to a senator's microsite.  Empty string, if not found.
   */
  public function getMicrosite(Term $senator): string {
    return $this->getMicrosites()[$senator->id()] ?? '';
  }

  /**
   * Gets an array matching senator term ID to senator microsite URL.
   */
  public function getMicrosites(bool $refresh = FALSE): array {
    // If local cache is empty, load from the database.
    if (!$this->cachedMicrosites) {
      $this->cachedMicrosites = $this->cache->get($this->getMicrositesCacheId())->data ?? [];
    }

    // If local cache is still empty, rebuild.
    if (!$this->cachedMicrosites || $refresh) {
      $this->cachedMicrosites = $this->compileMicrosites();
    }

    return $this->cachedMicrosites;
  }

  /**
   * Gets the cache ID for the compiled microsite URLs on the current host.
   *
   * The URLs are absolute and built from the current request's host (NYS-157),
   * so each host needs its own entry.
   */
  protected function getMicrositesCacheId(): string {
    return static::CACHE_NAME_MICROSITES . ':' . $this->requestStack->getCurrentRequest()->getSchemeAndHttpHost();
  }

  /**
   * Gets the taxonomy term for a specified microsite page type.
   */
  protected function getPageTypeTerm(string $type): ?Term {
    try {
      $terms = $this->entityTypeManager
        ->getStorage('taxonomy_term')
        ->loadByProperties([
          'vid' => 'microsite_page_type',
          'name' => ucwords($type),
        ]);
      $term = current($terms) ?: NULL;
    }
    catch (\Throwable) {
      $term = NULL;
    }
    return $term;
  }

  /**
   * Compiles an array, such that [<senator_id> => <landing_url>, ...].
   *
   * All senators with landing pages are included, regardless of "active"
   * status.  If the page type term cannot be found, or if microsite pages
   * can not be loaded, an empty array will be returned.
   */
  protected function compileMicrosites(): array {
    $landing_term = $this->getPageTypeTerm('landing');
    $landing_id = $landing_term?->id() ?? 0;

    // Find all microsite_page nodes assigned to the found term.
    try {
      $pages = $this->entityTypeManager
        ->getStorage('node')
        ->loadByProperties(
          [
            'type' => 'microsite_page',
            'field_microsite_page_type' => $landing_id,
          ]
        );
    }
    catch (\Throwable) {
      $pages = [];
    }

    // Compile the array, in the form [<senator_id> => <landing_page_url>, ...].
    $urls = [];
    $url_options = [
      'absolute' => TRUE,
      'base_url' => $this->requestStack->getCurrentRequest()->getSchemeAndHttpHost(),
    ];
    foreach ($pages as $page) {
      try {
        $senator_id = $page->field_senator_multiref->entity->id() ?? 0;
        $url = $page->toUrl('canonical', $url_options)->toString();
      }
      catch (\Throwable) {
        $senator_id = 0;
        $url = '';
      }
      if ($senator_id && $url) {
        $urls[$senator_id] = $url;
      }
    }

    // Save to cache. This write was removed in NYS-157, which made the URLs
    // depend on the request host: the old cache ID had no host in it, so
    // whichever host compiled first (e.g. www-test.nysenate.gov) had its URLs
    // served to every other host (test-nysenate-2022.pantheonsite.io). The
    // write was dropped instead of fixed, and getMicrosites() kept reading an
    // entry that was never written again, so every request recompiled (NYS-364:
    // compileMicrosites() was a hot spot in the Dec 2026 outage). The cache ID
    // now includes the host, which restores the cache without that regression.
    $this->cache->set(
      $this->getMicrositesCacheId(),
      $urls,
      $this->cache::CACHE_PERMANENT,
      [
        'node_list:microsite_page',
        'taxonomy_term_list:senator',
        'taxonomy_term_list:microsite_page_type',
      ],
    );

    return $urls;
  }

}
