# Accessibility TO DO

Possible next steps. **Nothing here has been applied.** Related: `ACCESSIBILITY-POC.md`.

## Honeypot (reviewed 2026-11-24, Honeypot 2.2.2)

### Background

- The field is hidden with an inline `display: none !important` on its wrapper, so screen readers and Tab skip it. No fix needed there.
- **Logged-in users skip Honeypot entirely.** The `authenticated` role has `bypass honeypot protection`, so every change below affects anonymous visitors only.
- Webforms get the honeypot field (global webform setting) but no time limit. Forms enabled in Honeypot's own settings get both.

### Proposed changes

| # | Change | Forms affected |
|---|---|---|
| 1 | `element_name`: `middle_name` → `url` | All webforms (663 locally, including `senator_contact_webform`), `/contact/summer_reading`, `/user/password`, and `/user/register` once #2 is done |
| 2 | Add `nys_registration_register_form` | `/user/register` only. `/admin/people/create` shares the form ID, but logged-in users bypass Honeypot |
| 3 | `time_limit`: 7 → 5 | `/user/password`, `/contact/summer_reading`, and `/user/register` once #2 is done. No webforms |
| 4a | Override the "refresh the page" message | Same forms as #1 |
| 4b | Override the "wait @limit seconds" message | Same forms as #3 |

`contact_message_personal_form` is enabled too, but neither the anonymous nor the authenticated role has `access user contact forms`. `user_register_form` is enabled, but `/user/register` doesn't use that form ID; it can stay.

### Diff

```diff
--- a/config/sync/honeypot.settings.yml
+++ b/config/sync/honeypot.settings.yml
@@ -8,8 +8,8 @@
   - views_exposed_form
   - honeypot_settings_form
 log: false
-element_name: middle_name
-time_limit: 7
+element_name: url
+time_limit: 5
 expire: 300
 form_settings:
   user_register_form: true
@@ -39,3 +39,4 @@
   node_video_form: false
   node_webform_form: false
   comment_default_comment_form: false
+  nys_registration_register_form: true
--- a/web/sites/default/settings.php
+++ b/web/sites/default/settings.php
@@ -973,7 +973,9 @@
   include __DIR__ . '/settings.ddev.redis.php';
 }
 
-// Override the VBO Export message for better A11y.
+// Override the VBO Export and Honeypot messages for better A11y.
 $settings['locale_custom_strings_en'][''] = [
   'Export file created, <a href=":url" target="_blank">Click here</a> to download.' => 'Export file created. <a href=":url" target="_blank">Download the CSV file</a>.',
+  'There was a problem with your form submission. Please refresh the page and try again.' => "We couldn't submit this form. If you use a form-filling tool, turn it off for this page and try again, or contact us at [contact].",
+  'There was a problem with your form submission. Please wait @limit seconds and try again.' => "We couldn't submit this form. If you use a form-filling tool, turn it off for this page and try again, or contact us at [contact].",
 ];
```

### Before applying

- **Replace `[contact]`** with a real email or phone number. Otherwise it displays literally.
- **4b removes the wait time.** Someone rejected for being too fast isn't told to wait, and the wait grows with each failure. At a 5-second base it's about 6, 11, 24, 58, 152, then 300 seconds. Consider keeping it: "We couldn't submit this form. Please wait @limit seconds and try again. If you use a form-filling tool, turn it off for this page, or contact us at [contact]."
- **#2 is lost if anyone saves the Honeypot settings page.** The page replaces all of `form_settings` with its own checkboxes, and this form ID isn't one of them. A form alter in `nys_registration` that calls the `honeypot` service's `addFormProtection()` would survive that.
- **#2 needs a full registration test** (steps 1 to 3, Back, and a validation error), because Honeypot runs on each step of this multistep form.
- **#1:** `url` is the module default and is less likely to be autofilled than `middle_name`, but it's also a standard autofill token. No webform has an element with the key `url`. `webform_6526167` has a real `middle_name` element.
- Add the strings to the **existing** `locale_custom_strings_en` array. A second assignment would wipe out the VBO Export override.

