---
name: cooked-build-and-test
description: >-
  How to run the checks for Cooked and Cooked Pro (PHPUnit, PHPStan, PHPCS,
  Playwright) and the asset build (Gulp, SCSS, JS minification). Use when testing
  a change, adding tests, adding CSS/JS files to the build, or setting up the dev
  environment.
---
# Cooked Build & Test

Applies to `wp-content/plugins/cooked/` and `wp-content/plugins/cooked-pro/`. Run scripts from the plugin's root with [Bun](https://bun.sh) (`bun run <script>`). The `ddev phpunit` and `ddev playwright` commands exist only in the Mimis Recipes project and run from its root.

## Checks to run after a PHP change

None of these need WordPress running.

| Check | Cooked | Cooked Pro |
|-------|--------|------------|
| PHPUnit 9.6 | `bun run test:php` | `bun run test:php` |
| PHPStan (level 8, PHP 7.4) | `bun run analyze:php` | `bun run analyze:php` |
| PHPCS | `bun run lint:php` | `bun run lint` |
| PHPCS auto-fix | `bun run lint:php:fix` | `bun run lint-fix` |

PHPUnit through DDEV:

```bash
ddev phpunit                              # Cooked
ddev phpunit cooked --filter MeasurementsTest
ddev phpunit cooked-pro                   # or: ddev phpunit pro
```

- PHPStan has a baseline (`phpstan-baseline.neon`) of existing findings. Fix what your change introduces instead of adding to the baseline.
- PHPCS may insert tabs when auto-fixing. The project uses 4 spaces; convert them back.
- PHPUnit tests are in `tests/phpunit/{Group}/{Name}Test.php`, grouped like `src/`. `tests/phpunit/bootstrap.php` stubs the WordPress functions; add any that are missing.
- Use single ingredient amounts (`2`, `1 1/2`) in test data, here and in Playwright. Ranges such as `2-3` are not supported by design (see `cooked-recipe-data`); use one only to test that it is detected and flagged.
- Data providers are `public static` and attached with a `/** @dataProvider name */` annotation.

## Browser tests (Playwright)

They need the site running. Specs are in `tests/playwright/tests/`; read that directory before adding one.

| Plugin | Suites |
|--------|--------|
| Cooked | `accessibility/`, `admin/`, `blocks/`, `frontend/` (`browse`, `home`, `recipe`, `themes.spec.ts`), `multisite/`, `security/` |
| Cooked Pro | `accessibility/`, `admin/`, `frontend/` (`add-recipe`, `blocks`, `browse`, `interactions`, `profiles`, `recipe`, `themes.spec.ts`), `modules/` (`meal-planner`, `shopping-list`, `social`), `multisite/`, `security/` |

Test a feature in the plugin that implements it: Cooked's specs stay off Pro-only UI.

Through DDEV, paths are relative to `tests/playwright/`:

```bash
ddev playwright test                                    # Cooked
ddev playwright cooked test tests/accessibility
ddev playwright cooked-pro test                         # or: ddev playwright pro test
ddev playwright pro test tests/frontend/add-recipe
```

From the plugin root: `bun run test:e2e`, `bun run test:e2e:a11y`, `bun run test:e2e:report` (first time: `bun run test:e2e:install`).

- **Serial:** `workers: 1`, Chromium only. Admin specs change settings that later specs depend on.
- **Users:** `global-setup.ts` creates `e2e_admin`, `e2e_contributor` and, in Pro, `e2e_subscriber`. The password is `password`. `WP_ADMIN_USER` / `WP_ADMIN_PASSWORD` override the admin.
- **Site:** `WP_BASE_URL` if set, else `https://dev.mimisrecipes.ddev.site` inside DDEV, else `http://localhost:8888` (wp-env). To override, copy `tests/playwright/.env.example` to `tests/playwright/.env`.
- **Accessibility:** axe checks through `utils/a11y.ts` (`expectAccessible( page )`). Any WCAG violation fails the test. Each run writes `a11y-report.html` and `.json` to `tests/playwright/test-results/`.
- **Themes:** `frontend/themes.spec.ts` checks contrast, sizes and spacing in light and dark themes. Run it after a style change. `utils/theme-preview.ts` shows another theme or other settings only to the test's browser, so the site itself never changes. A theme that is not installed is skipped.
- **Multisite:** the `multisite/` specs skip themselves on a single site. To run them, start wp-env with `{ "multisite": true }` in `.wp-env.override.json` (git does not ignore that file). The plugin folder is the repository, so uninstall it only with `wp plugin uninstall --skip-delete`.
- **CSV import:** specs use the plugin's `sample-data/` directory.

Cooked and Cooked Pro have no BackstopJS suite. Basil does; see the `basil-build` skill.

## Local WordPress

- **Mimis Recipes project:** use its DDEV site (see the `ddev-environment` skill). Do not run the plugins' own `init:ddev` script there.
- **Standalone checkout:** `bun run init:ddev` once, then `bun run start:ddev`.
- **PHP 7.4, the lowest supported version:** `bun run start:wp-env` in `cooked/` (port 8888).

## Asset build (Gulp and wp-scripts)

| Command | What it does |
|---------|-------------|
| `bun run build` | Compile SCSS and minify JS once. In Cooked, compile the blocks too |
| `bun run watch` | Build, then rebuild on change (not the blocks) |
| `bun run build:blocks` | Cooked only: compile `blocks-src/` to `assets/blocks/` |
| `bun run watch:blocks` | Cooked only: rebuild the blocks on change. Run a build before committing, because this writes development files |

