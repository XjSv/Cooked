

# Cooked - A Modern and Customizable Recipe Plugin for WordPress

Free WordPress recipe plugin: recipe schema, nutrition labels, timers, metric/US Customary switching, allergens, step videos, recipe imports and more.

## Description

Cooked makes it easy to create, display and share beautiful recipes in WordPress. You get Google-ready recipe schema, nutrition facts, interactive timers, printable recipes, Metric / US Customary switching and more, all free. Check out the full list below.

#### Quality design & usability

Using the drag & drop recipe builder, you can create your recipes quickly and without limitations. Add ingredients, directions—and then add a gallery, nutrition facts, cooking times and much more.

#### Google-friendly

Cooked automatically adds Google-ready Recipe structured data (JSON-LD, schema.org) to every recipe you publish, including ingredients, step-by-step instructions, times and nutrition, so your recipes can show up as rich results in search.

#### Many premium features already included

Most recipe plugins require that you purchase a PRO version for features like nutrition facts, galleries, powerful searching, timers, etc. The standard version of Cooked includes all of these. Here's what you get out of the box:

## Features

* Drag & drop recipe builder with section headings, Bulk Add, live previews and a checklist of what each recipe still needs.
* Recipe templates: use Modern or Classic, or arrange your own layout, and switch recipes in one click.
* 16 blocks for the block editor: create, edit and show recipes in your posts, in full or in parts, such as only the ingredients.
* Recipe roundups with your own notes and ItemList schema for Google.
* Jump to Recipe and Print buttons for your posts.
* Google Recipe schema (JSON-LD) on every recipe.
* Responsive recipe grid that adapts to any screen size.
* Servings switcher and Metric / US Customary unit conversion, with kitchen-friendly rounding.
* Allergen labels for the 14 major allergens (FDA + EU), with icons.
* Ingredient substitutions for dietary needs and preferences, with more than one per ingredient.
* Ingredient amounts shown right in the directions.
* Checkboxes for ingredients and steps that remember a reader's progress.
* Step images and step video clips.
* Interactive cooking timers, suggested from the times in your steps.
* Nutrition Facts label in a modern or classic design, or the key numbers as tiles.
* Printable recipes with print options and your site logo.
* Cook Mode: a full-screen view that keeps the screen awake.
* Dark Mode (Off, On or Auto) for your recipes and the admin screens.
* Powerful recipe search that updates as you type, with category filters and sorting.
* Related recipes.
* Photo galleries with a full-screen viewer - also works with Envira Gallery, Soliloquy Slider and Slider Revolution.
* Prep, cook and rest times, difficulty levels and recipe notes.
* Author pages listing each author's recipes.
* Import from WP Recipe Maker, WP Delicious (Delicious Recipes) or CSV, and replace the old plugin's recipes in your posts.
* Widgets for recipe lists, recipe cards, recipe search, recipe categories and nutrition.
* Members-only recipes with WooCommerce Memberships.
* Setup wizard for new sites.
* AI agents can search, read and scale your recipes (WordPress 6.9+ with the MCP Adapter plugin).
* WPML and Polylang support, with French, German, Greek and Albanian translations included.
* Works with Elementor and Divi.
* Built for developers: over 200 actions and filters, templates your theme can replace, REST API and WP-CLI.

## Cooked Pro

