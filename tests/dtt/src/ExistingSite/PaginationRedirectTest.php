<?php

namespace Drupal\Tests\nys\ExistingSite;

use Symfony\Component\DomCrawler\Crawler;

/**
 * Verifies that dead ?page= URLs redirect to canonical URLs and are CDN-cached.
 *
 * Crawlers append ?page=N to canonical URLs. Each variant is a new cache key,
 * so without a redirect every one renders the full page at origin. Covered:
 *  - /node, an unused promoted-content listing, redirects to the homepage.
 *  - Detail pages of the bundles in PaginationRedirectSubscriber drop
 *    page and keep other query parameters.
 *  - The redirect is public, with the browser max-age and the global shared
 *    s-maxage, so the CDN keeps it for the shared lifetime.
 *  - Covered pages gain no pager that the redirect would break.
 *
 * @group cache_regression
 */
class PaginationRedirectTest extends CacheTestBase {

  /**
   * Returns the bundles covered by the redirect subscriber.
   *
   * Read through the service because module classes cannot be autoloaded
   * before Drupal boots, which rules out data providers.
   */
  private function coveredBundles(): array {
    return \Drupal::service('nys_pagination.redirect_subscriber')::COVERED_BUNDLES;
  }

  // ---------------------------------------------------------------------------
  // Redirects
  // ---------------------------------------------------------------------------

  /**
   * A page parameter on a covered detail page redirects and is CDN-cached.
   *
   * Other query parameters survive. The repeat request must be a cache HIT with
   * the browser max-age and the global shared s-maxage.
   */
  public function testCoveredBundleRedirectsAreCachedByTheCdn(): void {
    foreach ($this->coveredBundles() as $bundle) {
      $path = $this->requireNodeUrlByType($bundle);
      $redirecting = $path . '?page=999&keep=1';

      $response = $this->anonClient->get($redirecting);
      $this->assertSame(301, $response->getStatusCode(), "Expected a 301 for the {$bundle} page {$redirecting}");
      $location = parse_url($response->getHeaderLine('location'));
      $this->assertSame($path, $location['path'] ?? NULL, $bundle);
      $this->assertSame('keep=1', $location['query'] ?? NULL, $bundle);

      $this->warmCache($redirecting);
      $this->assertAnonymousCacheHitWithCacheControl($redirecting, 300, 2592000, 300, 2592000);
    }
  }

  /**
   * Every form of the page parameter redirects, and none can set the target.
   */
  public function testEveryPageParameterFormRedirectsToTheCanonicalUrl(): void {
    $path = $this->requireNodeUrlByType('bill');
    $forms = [
      '?page=0',
      '?page=',
      '?page=999999999',
      '?page%5B0%5D=1',
      '?page=1&destination=https://example.com/',
    ];
    foreach ($forms as $form) {
      $response = $this->anonClient->get($path . $form);
      $this->assertSame(301, $response->getStatusCode(), $form);
      $location = parse_url($response->getHeaderLine('location'));
      $this->assertSame($path, $location['path'] ?? NULL, $form);
      $this->assertArrayNotHasKey('query', $location, $form);
      $this->assertContains($location['host'] ?? NULL, [NULL, parse_url(getenv('DTT_BASE_URL'), PHP_URL_HOST)], $form);
    }
  }

  /**
   * The /node listing, with or without a page, redirects to the homepage.
   */
  public function testFrontpageListingRedirectsToTheHomepage(): void {
    foreach (['/node', '/node?page=3'] as $path) {
      $response = $this->anonClient->get($path);
      $this->assertSame(301, $response->getStatusCode(), $path);
      $this->assertSame('/', parse_url($response->getHeaderLine('location'), PHP_URL_PATH), $path);
    }
    $this->warmCache('/node?page=3');
    $this->assertAnonymousCacheHitWithCacheControl('/node?page=3', 300, 2592000, 300, 2592000);
  }

  // ---------------------------------------------------------------------------
  // Guard rails
  // ---------------------------------------------------------------------------

  /**
   * Covered pages have no true pager.
   *
   * A true pager (numbered or next/previous links) navigates by page URL, so
   * redirecting ?page= would break it. The only ?page= links allowed are the
   * "Load more items" links of infinite-scroll views: JavaScript fetches those
   * items from /views/ajax, so the page URL is not involved.
   */
  public function testCoveredPagesHaveNoTruePager(): void {
    foreach ($this->coveredBundles() as $bundle) {
      $path = $this->requireNodeUrlByType($bundle);
      $response = $this->anonClient->get($path);
      $this->assertSame(200, $response->getStatusCode(), $path);

      $pagerLinks = (new Crawler((string) $response->getBody()))->filter(
        'a[href*="?page="]:not([title="Load more items"]), a[href*="&page="]:not([title="Load more items"])'
      );
      $this->assertCount(0, $pagerLinks,
        "The {$bundle} page {$path} has a pager that navigates by page URL. Remove '{$bundle}' from COVERED_BUNDLES.");
    }
  }

}
