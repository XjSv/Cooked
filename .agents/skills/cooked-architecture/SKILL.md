---
name: cooked-architecture
description: >-
  Explains the Cooked and Cooked Pro plugin architecture: bootstrap sequence,
  core/pro relationship, namespaces and class aliases, constants, singleton
  pattern, and the loader for front-end templates that themes can replace. Use
  when creating new classes, understanding plugin load order, modifying bootstrap
  behavior, or adding or changing a front-end template file.
---
# Cooked Plugin Architecture

Since 2.0 both plugins keep their classes in `src/`, loaded by Composer (PSR-4):
`Cooked\` in core, `Cooked\Pro\` in Pro.

## Bootstrap Sequence

### Cooked Core (`cooked.php` + `src/Plugin.php`)
1. `cooked.php` requires `vendor/autoload.php`, then `src/aliases.php` (keeps the old `Cooked_*` names working)
2. Defines `COOKED_DEV` (if not already set), `COOKED_VERSION`, `COOKED_REQUIRES_PRO`
3. `Cooked\Plugin::instance()` (singleton, alias `Cooked_Plugin`):
   - `setup_constants()`: `COOKED_DIR`, `COOKED_URL`, `COOKED_FOLDER`, etc.
   - `includes()`: creates the `$Cooked_Recipes` global, requires `src/functions.php` (global recipe-editor functions), hooks `Cooked_Allergens::init` and `Cooked\Recipe\Checklist::init`, registers the WP-CLI command
   - Instantiates the core objects. `admin_enqueues` exists only in the admin, `enqueues` only on the front end
   - `module_setup()`: scans `COOKED_DIR/modules/`, then `cooked-modules/` in the parent and child themes
   - Hooks `initialize_plugin_support()` (Yoast, Rank Math) to `init`
   - Fires `do_action( 'cooked_loaded' )`
4. `Cooked()` returns the singleton; `cooked.php` stores it in `$CookedPlugin`

### Cooked Pro (`cooked-pro.php` + `src/Plugin.php`)
1. `cooked-pro.php` requires `vendor/autoload.php`, then `src/aliases.php`
2. Defines `COOKED_PRO_VERSION`, `COOKED_PRO_FILE`; loads `license/license.php`
3. `Cooked\Pro\Plugin::instance()` (singleton, alias `Cooked_Pro_Plugin`) sets up constants, registers the activation hooks, and hooks `init()` to `plugins_loaded`
4. `init()`:
   - Core missing, or older than `Plugin::REQUIRES_COOKED`: shows an admin notice and returns. Pro stays active but does not boot
   - Requires `includes/session-functions.php` and `includes/core-tweaks.php`
   - `module_setup()`: scans `COOKED_PRO_DIR/modules/`
   - Creates the front-end or admin enqueues, and the session
5. `Cooked_Pro()` returns the singleton; `cooked-pro.php` stores it in `$_Cooked_Pro`

### Load Order
Core boots as its file loads and fires `cooked_loaded`. Pro boots later, on `plugins_loaded`. Pro modules hook into `cooked_*` actions and filters defined by core.

Core checks Pro's version too (`COOKED_REQUIRES_PRO`, `Cooked\Admin\ProCompat`).

## Constants

| Constant | Source | Purpose |
|----------|--------|---------|
| `COOKED_VERSION` | cooked.php | Current core version |
| `COOKED_REQUIRES_PRO` | cooked.php | Oldest Pro version core works with |
| `COOKED_DEV` | cooked.php, or `wp-config.php` | `true` = load unminified JS |
| `COOKED_DIR` | core | Plugin dir path (trailing slash) |
| `COOKED_URL` | core | Plugin dir URL |
| `COOKED_FOLDER` | core | Plugin basename folder |
| `COOKED_PLUGIN_FILE` | core | Path of cooked.php |
| `COOKED_AJAX_URL` | core | `admin_url( 'admin-ajax.php' )` |
| `COOKED_PRO_VERSION` | cooked-pro.php | Current Pro version |
| `COOKED_PRO_FILE` | cooked-pro.php | Path of cooked-pro.php |
| `COOKED_PRO_DIR` | Pro | Pro plugin dir path |
| `COOKED_PRO_URL` | Pro | Pro plugin dir URL |

## Classes and Files

| Kind | Class | Old name (alias) | File |
|------|-------|------------------|------|
| Core | `Cooked\Recipe\Recipes` | `Cooked_Recipes` | `cooked/src/Recipe/Recipes.php` |
| Pro | `Cooked\Pro\Admin\Enqueues` | `Cooked_Pro_Admin_Enqueues` | `cooked-pro/src/Admin/Enqueues.php` |
| Pro module | `Cooked\Pro\Modules\Interactions\Interactions` | `Cooked_Interactions` | `cooked-pro/src/Modules/Interactions/Interactions.php` |

Core groups in `src/`:

| Group | Contents |
|-------|----------|
| `Recipe` | Recipes, meta, templates (layouts, switch, preview), post types, taxonomies, related recipes, allergens, SEO schema |
| `Measurement` | Measurements, unit conversion, ingredient density |
| `User` | Users, roles |
| `Admin` | Menus, enqueues, settings, Templates screen, layout editor, migration, updates, Pro version check, Site Health |
| `Blocks` | Editor blocks, the REST field and route that edit recipes in a post, publishing and canonical URL of those recipes |
| `Frontend` | Enqueues, shortcodes, widgets, embedded recipes (`RecipeEmbed`), roundups |
| `Import` | CSV and competitor importers, and replacing those plugins' recipes in posts (`PostEmbeds`) |
| `Integrations` | Gutenberg, Elementor, Yoast, Rank Math, Pixwell, multilingual |
| `Abilities` | What AI agents can do with recipes, through the WordPress Abilities API (6.9+) |
| `System` | AJAX, WP-CLI, shared functions, template loader |

Pro has `Admin`, `Frontend`, `Integrations` and `Modules`. The `shopping-list` and `meal-planner` modules are the exception: their classes are still un-namespaced files in `modules/` (see `cooked-modules`).

Core's `includes/` only holds deprecated placeholders that keep old `require_once` calls working. Do not add code there.

### Rules
- The old names in `src/aliases.php` are public API, used by Pro, Basil and other themes. Never remove one.
- In namespaced code, prefix global class names with `\` (`\Cooked_Settings::get()`, `\WP_Query`, `catch ( \Exception $e )`) or import them with `use`. An unqualified name resolves to the current namespace and fails, or in a `catch` silently catches nothing.
- When a class has an old name, register its static hook callbacks with that name as a string (`[ 'Cooked_Allergens', 'method' ]`), not `__CLASS__`. WordPress identifies a static callback by that string, so third-party `remove_action()` calls keep matching.
- Do not rename hooks, option keys, meta keys or `COOKED_*` constants.

## Key Singleton Access

```php
$cooked = Cooked();       // Cooked\Plugin
$pro    = Cooked_Pro();   // Cooked\Pro\Plugin

