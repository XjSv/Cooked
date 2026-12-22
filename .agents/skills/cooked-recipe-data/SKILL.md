---
name: cooked-recipe-data
description: >-
  Documents the Cooked recipe data model: post type, meta structure, taxonomies,
  and how to query/retrieve recipe data. Use when working with recipe data,
  writing queries, modifying recipe fields, or building features that read/write
  recipe information.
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

The recipe's fields are stored in a single post meta key: `_recipe_settings` (serialized array). Pro's rating and favorite totals have their own keys (`_recipe_rating`, `_recipe_favorites`).

```php
$recipe_settings = get_post_meta( $post_id, '_recipe_settings', true );
```

### Key fields in `_recipe_settings`:

| Key | Type | Description |
|-----|------|-------------|
| `cooked_version` | string | Version that last saved this recipe |
| `content` | string | Recipe description/content |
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

### Gallery structure

`items` is the Cooked gallery (attachment IDs). `type` is `cooked`, `envira`, `soliloquy`, or `revslider`. For a plugin gallery, the key of that name (such as `$gallery['envira']`) holds the other plugin's gallery ID, or the slider alias for `revslider`.

```php
$recipe_settings['gallery'] = [
    'type' => 'cooked',
    'items' => [ 123, 456 ],
    'video_url' => '',
];
```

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
// Also applies filter: 'cooked_single_recipe_settings'
```

## Saving Recipe Data

The editor saves through `Cooked_Recipe_Meta::save_recipe_meta_box()` (`src/Recipe/RecipeMeta.php`):

1. Verifies the nonce (`cooked_recipe_custom_box`) and skips autosaves
2. Checks the post type and `current_user_can( 'edit_post', $post_id )`. `edit_cooked_recipes` is a general capability and says nothing about a specific recipe
3. `meta_cleanup()` sanitizes the submitted values
4. `keep_permitted_values()` drops images and videos the user may not read, limits the guest author fields to users who can edit others' posts, and keeps stored values of fields the editor did not show
5. Calls `update_post_meta( $post_id, '_recipe_settings', wp_slash( $recipe_settings ) )`
6. Updates `post_excerpt`. Updates `post_content` (rendered SEO content) unless `cooked_should_update_post_content` returns false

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
