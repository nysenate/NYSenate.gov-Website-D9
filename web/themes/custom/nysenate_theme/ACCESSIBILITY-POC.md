# Screen reader accessibility POC: public hearing full page

Branch: `feature/nys-19418--screen-readers`
Committed in `8fe4403bd` ("POC using public hearing template, for improved usability for screen readers"). Not pushed or merged as of 2026-11-22.

## Goal and scope

Make one template meet WCAG 2.1 AA and work well with a screen reader, as a proof of concept. That template is the public hearing full page (`node--public-hearing--full.html.twig`). Then apply the same approach to the other templates.

- The team knows other templates have the same problems. They are out of scope for the POC; they're listed below so the migration can be planned.
- Don't touch the body field content (editor-entered HTML).
- The work was tested by hand with VoiceOver in Safari on macOS. The fixes for what that testing found are below, under "VoiceOver findings and fixes".

## Approach

1. Fix the template markup directly: heading order, labels, reading order, link text.
2. Where markup repeats across templates, put it in a small reusable component with a clear set of variables. Two so far: `associated-topics` (new) and `file-uploads` (rewritten, still backward compatible).
3. Keep preprocess to building small, plain data arrays (label/url pairs, file info) with access checks and cacheability. No rendering logic in PHP.
4. Use CSS grid to place things visually without changing DOM order, so screen reader order matches the logical order.

## Files changed

| File | What changed |
|---|---|
| `src/templates/content/node--public-hearing--full.html.twig` | Rewritten for a11y (details below) |
| `nysenate_theme.theme` | Preprocess for public hearing, plus new helper functions |
| `src/patterns/components/associated-topics/associated-topics.twig` (+ `.json`) | New component |
| `src/patterns/components/file-uploads/file-uploads.twig` / `.scss` | New `files` list mode, optional heading |
| `src/patterns/components/add-to-calendar/add-to-calendar.twig` / `.es6.js` | Removed invalid `aria-expanded` on the `ul`; removed a stray `</button>` |
| `src/patterns/components/session/session.scss` | Grid layout for H1-first, anchor scroll offsets, video status link styles |
| `src/patterns/global/base/_base.scss` | Associated-topics heading styles |

Build: `nvm use && npm run compile` for SCSS/JS (`dist/` is gitignored). New component Twig files need `ddev drush cr` once, because the Components module caches template discovery. Edits to existing Twig files need nothing.

## Public hearing template: what changed and why

Final DOM order on the page:

1. Live video, if streaming (`#hearing-live-video`, `tabindex="-1"`)
2. Live / off-the-floor flags
3. **H1 title**
4. Date
5. Location link, location text, time range, video status link
6. Add to calendar
7. Submit testimony (H2) + button or closed message, then body, chapters
8. Related issues (H2), Committees (H2)
9. Hearing video (`#hearing-video`, `tabindex="-1"`, with a visually hidden H2 "Hearing video")
10. Transcript (H2)
11. Testimony and documents (H2, list of files)
12. Social buttons, past meetings view, news view, promo banner

### H1 first, date after it (reading order)
- **Problem:** the big date box came before the H1 in the DOM. VoiceOver read down the date column, then jumped back up to the title.
- **Fix:** the H1 is now first in the DOM. `.c-meeting-detail--title-first` (`session.scss`) uses CSS grid to keep the old look: the date sits above the title on phones and in its own left column from `$bp-sm`, with `align-self: start`. Grid tracks use `minmax(0, 1fr)`, and the title keeps `max-width: 625px`.

### Date
- The visible day / month / year boxes are `aria-hidden="true"`. A visually hidden span reads "Date: November 20, 2026" (`date_value.date_full`, format `F j, Y`).
- **Plain spans, not `<time>`.** VoiceOver in Safari read the date (and the time) twice when they were wrapped in `<time>`.

### Time and video status
- The time is in its own span with a visually hidden "Time: " label: "Time: 10:00 AM to 2:00 PM". The "to …" part is skipped when start equals end.
- The video status used to be plain text run into the time. It's now separate, after a decorative YouTube icon (`aria-hidden`).
- `nysenate_theme_video_status_link()` turns the status into a link when there's a video on the page to jump to:
  - `archived_video` with a `field_yt` value → link "Watch the archived video" to `#hearing-video`; otherwise plain "Archived video".
  - `streaming_live_now` / `streaming_redirect` with an embed → link "Watch the live video" to `#hearing-live-video`; otherwise plain "Streaming live now".
  - `will_stream_live` → plain "Will stream live".

