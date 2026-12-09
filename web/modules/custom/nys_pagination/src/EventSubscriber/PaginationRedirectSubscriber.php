<?php

namespace Drupal\nys_pagination\EventSubscriber;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Routing\LocalRedirectResponse;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

/**
 * Retires dead pagination after routing and access checks, before rendering.
 *
 * Crawlers append ?page=N to canonical URLs. Each variant is a new cache key,
 * so it bypasses the CDN and renders the full page at origin. These redirects
 * collapse the variants onto the canonical URL, and are themselves cached by
 * the CDN for the shared lifetime.
 */
final class PaginationRedirectSubscriber implements EventSubscriberInterface {

  /**
   * Seconds Drupal's internal page cache may keep one of these redirects.
   *
   * Crawlers request mostly unique ?page= URLs. Core sends these redirects with
   * an Expires date in the past, which the page cache reads as "permanent", so
   * it would hold one entry per URL forever and push useful pages out. The CDN,
   * not the page cache, holds them for the shared lifetime.
   */
  private const PAGE_CACHE_TTL = 3600;

  /**
   * Bundles whose ?page= value never changes the page, and is only redirected.
   *
   * The shared article_footer display (article, in_the_news, event, honoree) is
   * an unpaginated selection, and the other bundles have no pager or only
   * AJAX infinite-scroll views. For those, ?page= on the page URL is just the
   * no-JavaScript fallback of a "load more" link; JavaScript loads more items
   * from /views/ajax. PaginationRedirectTest fails if a covered page gains a
   * true pager.
   */
  public const COVERED_BUNDLES = [
    'article',
    'in_the_news',
    'event',
    'honoree',
    'bill',
    'resolution',
    'meeting',
    'public_hearing',
    'session',
  ];

  /**
   * Route of the legacy promoted-content listing at /node.
   */
  private const FRONTPAGE_LISTING_ROUTE = 'view.frontpage.page_1';

  /**
   * Constructs the pagination redirect subscriber.
   */
  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected TimeInterface $time,
    protected LoggerInterface $logger,
  ) {}

  /**
   * Redirects dead pagination on the listing and detail routes covered here.
   */
  public function onRequest(RequestEvent $event): void {
    $request = $event->getRequest();
    // Exit early unless this is a safe request.
    if (!$event->isMainRequest() || !in_array($request->getMethod(), ['GET', 'HEAD'], TRUE)) {
      return;
    }

    $route = $request->attributes->get('_route');
    if ($route === self::FRONTPAGE_LISTING_ROUTE) {
      $this->redirectFrontpageListing($event);
    }
    elseif ($route === 'entity.node.canonical' && $request->query->has('page')) {
      $this->redirectNodeDetail($event);
    }
  }

  /**
   * Sends the unused /node listing, and every page of it, to the homepage.
   */
  private function redirectFrontpageListing(RequestEvent $event): void {
    $url = Url::fromRoute('<front>')->toString(TRUE);
    $metadata = (new CacheableMetadata())
      ->addCacheableDependency($this->configFactory->get('views.view.frontpage'))
      ->addCacheableDependency($url)
      ->addCacheContexts(['url.path']);
    $this->respond($event, $url->getGeneratedUrl(), $metadata);
  }

  /**
   * Redirects a covered node bundle's page parameter to its canonical URL.
   *
   * No access check is needed here: the canonical route requires node.view,
   * which core's router has already enforced at priority 32.
   */
  private function redirectNodeDetail(RequestEvent $event): void {
    $request = $event->getRequest();

    $node = $request->attributes->get('node');
    if (!$node instanceof NodeInterface || !in_array($node->bundle(), self::COVERED_BUNDLES, TRUE)) {
      return;
    }

    // Keep unrelated queries on the canonical URL, without target overrides.
    $query = $request->query->all();
    unset($query['page'], $query['destination']);
    try {
      $url = $node->toUrl('canonical', ['query' => $query, 'absolute' => FALSE])->toString(TRUE);
    }
    catch (InvalidParameterException | MissingMandatoryParametersException | RouteNotFoundException $exception) {
      $this->logger->error('Unable to generate a canonical URL for node @nid: @message', [
        '@nid' => $node->id(),
        '@message' => $exception->getMessage(),
      ]);
      return;
    }

    // Track dependencies and URL variation so cached redirects stay valid.
    $metadata = (new CacheableMetadata())
      ->addCacheableDependency($node)
      ->addCacheableDependency($url)
      ->addCacheContexts(['url.path', 'url.query_args']);
    $this->respond($event, $url->getGeneratedUrl(), $metadata);
  }

  /**
   * Returns a cacheable local 301 instead of rendering the requested page.
   *
   * Core adds the public max-age, and http_cache_control adds the shared
   * s-maxage from its 301 setting.
   */
  private function respond(RequestEvent $event, string $location, CacheableMetadata $metadata): void {
    $request = $event->getRequest();
    $response = new LocalRedirectResponse($location, 301);
    $response->addCacheableDependency($metadata);
    // The page cache reads Expires as the entry's lifetime; see the constant.
    $response->setExpires(new \DateTimeImmutable('@' . ($this->time->getRequestTime() + self::PAGE_CACHE_TTL)));

    // Prevent core's response subscriber from replacing the redirect target.
    $request->query->remove('destination');
    $event->setResponse($response);
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [KernelEvents::REQUEST => ['onRequest', 31]];
  }

}
