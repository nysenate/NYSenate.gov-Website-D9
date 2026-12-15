# The New York State Senate - nysenate.gov
## Package features
### Asset packagist support
The Asset packagist package acts as a bridge between Composer and the popular NPM and Bower repositories, which catalog
thousands of useful front-end and JavaScript packages. This allows developers to easily pull in packages like DropZoneJS
and many others without requiring local Node.js to be installed.

Read more: https://lightning.acquia.com/blog/round-your-front-end-javascript-libraries-composer

### Guardr core security
Guardr is a Drupal distribution with a combination of modules and settings to enhance a Drupal application's security
and availability to meet enterprise security requirements. This project leverages Guardr's package management and
module configuration.

### Sub-profile support
A Drupal core patch has been included to add support for "Sub-profiles".

See: https://www.drupal.org/node/1356276

### Rain base profile features
The [Mediacurrent Rain base install profile](https://bitbucket.org/mediacurrent/mis_rain/) includes many of the most
common packages pre-configured for rapid site development and optional content features.

## Setting up a [DDEV-Local](https://ddev.readthedocs.io/en/stable/) environment

### Clone this repository into the directory of your choice:
- `$ git clone git@bitbucket.org:mediacurrent/nys_nysenate_gov.git`

### Install composer on host machine
If you haven't already, install composer:

- On MacOS ```brew install composer```
- Otherwise, see instructions here https://getcomposer.org/

### Set up Pantheon provider locally
If you haven't already, configure your local DDEV environment with a machine token from Pantheon. This will allow you to pull the database locally with a simple command.

See the [DDEV Pantheon provider documentation](https://ddev.readthedocs.io/en/latest/users/providers/pantheon/#pantheon-quickstart) for instructions.

### Build & start the local environment

- Switch to the repository path: `$ cd nys_nysenate_gov`
- Switch to the “develop” branch: `$ git checkout develop`
- Install composer dependencies: `$ composer install`
- Connect ddev to Pantheon: `$ ddev auth ssh`
- Duplicate the local settings file: `cp web/sites/example.settings.local.php web/sites/default/settings.local.php`
  - This makes the file available for making changes locally, should they be needed.
- Start the environment: `$ ddev start`
- Download a database backup from the production/live environment:
  `$ ddev pull pantheon --skip-files`
- Confirm that the site is loaded properly: `$ ddev drush st`
  - If this does not indicate a working site, proceed to the troubleshooting section.

Confirm you can browse to [https://nysenate.ddev.site](https://nysenate.ddev.site).

### Troubleshooting
* Ensure ddev has started without errors. Correct errors before proceeding.

## Initial Configuration

## Logging In
* Use `ddev drush uli` to login to your local installation.

## Development Settings
* The settings.local.php file contains settings for customizing the development environment.  This disables Drupal's built in caching and additionally activates sites/development.services.yml for further customizing the development environment.

# Development Workflow

* [Use Composer](https://www.drupal.org/docs/develop/using-composer/using-composer-to-manage-drupal-site-dependencies#managing-contributed) to add 3rd party dependencies and patches.
* Write custom modules, themes etc. to the ./web/ directory.
* Run `ddev drush cex` to export Drupal configuration to the profile/profilename/config/sync folder.
* Make sure to run `ddev composer install` and then `ddev drush deploy` after pulling the latest from the `develop` branch. This will install the latest PHP dependencies and update/import the latest config into your database.

## Adding or updating Composer patches

Patch definitions live under `extra.patches` in `composer.json`, grouped by Composer package.
Choose a source based on its stability:

* **Use a URL** for a version-specific community patch file, such as a patch attached to a
  Drupal.org issue. Refer to the issue and patch version in the description. The lockfile
  detects changed contents, but cannot keep a removed or changed URL available.
* **Save a local patch** in `patches/` for a custom or adapted fix, or for a mutable source
  such as a merge request's generated `.patch` or `.diff`. For a community snapshot, include
  the upstream issue or merge request URL in the description; label custom adaptations as such.
  Check upstream when updating the package so obsolete patches can be removed.

For example, to download a community snapshot from the repository root, replace the
placeholders below with the upstream URL and a descriptive, new filename:

```sh
curl --fail --location 'https://git.drupalcode.org/project/PROJECT/-/merge_requests/NUMBER.patch' \
  --output patches/PROJECT-ISSUE.patch
```

Review the patch and its source before adding it. If replacing a locked snapshot, compare its
SHA-256 against the existing entry in `patches.lock.json` before accepting a change:

```sh
shasum -a 256 patches/PROJECT-ISSUE.patch
```

Add either a URL or a local path to the appropriate package's existing definitions, for example:

```json
"drupal/inline_entity_form": {
    "3099844 - Required fields make an optional IEF required": "https://www.drupal.org/files/issues/2024-02-01/inline_entity_form-required_fields_optional_ief-3099844-35.patch"
},
"drupal/flag": {
    "3336839 - FlagCountManager null error (community snapshot: https://git.drupalcode.org/project/flag/-/merge_requests/186)": "patches/flag-3336839.patch"
}
```

Composer Patches records patch contents' checksums in `patches.lock.json`. After adding or
updating a definition or local patch file, run:

```sh
ddev composer patches-relock
ddev composer patches-repatch
ddev composer update --lock
```

**Warning:** `patches-repatch` replaces installed patched dependencies, discarding any local
changes inside them. Review the patch and lockfile diffs, test the affected functionality,
and include the related patch definitions, local files, and updated lockfiles in the same change.
Do not regenerate checksums just to bypass an unexpected patch integrity failure.
Investigate checksum changes before accepting them. `composer update --lock` can fail if
the current dependency constraints no longer resolve; do not silently upgrade packages to
work around that failure.

Normal `composer install` uses the existing patch lockfile without refreshing it. After
pulling someone else's patch changes, use `ddev composer patches-repatch` to apply them
to an existing installation; a fresh installation only needs `ddev composer install`.

## Additional Links
* [Project Drupal Theme Guide](https://bitbucket.org/mediacurrent/nys_nysenate_gov.git/src/HEAD/web/themes/custom/project_theme/README.md?fileviewer=file-view-default)
* [DDEV-Local Documentation](https://ddev.readthedocs.io/en/stable/)
* This repository created from [Composer template for Drupal projects](https://github.com/drupal-composer/drupal-project/blob/9.x/README.md) which has some addition information on usage.
* [Using Composer](https://www.drupal.org/docs/develop/using-composer) with Drupal.

## Re-index Search API
* Due to the amount of content, there are some tips on how to get the site to re-index without timing out:
* If you have changes to search API configuration run `drush search-api-reset-tracker`
* Check `admin/config/search/search-api/index/core_search` to make sure that the tracking info has been reset if
not, click the button that says "track info" - you may need to do this a couple times to run all the way through.
* Run `drush sapi-i` to re-index and watch for any errors.
* If the re-index times out you can pick it back up where it left off by running `drush sapi-i` again.

## GitHub Actions
For same-repository branches named `feature/JIRA-1234`, upon creating a pull request,
the [PR workflow](.github/workflows/pantheon-deploy-multidev.yml) uses Pantheon's Push to Pantheon Action to create or update
`pr-<number>`. Integrated Composer and Frontend Asset Builds are configured in [pantheon.yml](pantheon.yml);
Pantheon installs PHP dependencies and builds `nysenate_theme` and `nys` with Node 22.
New Multidevs clone only the database from `PANTHEON_MULTIDEV_CLONE_ENV` (`--no-files`).
The Action handles creation and Git deployment with `skip_build_tools: true` and `clone_files: false`;
this remains a GitHub Actions workflow, not the Pantheon GitHub Application integration.
Existing Multidevs must be in Git connection mode; review/preserve any SFTP code changes before switching modes.
Stage File Proxy continues to supply public files on demand; only `private_settings.php` is copied from that same
source over SFTP after the push. Subsequent pushes reuse the database and refresh that one settings file.
Before cache and accessibility tests run, CI checks the remote Git revision and requires a successful
`Sync code on <environment>` workflow for that commit. Changed pushes require a workflow started after the
pre-push check; unchanged reruns reuse the latest matching workflow. Terminus can stop looking after about
50 seconds if the workflow has not appeared, even though its completion timeout is 20 minutes. Missing,
unrelated or failed workflows fail the job. In particular, if a new Multidev is created at the desired
revision without a separate code sync, verification fails closed; inspect Pantheon's logs before proceeding.
Other actors pushing to the same Pantheon branch outside these GitHub concurrency groups can still race CI.

The PR tests check out the same merge revision as the deployment. They execute repository code with Pantheon
credentials and the test user agent, so only trusted same-repository branches are eligible; fork PRs are skipped.
The vendor action marks its GitHub deployment successful immediately after its push, before these additional
checks and the settings copy. Use the complete GitHub workflow result, not that early deployment indicator.

Additional workflows manage deployment, refreshes, cleanup, and visual testing:

* [Manual Dev deployment](.github/workflows/pantheon-deploy-dev-manual.yml) pushes `main` source to Pantheon Dev with
  Push to Pantheon, then verifies `master` and waits for commit-specific build success. It does not clone content
  or replace Dev's private settings.
* [Dev refresh](.github/workflows/pantheon-refresh-dev.yml) runs at 06:00 UTC daily and can also be dispatched
  manually. It clones only Live's database, rebuilds caches, and truncates `accum%`, `watchdog%`, and `migrate%` tables
  through remote Drush. It shares a concurrency group with Dev deployment so they cannot overlap.
* [Training refresh](.github/workflows/pantheon-refresh-multidev.yml) replaces training code with an exact copy
  of **Dev**, not Live, discarding training-only commits. After verifying the revision and successful Pantheon build,
  it clones only Live's database. Existing training files and private configuration remain in place.
* [PR cleanup](.github/workflows/pantheon-multidev-cleanup.yml) uses Terminus to delete only the closed PR's Multidev
  and Git branch. An absent environment is a logged no-op; API/deletion failures fail the job.

Workflows use Pantheon's pinned Terminus action to install Terminus 4.3.5, then verify its SHA-256 before
authentication. Update the version and checksum together. Direct actions are pinned to commits; the vendor
Push Action has its own transitive action references, which are not pinned by this repository.
Pantheon Git/SFTP host-key checking remains disabled by the vendor action and the existing SSH configuration:
SSH server identity is not verified, exposing these connections to interception. Pantheon container keys can
change; obtain fingerprints through an independently authenticated Pantheon channel and establish a rotation
process before enforcing pinned host keys. `ssh-keyscan` alone is not authentication.

Pantheon manages Composer scripts and dependency selection: Dev/Multidev include development dependencies;
[Test/Live exclude them](https://docs.pantheon.io/guides/integrated-composer/dependencies).
Production uses the approved Pantheon promotion process; none of these workflows deploys Test or Live.
