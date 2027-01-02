---
name: cooked-recipe-data
description: >-
  Documents the Cooked recipe data model: post type, meta structure, taxonomies,
  recipe templates (layouts), and how to query/retrieve recipe data. Use when
  working with recipe data or recipe layouts, writing queries, modifying recipe
  fields, or building features that read/write recipe information.
---
# Cooked Recipe Data Model

The classes live in `cooked/src/` under the `Cooked\` namespace. This page uses their old names (`Cooked_Recipes` is `Cooked\Recipe\Recipes`), which still work. In namespaced code, write them as `\Cooked_Recipes`.

## Post Type

- Slug: `cp_recipe`
- Registered in: `Cooked_Post_Types` (`src/Recipe/PostTypes.php`)
- Custom capabilities: `edit_cooked_recipes`, etc.
- Image sizes: `cooked-square`, `cooked-medium`, `cooked-large`, `cooked-profile-photo`

## Taxonomies

| Taxonomy slug | Source | Hierarchical | Purpose |
|---------------|--------|-------------|---------|
| `cp_recipe_category` | Core | Yes | Recipe categories |
| `cp_recipe_cuisine` | Pro (taxonomies module) | Yes | Cuisines |
| `cp_recipe_cooking_method` | Pro (taxonomies module) | Yes | Cooking methods |
| `cp_recipe_diet` | Pro (taxonomies module) | Yes | Diets |
| `cp_recipe_tags` | Pro (taxonomies module) | No | Tags |

Taxonomy registration is filterable via `cooked_taxonomies`.

## Recipe Meta Structure

The recipe's fields are stored in a single post meta key: `_recipe_settings` (serialized array). The template a recipe follows has its own key (`_cooked_template`, see [Recipe Templates](#recipe-templates)), and so do Pro's rating and favorite totals (`_recipe_rating`, `_recipe_favorites`). Two more are written only by the server: `_cooked_parent_post`, the post a recipe was [created in](#recipes-in-posts), and `_cooked_import_source`, the plugin and ID an imported recipe comes from (`wp_recipe_maker:123`).

```php
$recipe_settings = get_post_meta( $post_id, '_recipe_settings', true );
```

### Key fields in `_recipe_settings`:

| Key | Type | Description |
|-----|------|-------------|
| `cooked_version` | string | Version that last saved this recipe |
| `content` | string | The recipe's own layout (shortcodes and HTML). Ignored while the recipe follows a template |
| `excerpt` | string | Short description |
| `notes` | string | Recipe notes |
| `prep_time` | int | Prep time in minutes |
| `rest_time` | int | Rest time in minutes |
| `cook_time` | int | Cook time in minutes |
| `total_time` | int | Total time in minutes |
| `difficulty_level` | string | `1` beginner, `2` intermediate, `3` advanced (filterable) |
| `ingredients` | array | Associative items and section headings, keyed by random strings |
| `directions` | array | Associative steps and section headings, keyed by random strings |
| `nutrition` | array | `servings` (the recipe's yield) and nutrition facts (`calories`, `fat`, etc.) |
| `gallery` | array | `type`, `items` (attachment IDs), `video_url`, and an optional Envira, Soliloquy, or Slider Revolution post ID |
| `allergens` | array | Selected allergens |
| `products` | array | WooCommerce product IDs (Pro) |
| `hide_step_amounts` | string | `1` hides the ingredient amounts in this recipe's steps (`Cooked\Recipe\StepAmounts`, setting `step_amounts`) |
| `seo_description` | string | SEO description |
| `guest_name`, `guest_email` | string | Author of a guest submission (Pro) |

Saving drops any key not in `Cooked_Recipe_Meta::allowed_keys()`. An add-on that stores its own field must add the key through the `cooked_recipe_settings_keys` filter.

### Ingredient structure

Items and section headings are separate entries. A heading entry has `section_heading_name` and `section_heading_element` (`div` by default, or `h2` through `h6`). Substitutes are in the `substitutions` list. The first one is also kept in the pre-2.0 `sub_amount`, `sub_measurement` and `sub_name` fields. Read them with `Cooked_Recipes::ingredient_substitutions( $ingredient )`, which handles both formats, and set them with `Cooked_Recipes::with_substitutions()`. Pro adds `url` and `description`.

```php
$recipe_settings['ingredients'] = [
    'a1b2c3' => [
        'name' => 'flour',
        'amount' => '2',
        'measurement' => 'cups',
        'substitutions' => [
            [ 'amount' => '2', 'measurement' => 'cups', 'name' => 'almond flour' ],
        ],
        'sub_amount' => '2',
        'sub_measurement' => 'cups',
        'sub_name' => 'almond flour',
    ],
    'd4e5f6' => [
        'section_heading_name' => 'Sauce',
        'section_heading_element' => 'div',
    ],
];
```

#### Amounts are single numbers

`amount` (also a substitute's) holds one number: `2`, `0.5`, `1/2`, `1 1/2` or `½`. Ranges such as `2-3` are not supported, by design: servings scaling and unit conversion need one number. Do not add support for them or use them as sample data.

A range that is entered anyway is flagged, not converted: `Cooked_Measurements::is_range()` detects it, the editor and Bulk Add show a warning, and the importers list it in their results (`range_report()`). Bulk Add keeps such a line whole as the ingredient's name. The range belongs in the name, with one number or nothing as the amount.

This is only about amounts. A step's text can say "25 to 30 minutes".

### Direction structure

```php
$recipe_settings['directions'] = [
    'a1b2c3' => [
        'content' => 'Preheat oven to 350°F.',
        'image' => '', // Attachment ID
        'video' => '', // Attachment ID
    ],
    'd4e5f6' => [
        'section_heading_name' => 'Bake',
        'section_heading_element' => 'div',
    ],
];
```

#### Words that Cooked looks for in a recipe's text

Amounts in steps, timer suggestions and unit names look for words. The word lists are translated strings (comma-separated, so a language can have more or fewer of them), and filters change them:

| Filter | What it changes |
|--------|-----------------|
| `cooked_step_amount_rules` | The words that decide whether a step means an ingredient, and `main_word`: which end of a name also stands alone (`last` "olive oil", `first` "huile d'olive", `''` whole names only) |
| `cooked_step_amount_terms` | The words that stand for one ingredient, such as plurals not in "s" |
| `cooked_step_amount_html` | The amount's HTML |
| `cooked_timer_words` | The words for hours, minutes, seconds, "and" and "to" in the editor's timer suggestions |
| `cooked_measurements` | Units, with `variations`; `Cooked_Measurements::names()` returns every spelling, also the translated ones |
| `cooked_ingredient_density_aliases`, `cooked_ingredient_density_descriptors` | Ingredient names that convert between volume and weight |

- `cooked_step_amount_rules` and `cooked_timer_words` also get the locale, for a site with several languages.
- Step amounts use the language of the page. A language without its own words gets whole names only, because the main word can be on either side. When it is not clear what a word means, nothing is shown.
- Timer suggestions use the editor's language, the recipe's (Polylang, WPML or the site's) and English.
- The translations are in `bin/fix_{fr,el,sq,de}_translations_data.py`. The language files are built at release.

### Gallery structure

`items` is the Cooked gallery (attachment IDs). `type` is `cooked`, `envira`, `soliloquy`, or `revslider`. For a plugin gallery, the key of that name (such as `$gallery['envira']`) holds the other plugin's gallery ID, or the slider alias for `revslider`.

```php
$recipe_settings['gallery'] = [
    'type' => 'cooked',
    'items' => [ 123, 456 ],
    'video_url' => '',
];
```

## Recipe Templates

A layout is the text with shortcodes that builds a recipe page. A recipe follows a named template, or keeps its own layout. `Cooked\Recipe\Templates` (`src/Recipe/Templates.php`, no old name) reads and writes all of it.

| Stored in | What |
|-----------|------|
| Post type `cp_recipe_template` | A saved template: the title is its name, `post_content` the layout, `post_name` the key |
| Post meta `_cooked_template` | On a recipe: the key of its template, or `custom` for its own layout |
| Option `cooked_site_template` | Key of the site template, which new and imported recipes start with |
| Option `cooked_units_dropdown` | Set by the 2.0.0 update on sites that had the units dropdown: the built-in templates then have `units_dropdown` after `servings` |
| Option `cooked_template_switch` | What the last switch changed, for Undo (`Cooked\Recipe\TemplateSwitch`) |

The built-in templates `modern` and `classic` are code: `Cooked_Recipes::modern_content()` and `default_content()`, with the filters `cooked_modern_content` and `cooked_default_content`. Editing one saves a post with its key, which then wins. Deleting that post restores the original.

Another plugin adds a built-in template with the filter `cooked_built_in_templates`. Cooked Pro adds `pro` (Cooked's Modern plus Pro's parts), which only exists while Pro is active. Without it, its recipes show their own `content` or the site template. The key `pro` is always reserved.

`[cooked-info]`, `[cooked-ingredients]` and `[cooked-directions]` have two looks: `style="classic"` (the default, as before 2.0) and `style="modern"`. Handlers of `[cooked-info]` items get the style as their second argument.

Which layout a recipe shows, in this order:

1. `_cooked_template` names an existing template: that template.
2. The recipe's own `content`, if it has one.
3. The site template. If the option is not set, that is `Templates::recommended_key()`: `pro` while Cooked Pro is active, otherwise `modern`.

`Cooked_Recipes::get_settings()` puts the followed template's layout in `content`. So never save its result as `_recipe_settings`: read the meta itself, or the template's layout is copied into the recipe.

```php
use Cooked\Recipe\Templates;