Edit the source files, not the generated `.min` files.

### JavaScript

- Core sources are in `assets/js/`. `cooked-admin-functions.js`, `cooked-layout-editor.js`, `cooked-template-switch.js`, `cooked-migration.js` and `cooked-recipe-assistant.js` ship as one bundle, `cooked-admin-functions.min.js`. `cooked-admin-app.js`, `cooked-conditions.js`, `cooked-gallery.js` and `cooked-widgets.js` are not minified.
- Pro sources are in `assets/js/cooked-pro-functions.js` and `modules/{module}/`.
- Add a new file to `gulpfile.js`. In core, add it to `frontendScripts` or `adminScripts`. In Pro, add a task, a `watch()` line, and an entry in both the `build` and `default` series.
- Load minified files through the `COOKED_DEV` switch. When it is `true`, the sources load (the Mimis Recipes DDEV site sets it) and Cooked's asset URLs are versioned by file modification time:

```php
$min = COOKED_DEV ? '' : '.min';
wp_enqueue_script( 'cooked-my-js', COOKED_URL . 'assets/js/my-file' . $min . '.js', [ 'jquery' ], COOKED_VERSION, true );
```

### Styles

Styles are SCSS in `assets/scss/`, compiled to `assets/css/{name}.min.css`. Only the minified file exists, so enqueue it directly, without the `COOKED_DEV` switch. A style change shows up only after a build.

| Plugin | Entries |
|--------|---------|
| Cooked | `essentials` (icon font, admin menu/bar icons), `style` (front end), `colors`, `print`, `admin/admin` |
| Cooked Pro | `style`, `colors`, `admin/admin`, `shopping-list`, `meal-planner` |

- Put new styles in a partial under `base/`, `layout/` or `components/` (admin ones under `admin/`) and add it to the entry's `@use` list.
- One declaration per line, 4-space indent, media queries nested inside the selector.
- Use the design tokens in `cooked/assets/scss/abstracts/_variables.scss` (`--cooked-color-*`, `--cooked-radius`, `--cooked-radius-sm`) instead of new hex values or radii.

Cooked runs in any theme, light or dark, with any base text size:

- **Whoever sets the background also sets the text color.** A box with its own background gets `color: var(--cooked-color-text)`.
- **Without a background of its own,** an element uses `color: inherit`. For softer text, borders, tints and the Main Color as text, use `--cooked-color-text-soft`, `--cooked-color-border-soft`, `--cooked-color-tint` and `--cooked-color-accent-text`. They mix with the current text color, so do not nest them, and use `currentColor` for a border on an element that already has one as its text color.
- **Dark Mode** sets `--cooked-color-text` to `currentColor`, so the dark boxes in `colors.scss` are see-through or set their own text color.
- **Front-end sizes use `ck()` instead of `rem`:** `font-size: ck(0.875)`. It needs `@use '../abstracts/functions' as *;`, and `#{ck(3)}` inside a custom property. Keep `rem` or `px` in media and container queries, the print view and the admin. Pro has its own copy of the function; the variable behind it, `--cooked-unit`, comes from Cooked's stylesheet.
- **Buttons whose background a theme must not change** get WordPress's classes `has-background has-text-color`, which themes leave out of their button styles.

### Blocks

Each block of Cooked is a folder in `blocks-src/` with a `block.json`, compiled by `@wordpress/scripts`. `Cooked\Blocks\Blocks` registers every block in `assets/blocks/` and renders it with its `render_{folder}()` method (`-` becomes `_`), which calls the same code as the block's shortcode. The compiled files are committed.

- `apiVersion` 3 and category `cooked`. The post editor is an iframe: use the block's own element, never the global `document`.
- All blocks are in one script, `blocks-src/index.js` (handle `cooked-blocks`), because the blocks of a recipe share its unsaved changes (`recipe-edits.js`). Name that handle in `block.json`, not `file:./index.js`, and add the block to `index.js`, `parts.js` (parts of a recipe) or `shortcodes.js` (cards, lists and search).
- A block that shows a recipe has `id` and the local attribute `edits`, and is listed in `BLOCKS` in `recipe-edits.js` and in `Recipes::recipes_in_content()`.
- A block that only links to recipes has no `edits` and stays out of those two lists. It renders with `Blocks::run_shortcode()` and `Blocks::wrap()`. The Recipe Roundup block holds notes with any text, so it calls `Cooked\Frontend\Roundup` directly, as its shortcode does.
- WordPress runs the shortcodes in a block's output once more. Write a shortcode that is only text with `&#91;` and `&#93;`.
- The filter `cooked_block_editor_data` changes `window.cookedBlocks`, the data the block scripts get. Pro's blocks are built on that object, without this build: see `cooked-modules`.
- Script translations are JSON files in `languages/`, made by `bun run i18n:make-json`. They come from `assets/blocks/`, so build before `bun run i18n`.

### Third-party libraries

They go in `assets/vendor/<lib>/` with their licence and a README naming the version and source. Enqueue them with the library's version, not `COOKED_VERSION`.

## Release zip

`bun run bundle` builds the zip from an explicit list in `package.json`. Add any new top-level file or folder the plugin needs at runtime. In Cooked, also add anything dev-only to `.distignore` (used by the WordPress.org deploy).