Want even more? [Cooked Pro](https://cooked.pro/get-cooked/) adds:

* Star or thumbs ratings (guests too).
* Favorites and user profiles.
* Front-end recipe submissions with approval and email alerts.
* Sharing to Facebook, X / Twitter, Pinterest, Threads, Bluesky, Viber, BigOven and Email.
* Cuisines, Cooking Methods, Diets and Tags.
* Automatic nutrition via Edamam.
* WooCommerce products on your recipes.
* A Pro recipe template with ratings, favorites, sharing and a nutrition chart.
* Modern Grid, Fitness, Full-Width and Compact recipe list styles, with Load More or infinite scroll.
* Ingredient links (great for affiliate links).
* Next & previous recipe navigation.
* **Beta:** Shopping list that combines matching ingredients from recipes, with amounts scaled to the chosen servings and shown in Metric or US Customary, grouped by aisle (guests too).
* **Beta:** Weekly meal planner for logged-in readers to schedule recipes in breakfast, lunch, dinner, and snack slots, then add that week to the shopping list.

## Developers love it

Cooked has a whole bunch of actions and filters to customize Cooked as much as you need to. Be sure to check out the [Developer Documentation](https://docs.cooked.pro/).

## Installation/Update - WordPress.org (Recommended)

Cooked is available for automatic updates through the WordPress Admin Dashboard. You can install it from the [WordPress.org Plugin Directory](https://wordpress.org/plugins/cooked/).

1. Search for "Cooked" in the WordPress Admin Dashboard under `Plugins > Add New`.
2. Install and activate the Cooked plugin.

## Installation/Update (Manual)

1. Download the latest release from the [Cooked repository](https://github.com/XjSv/Cooked) on GitHub.
2. Navigate to your WordPress installation's `wp-content/plugins` directory and extract the downloaded ZIP file there.
3. Activate the Cooked plugin through the WordPress Admin Dashboard by navigating to `Appearance > Plugins`.

## Contributing

We welcome contributions from the community! If you'd like to contribute to Cooked, please follow these steps:

1. Fork the [Cooked repository](https://github.com/XjSv/Cooked) on GitHub.
2. Create a new branch for your feature or bug fix: `git checkout -b my-new-feature`
3. Commit your changes: `git commit -am 'Add some feature'`
4. Push to the branch: `git push origin my-new-feature`
5. Submit a Pull Request describing your changes.

### Development
This project uses [Bun](https://bun.sh) for package management and running scripts. Install Bun, then from the repo root run `bun install`.

#### Development environment
You can run the plugin locally with either wp-env or DDEV; pick one.

**wp-env** — Requires Node.js and Docker; `@wordpress/env` is in devDependencies. Config in `.wp-env.json` (PHP 7.4, the lowest version Cooked supports; port 8888; plugin mounted from repo root).
``` bash
bun run start:wp-env   # start
bun run stop:wp-env    # stop
bun run reset:wp-env   # wipe all db uploads
bun run destroy:wp-env # remove containers and data
bun run shell:wp-env   # run bash inside the container
```
Site at port 8888, tests at 8889.

**DDEV** — Requires [DDEV](https://ddev.com) installed.
First time: run `bun run init:ddev` (creates `wordpress/` and `.ddev/`, installs WP, activates Cooked; credentials and URL are printed).
It also copies `ddev.example.yaml` to `.ddev/config.dev.yaml`, which runs `composer install` and installs Bun in the container on each start. For a project you already have, copy the file yourself and run `ddev restart`.
Then use `bun run start:ddev` to start and `bun run launch:ddev` to open wp-admin.
Stop with `bun run stop:ddev`, full remove with `bun run destroy:ddev`.
``` bash
bun run init:ddev    # first-time setup only
bun run start:ddev   # start
bun run launch:ddev  # open wp-admin
bun run stop:ddev    # stop
bun run destroy:ddev # remove env and wordpress/
```

#### Generating language files
Run with wp-env or DDEV started. The script detects which environment you use.

``` bash
bun run i18n              # make .pot, update all .po files, compile .mo, make the script .json files
bun run i18n:make-pot     # generate cooked.pot only
bun run i18n:update-po    # update all .po files in languages/ from the .pot
bun run i18n:make-mo      # compile all .po files in languages/ to .mo
bun run i18n:make-json    # make the .json files the block scripts read
```
Run `bun run build` first: the block strings are read from `assets/blocks/`.

#### Compiling assets (SCSS/JS)
Styles are written in SCSS and compiled to minified bundles in `assets/css/`. Edit the partials, never the compiled CSS. `bun run watch` also writes source maps, so browser dev tools point at the SCSS partials.

```
assets/scss/
  abstracts/_variables.scss  design tokens (CSS custom properties, shared)
  essentials.scss            -> essentials.min.css  icon font + admin menu/bar icons, loaded everywhere
  style.scss                 -> style.min.css       front end
  print.scss                 -> print.min.css       print view
  base/  layout/  components/                       front-end partials
  admin/
    admin.scss               -> admin.min.css       wp-admin
    base/  layout/  components/                     admin partials
```

JavaScript lives in `assets/js/`; `bun run build` minifies `cooked-functions.js`, `cooked-bulk-add.js`, `cooked-admin-functions.js`, `cooked-migration.js` and `cooked-recipe-assistant.js`.

The editor blocks live in `blocks-src/`. `@wordpress/scripts` compiles them to `assets/blocks/`; edit the source, never the compiled files.

``` bash
bun run build          # one-off build of everything
bun run watch          # watch and rebuild SCSS and JS on change
bun run watch:blocks   # watch and rebuild the blocks on change
```
#### Creating distribution bundle
``` bash
bun run bundle
```
Runs build and i18n, then creates `build/cooked.zip` ready for distribution (excludes dev files).

#### Testing

**PHPCS** — Lint PHP files against WordPress Coding Standards and PHPCompatibility, targeting PHP 7.4+:
``` bash
bun run lint:php       # check for violations
bun run lint:php:fix   # auto-fix violations
```

**PHPStan** — Static analysis at level 8 against PHP 7.4:
``` bash
bun run analyze:php
```

**PHPUnit** — Run the test suite (27 test classes covering CSV import, recipes, settings, SEO, and more):
``` bash
bun run test:php
```

PHPUnit tests are grouped by feature under `tests/phpunit/`. No WordPress install is needed: `tests/phpunit/bootstrap.php` stubs the WordPress functions the tests use. Playwright's CSV import tests use the plugin's `sample-data/` directory.

## Documentation

Detailed documentation for Cooked can be found in the [wiki](https://github.com/XjSv/Cooked/wiki).
Cooked has a whole bunch of actions and filters to customize Cooked as much as you need to. Be sure to check out the [Developer Documentation](https://github.com/XjSv/Cooked/wiki).

## Support

If you encounter any issues or have questions about Cooked, please open an issue on the [GitHub repository](https://github.com/XjSv/Cooked/issues).

## License

Cooked is released under the [GPL-3.0 License](https://github.com/XjSv/Cooked/blob/main/LICENSE).

## Credits

Cooked was created by [Boxy Studio](https://www.boxystudio.com) and is now maintained by [Gora Tech](https://goratech.dev)