### Anchor targets move focus
- **Problem:** "Watch the archived video" scrolled, but VoiceOver focus stayed put (or went to the attachments). Safari doesn't move focus to an in-page anchor target unless the target is focusable.
- **Fix:** `tabindex="-1"` on `#hearing-video` and `#hearing-live-video`, plus `scroll-margin-top` (140px, 160px from `$bp-sm`) so the sticky header doesn't cover the target.

### Location
- When there's a map location and an organization name, it's a link: `https://maps.google.com/?q=…` (was `http`), `target="_blank" rel="noopener"`. The link text is "Location: <org> (opens in a new tab)", with the prefix and suffix visually hidden. The `title` attribute and `|raw` are gone.
- Without a link, the plain location paragraph gets the hidden "Location: " label.
- The map pin icon has empty alt text in CSS (`content: '\32' / ''`), so VoiceOver doesn't read the icon-font character.

### Submit testimony
- Shows only when `field_public_testimony_form` (webform reference, "Webform URL" formatter) has a value the user can access: an H2 "Submit testimony", then a button "Request to testify or submit written testimony".
- **URL:** the template reads `content.field_public_testimony_form[0]['#plain_text']` and does not render the field. Rendering it through `field.html.twig` put the Twig debug comments and wrapper whitespace into the `href` (`|striptags` didn't clean it reliably). The formatter's string keeps its `?source_entity_type=node&source_entity_id=…` query, which ties each submission to its hearing.
- **Open or closed per hearing:** one webform (`public_hearing_testimony`) is shared by all hearings, so the webform entity's `isOpen()` isn't enough. `nysenate_theme_webform_field_state()` follows the webform module's rules:
  - A webform entity that is closed, archived or outside its own schedule is closed on every hearing. The field item override applies only while the entity is open.
  - Item status `closed` → closed. `scheduled` → open only between its open and close dates (either date can be empty). `open` or empty → the entity decides.
- **When closed,** the H2 stays and the button is replaced by "Testimony submissions for this hearing are closed." When the item's close date has passed, the message adds "Submissions closed on November 20, 2026, 5:00 PM." A close date that's still in the future (form not open yet) isn't shown, because "closed on <a later date>" would be misleading.
- **Cache:** the helper adds the webform's cache tags, plus a max-age that runs out at the next future open or close date (item or entity schedule). The render cache and Dynamic Page Cache drop the page at that moment, and so does the Pantheon edge, via `cache_control_override`, capped at 300 s. **The core Page Cache for anonymous users ignores max-age** (it only honors cache tags and the `Expires` header, see drupal.org #2352009), so anonymous users can still see the old state until something invalidates the node or webform tags. See open items.

### Related issues and committees
- These use the new `associated-topics` component, each with an H2 ("Related issues", "Committees") and a list of links.
- Each link has a visually hidden prefix ("Issue: Crime", "Committee: Codes") so it makes sense out of context in the VoiceOver links rotor.
- The old first issues block was dead code copied from the event template. It used `field_issues` / `field_majority_issue_tag` variables that are never set for hearings, so it was removed.
- Data comes from `nysenate_theme_associated_topic_links()`, which checks field access and entity access. A majority-issue tag stays hidden from anonymous users when field access hides it.

### Video iframe titles
- **Problem:** VoiceOver listed the embed as an untitled frame and seemed to jump to a "location iframe". The only iframes on the page are the oEmbed ones: Drupal's `/media/oembed` proxy iframe and the YouTube iframe nested inside it. There's no map iframe. The best guess, not verified, is that VoiceOver attached the "Location:" link's text to the frame.
- **Fix:** preprocess sets `#nys_iframe_title` on each `field_yt` item ("Video: <hearing title>"). `nysenate_theme_preprocess_media()` copies it to the oEmbed iframe's `title` attribute. The render cache keys on those items are unset so the per-node title isn't cached and shared across hearings.
- The visually hidden H2 "Hearing video" makes the video reachable from the headings rotor.

### Transcript and attachments
- The transcript heading is an H2.
- Attachments use `file-uploads` in its new `files` mode under an H2 "Testimony and documents", rendered as a `<ul>` with one link per file: "Hearing agenda (PDF, 240 KB)".
  - Link text is the file's description, or else the filename without the extension and with underscores turned into spaces.
  - Type is the uppercase extension. Size comes from `nysenate_theme_format_file_size()` ("N KB" / "N.N MB").
  - Data comes from `nysenate_theme_file_links()`, with media access checks. The source field is read from the media source configuration.

### `role="list"` on styled lists
- **Problem:** VoiceOver didn't announce "list, 3 items". Safari (WebKit) drops list semantics from a `<ul>` styled with `list-style: none`.
- **Fix:** `role="list"` on the `ul` in `associated-topics` and `file-uploads`. Add-to-calendar already had it. Both components have a comment explaining this, so nobody removes it as redundant.

### Add to calendar
- The `ul` had `aria-expanded` (not valid there; it belongs on the button) and a stray closing `</button>`. Both were removed, and so was the JS that toggled `aria-expanded` on the `ul`. Escape already closes the menu and returns focus to the button.
- The calendar description is built by `nysenate_theme_calendar_description()`:
  - Plain-text body summary + blank line + link line, or just the link line when there's no summary.
  - Link line: "Details, testimony and live video: <URL>" for public hearings, "Details and live video: <URL>" for other types.
  - `nysenate_theme_plain_text()` strips tags, decodes entities, collapses whitespace and removes the stray space before punctuation that inline tags leave behind.
  - Checked in the Google link and the `.ics` download. The ICS escapes the line break as `\n`, and Apple Calendar and Outlook show it as a real line break. Long ICS lines aren't folded, which clients tolerate.

### Cacheability
Preprocess collects `CacheableMetadata` from every entity and access result it uses (issues, committees, media, files, the testimony webform). That includes the testimony max-age. It applies the metadata to an empty render array, `cache_metadata` (renamed from `associated_topics_cache`), which the template prints so the metadata bubbles up to the node and the page.

## Reusable components

### `associated-topics`
`@nysenate_theme/associated-topics/associated-topics.twig`

| Variable | Notes |
|---|---|
| `label` | Heading text, e.g. `'Related issues'\|t` |
| `heading_level` | 2–6, default 2 |
| `label_hidden` | TRUE: heading stays for screen readers but is visually hidden (for places that show no label today) |
| `items` | `[{ label, url }]`, built with `nysenate_theme_associated_topic_links()` |
| `item_prefix` | Visually hidden text before each link, e.g. `'Issue:'\|t` |
| `modifier` | Extra classes on the section |

Design decisions:
- `<section>` is **deliberately unnamed**: no `aria-label`, no `aria-labelledby`, no id. A named section becomes a region landmark, and several of them on a page clutter the landmarks rotor. The heading is enough for navigation.
- `role="list"` on the `ul` (see above).

### `file-uploads`
`@nysenate_theme/file-uploads/file-uploads.twig`
- **New:** `heading`, `heading_level`, and `files` (`[{ url, label, type, size }]`, built with `nysenate_theme_file_links()`), rendered as `<ul role="list">`.
- **Legacy:** with no `files`, it still renders `attachment` the old way. The unclosed `<span>` is fixed, and the PDF icon now has `alt=""` and no `title`.
- Still on the legacy path: event, in-the-news, honoree, student-program, article, `block-content--file-uploads`.

## New PHP helpers (`nysenate_theme.theme`)

| Function | Purpose |
|---|---|
| `nysenate_theme_video_status_link($status, $content)` | Status text + optional anchor |
| `nysenate_theme_associated_topic_links($entity, $field_names, $cacheability)` | Access-checked `[label, url]` list from term/node reference fields |
| `nysenate_theme_file_links($entity, $field_name, $cacheability)` | Access-checked file info list from a media reference field |
| `nysenate_theme_format_file_size($bytes)` | "240 KB" / "1.2 MB" |
| `nysenate_theme_webform_field_state($entity, $field_name, $cacheability)` | Whether a webform reference field item takes submissions now (`is_open`, `close_date`), using the per-item status/open/close override; adds webform cache tags and a max-age up to the next open/close time |
| `nysenate_theme_calendar_description($node)` | Calendar description text |
| `nysenate_theme_plain_text($html)` | HTML → clean plain text |

`nysenate_theme_preprocess_node__public_hearing()` wires these up and adds `date_full`, `start_time` and `end_time` to `date_value`.

## VoiceOver findings and fixes (testing log)

| Finding | Fix |
|---|---|
| Date column read before the H1, then jumped back up | H1 first in DOM, CSS grid for the visual layout |
| Date and time each read twice | Spans instead of `<time>`; visible date boxes `aria-hidden` |
| "Watch the archived video" landed on the attachments | `tabindex="-1"` on the target + `scroll-margin-top` |
| Video never reached; "location iframe" announced | `title="Video: …"` on the oEmbed iframe; hidden H2 "Hearing video" |
| Attachments not a list, no heading, broken span | `file-uploads` `files` mode, H2, `ul` |
| Lists not announced as lists | `role="list"` |

## Known open items (not done)

- `committee_meetings` view headers ("Past … committee events", "… committee news") are H3s set in Views config. They should be H2 (Views UI change).
- The site header has "Search" H2s before the page H1.
- Social share buttons open in a new tab (`target="_blank"`) with no warning.
- Past-meetings view rows have `title` attributes and `target="_blank"`.
- The attachment file URI path (`public://admin/structure/media/manage/filefile/...`) looks misconfigured in the media type's file directory setting.
- The video status link is styled like the old plain text (inherits color, underline only on hover/focus). Check WCAG 1.4.1 (use of color): it may need a permanent underline.
- The CSS alt-text syntax (`content: 'x' / ''`) needs Safari 17.4+. Older browsers fall back to the first `content` declaration and may read the icon character.
- Not verified: whether the "location iframe" announcement is fully gone. Re-test with VoiceOver.
- **Anonymous Page Cache vs. the testimony close date.** Core Page Cache ignores max-age, so anonymous users may keep seeing the testimony button after the close date until the node or webform cache tags are invalidated. Options (not decided): (a) call the `page_cache_kill_switch` service from the hearing preprocess only while an open/close date is still ahead (narrow; those pages are still cached at the edge for up to 300 s), or (b) a site-wide response subscriber that sets `Expires` from the bubbled max-age so Page Cache respects it everywhere (what drupal.org #2352009 proposes; wider effect).
- The testimony closed message has a class (`c-meeting-detail--testimony-closed`) but no styles yet.

## Migration plan for other templates (not started)

Same markup patterns, roughly in order of overlap with this POC:

1. **Meeting** and **session** full templates, and the `committee_meetings` past view rows: same date box, location, time, video status and issues/committees blocks. These have the most overlap.
2. **Event**: same issues block (the dead-code block came from here), plus `file-uploads` legacy.
3. **Article**, **in-the-news**, **honoree**, **student-program**, `block-content--file-uploads`: move to `file-uploads` `files` mode and `associated-topics`.

For each template: H1 first, hidden labels, `<time>` → spans, `associated-topics` for issues/committees, `file-uploads` `files` mode, iframe titles, anchors with `tabindex="-1"`, and no `|raw`/`title`.

## How to test

1. `ddev drush cr` (only if new component files were added), then `nvm use && npm run compile` if SCSS/JS changed.
2. Open a public hearing with an archived video, attachments, issues and committees. Also test one that's streaming or will stream.
3. VoiceOver (Cmd+F5) in Safari:
   - Headings rotor (VO+U): H1, then H2s for Related issues, Committees, Hearing video, Transcript, Testimony and documents.
   - Read from the top (VO+A): title → date (once) → location → time (once) → video status.
   - Activate "Watch the archived video": focus should land on the video section.
   - Lists announce "list, N items".
   - Links rotor: "Issue: …", "Committee: …", "Location: … (opens in a new tab)", files with type and size.
   - Headings rotor also has the H2 "Submit testimony" (only on hearings with a testimony form).
4. Testimony form: on a hearing with `field_public_testimony_form`, try each field status: Open (button), Closed (message), Scheduled with a past close date (message + date), Scheduled not yet open (message, no date). With Twig debug on, check that the button `href` is a clean `/webform/…?source_entity_type=node&source_entity_id=…` URL.
   - The frame is announced as "Video: <title>".
5. Add to calendar: open with Enter, close with Escape (focus returns to the button). Check the Google and `.ics` descriptions.