Templates::for_recipe( $recipe_id );                 // [ 'key', 'name', 'content' ], or null for a recipe with its own layout or none
Templates::set_for_recipe( $recipe_id, 'classic' );  // Or Templates::CUSTOM. An unknown key changes nothing
Templates::site_template();                          // Never null
Templates::names();                                  // Key => name, for a menu
```

- Code that creates recipes sets the site template and stores no `content`, as the importers do.
- Following a template never deletes the recipe's `content`, so going back to its own layout is possible.
- Changing templates needs `edit_cooked_default_template`. Choosing one for a recipe only needs permission to edit that recipe.
- `Templates::show_with()` shows a recipe with another template without saving anything. The preview (`?cooked_template_preview=<key>`) and `[cooked-recipe layout="<key>"]` use it.
- The update to 2.0.0 made templates from the layouts of older recipes (`Updates::move_recipe_layouts_to_templates()`, also a tool). A recipe without the meta has not been through it.

## Recipes in Posts

A block or shortcode only holds the ID of a normal `cp_recipe`, never recipe data. The Recipe block and the blocks for parts of a recipe edit that recipe through the REST API (`src/Blocks/`, no old names):

| What | Where |
|------|-------|
| Read and save the settings | Field `cooked_recipe` of `/wp/v2/cooked_recipe/<id>`, only with `context=edit` (`RecipeField`) |
| Create or copy | `POST /cooked/v2/post-recipes` with `post`, and `copy` for a copy (`PostRecipes`) |
| Posts that show a recipe | `GET /cooked/v2/post-recipes/<id>/posts` |

- `cooked_recipe` reads the raw meta, not `get_settings()`. Ingredients and directions are lists whose items have a `key`. Send back the keys and any item fields you do not know, because Pro stores its own there. Settings that are not submitted stay as they are.
- A new recipe is an `auto-draft` until the post is saved.
- Publishing a post publishes the draft recipes in its content whose `_cooked_parent_post` is that post, and no others. The post must be open to everyone (no password, not private, not members-only) and show the recipe, or its ingredients or directions. Otherwise the recipe stays a draft, and its blocks show it in that post only (`PostRecipes::shows_draft()`). Never write that key from submitted data: it would let someone publish another user's draft.
- `PostRecipes::post_url( $id )` is the post search engines should show instead of the recipe's page, or empty (setting `post_recipe_url`).

Which recipes a content has, in `Cooked_Recipes`:

| Method | Finds |
|--------|-------|
| `embedded_recipe_ids( $content )` | Recipes shown in full. Decides what may be printed when public recipes are disabled |
| `shown_recipe_ids( $content )` | Also recipes shown only in parts |
| `recipes_in_content( $content )` | Every shortcode and block, with its part |

Cards, lists and roundups only link to recipes, so none of these methods return them.

## Querying Recipes

### Using `Cooked_Recipes::get()`

This is the primary API for fetching recipes:

```php
// Single recipe by ID (returns settings array with 'id', 'title', 'author', etc.)
$recipe = Cooked_Recipes::get( $post_id, true );

