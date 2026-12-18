# Smart Paths

Smart Paths builds nested URL aliases from parent content references, for
example `/services/consulting/enterprise`. Each node can point to a parent
node, and the module turns that chain into a Pathauto alias. When a parent is
renamed or moved, its descendants' aliases are updated too.

It can also add a prefix to aliases by workflow state, so an archived page
moves from `/services` to `/archived/services`.

For a full description of the module, visit the
[project page](https://github.com/SplashFrog/leap-drupal-smartpaths).

To submit bug reports and feature suggestions, or to track changes, visit the
[issue queue](https://github.com/SplashFrog/leap-drupal-smartpaths/issues).


## Table of contents

- Requirements
- Installation
- Configuration
- How it works
- Developer API
- Upgrading from 1.x
- Development and tests
- Maintainers


## Requirements

- Drupal core `^11.3 || ^12` and PHP 8.3 or later
- [Pathauto](https://www.drupal.org/project/pathauto) (`^1.12`)
- [Token](https://www.drupal.org/project/token) (`^1.11`)
- Views (Drupal core)
- Content Moderation (Drupal core) is optional. Without it, prefixes and
  opt-outs use the published and unpublished status.


## Installation

Install as you would normally install a contributed Drupal module. For further
information, see
[Installing Drupal Modules](https://www.drupal.org/docs/extending-drupal/installing-drupal-modules).

```bash
composer require splashfrog/leap_smartpaths
drush en leap_smartpaths
```

The module adds `parent_path` to Pathauto's safe tokens when it is installed,
so the slashes in `[node:parent_path]` are kept.

Then apply the bundled recipe. It adds the `field_parent_content` and
`field_optional_path` fields to the Basic page and Landing page content types,
plus a `smart_paths` Pathauto pattern:

```bash
drush recipe modules/contrib/leap_smartpaths/recipes/leap_smartpaths
```

If you use Leap Starter, apply its `leap_content` recipe first.


## Configuration

1. Go to Administration » Configuration » Search and metadata » Smart Paths
   (`/admin/config/search/leap-smartpaths`).
2. For each workflow state, choose:
   - **Opt-out:** content in this state is not updated when its parent moves,
     and does not update its children when it moves.
   - **URL prefix:** a slug added to the start of the alias, such as
     `archived`. Use lowercase letters, numbers and hyphens only.
3. Save the configuration.

The "Administer Smart Paths" permission controls access to this page.


## How it works

### Tokens

- `[node:parent_path]`: walks up the `field_parent_content` chain and builds
  the URL prefix, for example `services/consulting`. Bubbles cache tags for
  the node and every traversed ancestor node.
- `[node:optional_title]`: uses `field_optional_path` when it is set, otherwise
  the node title. Editors can keep a long page title and a short URL slug.

A typical Pathauto pattern is `/[node:parent_path]/[node:optional_title]`.

### Cascading updates

When a parent node's alias changes, the module finds all of its descendants.
Up to 100 descendants are updated during the save. Larger sets are handed to
the Batch API in chunks of 50, with a progress bar. Descendants with Pathauto
turned off, or in an opted-out state, are skipped.

### State prefixes

When content is saved, the module removes any configured prefix from the start
of the alias, then adds the prefix for the content's current state. Moving
between states never stacks prefixes such as `/archived/trashbin/...`. This
works for any content entity with a path field (including nodes, taxonomy
terms and Canvas pages), for both Pathauto and manual aliases.


## Developer API

The `leap_smartpaths.logic` service exposes the URL logic:

```php
/** @var \Drupal\leap_smartpaths\SmartPathsService $smart_paths */
$smart_paths = \Drupal::service('leap_smartpaths.logic');

// Apply the configured state prefix to an alias.
$alias = $smart_paths->applyStatePrefix('/my-alias', $entity);
```


## Upgrading from 1.x

Configuration keys (`leap_smartpaths.settings`), field names
(`field_parent_content`, `field_optional_path`), routes, permissions
(`administer leap smartpaths`) and the `leap_smartpaths.logic` service ID are
unchanged.

Breaking changes in 2.0.0:

- **OOP hooks:** procedural hooks in `leap_smartpaths.module` moved to
  `#[Hook]` classes under `src/Hook/` (`HelpHooks`, `TokenHooks`,
  `EntityHooks`) with `leap_smartpaths.skip_procedural_hook_scan: true`.
  Rebuild caches (`drush cr`) after upgrading; custom code must not call
  `leap_smartpaths_*()` hook functions directly.
- **Drupal compatibility:** `drupal/core` requirement updated to
  `^11.3 || ^12`.

Notable fixes in 2.0.0:

- Non-node content entities whose Pathauto data key or canonical path differs
  from the provider module or entity type ID (such as `taxonomy_term` and
  Canvas's `canvas_page`) now receive state prefixes and canonical-path
  uniquification.
- `[node:parent_path]` and `[node:optional_title]` bubble cache tags for the
  node and all traversed ancestor nodes.
- Removed unused `simple_sitemap` and `metatag` display extenders from the
  bundled `content_reference` recipe view so the recipe applies without those
  modules.


## Development and tests

Place a git clone of this repository at `web/modules/contrib/leap_smartpaths`
in a Drupal site with `drupal/core-dev` installed, then run the checks from
the project root:

### Kernel tests

```bash
SIMPLETEST_DB=mysql://db:db@db/db SIMPLETEST_BASE_URL=http://localhost \
  vendor/bin/phpunit -c web/core/phpunit.xml.dist \
  web/modules/contrib/leap_smartpaths/tests
```

### PHPStan

```bash
vendor/bin/phpstan analyse \
  -c web/modules/contrib/leap_smartpaths/phpstan.neon.dist
```

### PHPCS

```bash
vendor/bin/phpcs \
  --standard=web/modules/contrib/leap_smartpaths/phpcs.xml.dist \
  web/modules/contrib/leap_smartpaths
```


## Maintainers

- Michael Palmer, [Splash Frog](https://splashfrog.io)