$cooked->recipes          // Cooked_Recipes
$cooked->recipe_meta      // Cooked_Recipe_Meta
$cooked->shortcodes       // Cooked_Shortcodes
$cooked->ajax             // Cooked_Ajax
$cooked->admin_settings   // Cooked_Settings

global $_cooked_settings;
$_cooked_settings = Cooked_Settings::get();
```

## Front-end Templates

The files in `templates/front/` (and Pro's `modules/*/templates/`) print the front-end HTML. A theme can replace each one with a copy in its `cooked/` folder. They are not the recipe templates (layouts) of the `cooked-recipe-data` skill.

`Cooked\System\TemplateLoader::locate( $name, $default_file )` returns the file to load, for both plugins:

1. `cooked/{name}` in the child theme, then in the parent theme
2. For the names in `TemplateLoader::ROOT_TEMPLATES` only: `{name}` in the root folder of either theme, as before 2.0
3. The plugin's own file

The filter `cooked_locate_template` can change the result. The caller loads the file:

```php
load_template( TemplateLoader::locate( 'recipe-list.php', COOKED_DIR . 'templates/front/recipe-list.php' ), false );
```

- Never load a front-end template by a fixed path, also not from inside another template.
- Never add a name to `ROOT_TEMPLATES`. A theme's own `recipe.php` must not take over the recipe pages.
- A copy can be years old. Keep the globals and variables a template gets, and keep permission checks, security code and enqueues out of it.
- Every template has an `@version` line in its header. Raise it to the release's version only when a copy would need the change. Tests fail when the line is missing.
- `Cooked\Admin\SiteHealth` lists the copies in use that are older than the plugin's file or have no version. It finds core's templates by itself; Pro adds its own through the filter `cooked_overridable_templates`.

## Data Kept in the Browser

`localStorage` keys are `cooked:v1:{blog ID}:{name}` in core and `cookedPro:v1:{blog ID}:{name}` in Pro.

- `v1` is the version of the stored data's format, never the plugin version. Each key has its own.
- Raise it only when new code can't read what older code saved: a field was renamed or removed or means something else, or the structure changed. Not for a release, and not for a new optional field.
- When raising it, convert the old data if the visitor would miss it (a shopping list), and remove the old key either way.
- `sessionStorage` values that only last for one page load need no version.

## Adding a New Class

1. Create `src/{Group}/{Name}.php` with `namespace Cooked\{Group};` (Pro: `Cooked\Pro\{Group}`) and class `{Name}`.
2. No `require_once`: Composer finds it. If it does not, run `composer dump-autoload`.
3. Keep file-scope code out of the file (no `new` or `add_action()` at the bottom). An autoloaded file only runs when its class is first used.
4. Instantiate it from `Plugin::instance()` in core or `Plugin::init()` in Pro. A Pro module is created by its entry file instead (see `cooked-modules`).
5. A new class has no old name, so it gets no alias.