### Test steps

As an anonymous visitor: submit a webform, `/contact/summer_reading`, `/user/password` and `/user/register` normally, with a password manager's autofill on, and (time-limited forms) faster than 5 seconds. Check that VoiceOver can reach each error message.

## Public hearing content model (proposal, 2026-11-30)

A major rework of the `public_hearing` content type. Needs approval before any work starts.

### Why

Editors paste the committee, chair, place, time, contacts, the "invitation only" notice, subject and purpose into the body by hand. That text can be wrong or out of date, and it often uses bold text or capitals in place of real headings, so it fails accessibility checks. With fields, the template controls the headings, labels and order. Editors only enter content, and a structure that passes the checks once passes on every hearing.

### Decisions so far

- **Past hearings won't be fixed.** They're expected to move to an archive section. This only applies to new hearings.
- **Joint hearings need a second committee.** `field_committee` currently allows one value, so the second committee only appears in pasted body text.
  - Cardinality is set on the field storage and shared by every content type that uses `field_committee`. Options:
    - raise it for everyone and check the other types' templates and preprocess code
    - Field Config Cardinality (contrib), to limit it per content type
    - a separate "Additional committees" field on public hearings only
- **The committee line is built from the term.** Wording:
  - `standing`: "Senate Standing Committee on {name}"
  - every other type: the term name as it is. Check the task force, commission and subcommittee names first.
  - Types in use: standing 41, inactive 20, taskforce 3, legislative_commissions 2, subcommittee 2, conferences_caucuses 1.
- **The chair and committee contact are copied onto the hearing when it's saved, not read live.**
  - The committee term (`field_chair` → senator term) is the source, but it reflects *today's* chair and directory. A hearing stays live until it's archived.
  - On save, fill the hearing's chair/contact fields from the committee term(s) when they're empty. Editors do nothing, can still correct a value, and the hearing keeps what was true when it was published.
- **Link the chair to the senator's microsite** (`SenatorsHelper::getMicrositeUrl()`, e.g. `/senators/jessica-ramos`), not the senator term URL (`/dashboard/senators/...`).

### Proposed fields

Based on the sections pasted into the body today (e.g. node 12079498):

| Body section today | Field |
|---|---|
| Committee, Chair | `field_committee` (allow 2) + chair, filled from the term on save |
| "ORAL TESTIMONY BY INVITATION ONLY" | Boolean "Invitation only". Also drives the invitation notice in the `hearing_testimony` webform (its TODO #1) |
| Subject, Purpose | Plain text fields |
| Place, Time | Already fields (location, `field_date_range`). Stop pasting them |
| Contact, Media contact | Name, phone and email fields, or a contact paragraph. Contact can be filled from the committee, like the chair |
| Narrative/background | The remaining body, with a restricted text format (headings from H2 or H3, lists, links) |

### Template changes that follow

- Remove the "Committees" `associated-topics` block after Related issues.
- Show the committee line(s) + chair above the body, after the date, location and time. Loop over every committee, so a second one just appears.
- Render each new field under a heading set by the template, not by editors.

### Related: testimony emails

The `hearing_testimony` committee notification can go to the committee contact through a token. Once there's an email field on the committee term (or the copied contact on the hearing):

```
[webform_submission:source-entity:field_committee:0:entity:field_contact_email], [webform_submission:source-entity:field_committee:1:entity:field_contact_email]
```

An empty second token drops out. Put a shared inbox in CC/BCC as a fallback: Webform only skips sending when To, CC and BCC are all empty.

## Open questions

- **Turnstile on webforms.** The repo and local DB show a CAPTCHA element in only `senator_contact_webform` and `stec_cell_survey`, but the team reports Turnstile on all webforms. Not resolved; check live.
- `node_student_submission_container_form` (anonymous) has no honeypot. It can be turned on with a checkbox on the Honeypot settings page.
- Turnstile iframe title, keyboard use and challenge mode: not tested, because CAPTCHA is whitelisted locally. Check on a multidev.