// All recipes
$recipes = Cooked_Recipes::get();

// IDs only
$ids = Cooked_Recipes::get( false, false, true );

// Custom WP_Query args
$recipes = Cooked_Recipes::get([
    'post_type'      => 'cp_recipe',
    'posts_per_page' => 10,
    'tax_query'      => [[ 'taxonomy' => 'cp_recipe_category', 'field' => 'term_id', 'terms' => 5 ]],
]);
```

`get()` returns published recipes unless you pass `$post_status` (sixth argument) or your own query args. It returns `null` when the query has no posts. A multi-recipe result includes a `raw` key with the `WP_Query`. `$single = true` returns the first recipe only, without `raw`.

### Using `Cooked_Recipes::get_settings()`

Fetches and normalizes the `_recipe_settings` meta for a single recipe:

```php
$settings = Cooked_Recipes::get_settings( $post_id );
// Returns array with: title, author, id, nutrition defaults, and all _recipe_settings fields
// 'content' is the layout of the template the recipe follows, if it follows one
// Also applies filter: 'cooked_single_recipe_settings'
```

## Saving Recipe Data

The editor saves through `Cooked_Recipe_Meta::save_recipe_meta_box()` (`src/Recipe/RecipeMeta.php`):

1. Verifies the nonce (`cooked_recipe_custom_box`) and skips autosaves
2. Checks the post type and `current_user_can( 'edit_post', $post_id )`. `edit_cooked_recipes` is a general capability and says nothing about a specific recipe
3. `meta_cleanup()` sanitizes the submitted values
4. `keep_permitted_values()` drops images and videos the user may not read, limits the guest author fields to users who can edit others' posts, and keeps stored values of fields the editor did not show
5. Saves the submitted `_cooked_template`. If the recipe follows a template, its stored `content` is kept
6. Calls `update_post_meta( $post_id, '_recipe_settings', wp_slash( $recipe_settings ) )`
7. Updates `post_excerpt`. Updates `post_content` (rendered SEO content) unless `cooked_should_update_post_content` returns false

`update_post_meta()` unslashes its value, so always pass recipe settings through `wp_slash()`.

### Sanitization rules in `meta_cleanup()`
- `content`, `excerpt`, `notes`: `wp_kses_post()` for the roles in the `recipe_wp_editor_roles` setting, plain text for everyone else
- Ingredient `name`, direction `content`, section headings: same role-based sanitization
- `prep_time`, `rest_time`, `cook_time`, `total_time`: `Cooked_Measurements::normalize_minutes()`
- `post_title`: `wp_kses_post()`. `seo_description`: `wp_strip_all_tags()`
- Everything else: `Cooked_Functions::sanitize_text_field()`, up to four levels deep

## Plugin Settings

Global settings are stored in the `cooked_settings` option. `Cooked_Settings::get()` merges them with the defaults and applies the `cooked_get_settings` filter:

```php
$_cooked_settings = Cooked_Settings::get();
$browse_page_id = $_cooked_settings['browse_page'];
```
