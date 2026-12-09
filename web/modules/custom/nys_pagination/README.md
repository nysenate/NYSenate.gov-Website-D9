# NYS Pagination

Redirects dead `?page=N` URLs to their canonical URLs.

Crawlers append `?page=N` to canonical URLs. Each variant is a new cache key, so it bypasses the CDN and renders the full page at origin; in December 2026 these were over a third of origin requests. `PaginationRedirectSubscriber` answers them with a 301 to the canonical URL instead.

## Covered routes

- `/node` (the `view.frontpage.page_1` listing, unused) redirects to the homepage, with or without a page.
- `COVERED_BUNDLES` (article, in_the_news, event, honoree, bill, resolution, meeting, public_hearing, session) never change their page for `?page=`, so the parameter only multiplies cache keys.
  - Article, in_the_news, event and honoree share the `senator_microsite_content:article_footer` display, which uses a bounded four-item selection without paging; its newsroom link is unchanged. That display belongs to the senator microsite feature (`nys_senators`); re-enabling a pager there would break the redirect for these bundles, so remove them from `COVERED_BUNDLES` if that happens.
  - The other bundles have no pager, or only infinite-scroll views such as the meeting agenda and the session calendars. JavaScript loads more items from `/views/ajax`, never from the page URL, so a `page` value on the page URL is only the no-JavaScript fallback of a "load more" link. Redirecting it leaves "load more" working and only means that fallback link returns the first page.

## Behavior

The subscriber runs at request priority 31, after access-aware routing (32), which has already enforced `node.view` access on the canonical route, and before Redirect's route normalizer (30). GET/HEAD requests receive a local 301, whether or not the visitor is logged in. Logged-in responses are private to the browser and are never stored in a shared cache. Entity paths go directly to the canonical alias, and other query parameters survive except `destination`, which is dropped to prevent redirect-target overrides. Listings, search, other bundles, denied access and unsafe methods are excluded.

## Caching

The response carries the entity cache tags. Core adds `public, max-age=300` for browsers, and `http_cache_control` adds the CDN `s-maxage` from its `301_max_age` setting (`2592000`, matching `s_maxage`). That setting applies to every cacheable 301 on the site, including the Redirect module's: those carry a `redirect:<id>` cache tag, so editing or deleting a redirect still purges the CDN.

Core sends redirects with an `Expires` date in the past, which the internal page cache treats as permanent, so the subscriber sets `Expires` one hour ahead; otherwise the mostly unique URLs would each hold a never-expiring entry. Do not deny these redirects through a page cache response policy: core uses the same policy to decide whether a response is public, so they would become `private, no-cache`.

## Adding a content type

A new content type is not redirected by default. If `?page=` does not change its canonical page (compare the page with and without `?page=999`, ignoring form tokens and element IDs), add it to `COVERED_BUNDLES`. A bundle with a true pager must not be redirected. `robots-extra.txt` also asks compliant crawlers not to request the redirecting URLs; add a rule there only if its path depth cannot match a real listing.

## Tests

`PaginationRedirectTest` (see `tests/dtt/README.md`) covers the redirects and caching, and fails if a covered page gains a true pager.
