<?php
/**
 * Layout Editor
 *
 * @package     Cooked
 * @subpackage  Layout Editor
 * @since       2.0.0
 */

namespace Cooked\Admin;

use Cooked\Recipe\Templates;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Layout Editor Class
 *
 * The editor for a layout, in the recipe editor and on Recipes > Templates: a list of blocks, or
 * the WordPress editor with the shortcodes. Both change the same text field
 * (assets/js/cooked-layout-editor.js).
 *
 * @since 2.0.0
 */
class LayoutEditor {

    /**
     * Cooked's shortcodes, in groups: the blocks a layout is built from ('template'), the ones for
     * a direction step ('directions'), and the ones that show a recipe anywhere ('recipe').
     *
     * Each shortcode: icon, title, description, the shortcode to add or copy, and optional options
     * (attribute => [ what it does, its values ]) with an example. In a block, the values can be
     * choices ([ value => label ]), with true after them if several can be chosen; otherwise the
     * option takes any text. A shortcode with content between two tags is one block; its options
     * are those of the first tag.
     *
     * @param int $recipe_id Recipe ID, or 0 without a saved recipe.
     * @return array<string, array<string, mixed>>
     */
    public static function shortcodes( $recipe_id = 0 ) {
        $true_or_false = __( 'true or false', 'cooked' );
        $yes_no        = [
            'true'  => __( 'Yes', 'cooked' ),
            'false' => __( 'No', 'cooked' ),
        ];
        $sides         = [
            'left'  => __( 'Left', 'cooked' ),
            'right' => __( 'Right', 'cooked' ),
        ];
        $styles        = [
            'classic' => __( 'Classic', 'cooked' ),
            'modern'  => __( 'Modern', 'cooked' ),
        ];
        $gallery_navs  = [
            'dots'   => __( 'Dots', 'cooked' ),
            'thumbs' => __( 'Thumbnails', 'cooked' ),
            'false'  => __( 'Arrows only', 'cooked' ),
        ];
        $gallery_fits  = [
            'cover'   => __( 'Fill the frame', 'cooked' ),
            'contain' => __( 'Show the whole image', 'cooked' ),
        ];

        // [cooked-info] places these; add-ons add theirs through the filter (as on the classic tab).
        $info_names = apply_filters(
            'cooked_available_info_vars',
            [
                'author'          => __( 'Author', 'cooked' ),
                'prep_time'       => __( 'Prep Time', 'cooked' ),
                'rest_time'       => __( 'Rest Time', 'cooked' ),
                'cook_time'       => __( 'Cook Time', 'cooked' ),
                'total_time'      => __( 'Total Time', 'cooked' ),
                'difficulty'      => __( 'Difficulty', 'cooked' ),
                'servings'        => __( 'Servings Switcher', 'cooked' ),
                'servings_toggle' => __( 'Servings Toggle', 'cooked' ),
                'units'           => __( 'Measurement System Toggle', 'cooked' ),
                'units_dropdown'  => __( 'Measurement System Dropdown', 'cooked' ),
                'category'        => __( 'Category', 'cooked' ),
                'taxonomies'      => __( 'Taxonomies', 'cooked' ),
                'print'           => __( 'Print Mode', 'cooked' ),
                'cook_mode'       => __( 'Cook Mode', 'cooked' ),
                'fullscreen'      => __( 'Fullscreen (Cook Mode, as an icon)', 'cooked' ),
            ]
        );

        $blocks = [
            'cooked-info'        => [
                'icon'    => 'clock',
                'title'   => __( 'Recipe information', 'cooked' ),
                'desc'    => __( 'A row of details: author, times, difficulty, servings, category, and print and Cook Mode buttons.', 'cooked' ),
                'code'    => '[cooked-info]',
                'options' => [
                    'include' => [ __( 'Show only these details.', 'cooked' ), $info_names, true ],
                    'exclude' => [ __( 'Show every detail but these.', 'cooked' ), $info_names, true ], // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- A shortcode attribute, not a query argument.
                    'left'    => [ __( 'Details on the left of the row.', 'cooked' ), $info_names, true ],
                    'right'   => [ __( 'Details on the right of the row.', 'cooked' ), $info_names, true ],
                    'style'   => [ __( 'The look. Classic by default.', 'cooked' ), $styles ],
                ],
            ],
            'cooked-image'       => [
                'icon'  => 'image',
                'title' => __( 'Featured image', 'cooked' ),
                'desc'  => __( 'The recipe\'s featured image, if it has one.', 'cooked' ),
                'code'  => '[cooked-image]',
            ],
            'cooked-excerpt'     => [
                'icon'  => 'bars',
                'title' => __( 'Excerpt', 'cooked' ),
                'desc'  => __( 'The Recipe Excerpt from the Details tab.', 'cooked' ),
                'code'  => '[cooked-excerpt]',
            ],
            'cooked-ingredients' => [
                'icon'    => 'list',
                'title'   => __( 'Ingredients', 'cooked' ),
                'desc'    => __( 'The ingredient list from the Ingredients tab.', 'cooked' ),
                'code'    => '[cooked-ingredients]',
                'options' => [
                    'checkboxes'  => [ __( 'Checkboxes to tick off each ingredient. Shown by default.', 'cooked' ), $yes_no ],
                    'show_header' => [ __( 'An "Ingredients" heading above them. Hidden by default.', 'cooked' ), $yes_no ],
                    'style'       => [ __( 'The look. Classic by default.', 'cooked' ), $styles ],
                ],
            ],
            'cooked-directions'  => [
                'icon'    => 'directions',
                'title'   => __( 'Directions', 'cooked' ),
                'desc'    => __( 'The steps from the Directions tab.', 'cooked' ),
                'code'    => '[cooked-directions]',
                'options' => [
                    'numbers'      => [ __( 'Step numbers. Shown by default.', 'cooked' ), $yes_no ],
                    'show_header'  => [ __( 'A "Directions" heading above them. Hidden by default.', 'cooked' ), $yes_no ],
                    'style'        => [ __( 'The look. Classic by default.', 'cooked' ), $styles ],
                    'media'        => [
                        __( 'Where the photo and video of a step go. Below its text by default.', 'cooked' ),
                        [
                            'below' => __( 'Below the text', 'cooked' ),
                            'right' => __( 'To the right of the text', 'cooked' ),
                        ],
                    ],
                    'media_toggle' => [ __( 'A switch that lets visitors hide the photos and videos. Hidden by default.', 'cooked' ), $yes_no ],
                ],
            ],
            'cooked-columns'     => [
                'icon'    => 'list',
                'title'   => __( 'Ingredients and directions', 'cooked' ),
                'desc'    => __( 'Side by side where there is room for two columns.', 'cooked' ),
                'code'    => '[cooked-columns sticky="left"][cooked-ingredients show_header=true][cooked-directions show_header=true][/cooked-columns]',
                'options' => [
                    'sticky' => [ __( 'The column that is narrower and stays in view while you scroll.', 'cooked' ), $sides ],
                ],
            ],
            'cooked-notes'       => [
                'icon'    => 'pencil',
                'title'   => __( 'Notes', 'cooked' ),
                'desc'    => __( 'The Recipe Notes from the Details tab.', 'cooked' ),
                'code'    => '[cooked-notes]',
                'options' => [
                    'show_header' => [ __( 'A "Notes" heading above them. Hidden by default.', 'cooked' ), $yes_no ],
                ],
            ],
            'cooked-nutrition'   => [
                'icon'    => 'heart',
                'title'   => __( 'Nutrition', 'cooked' ),
                'desc'    => __( 'The Nutrition Facts label, when the Nutrition tab has values.', 'cooked' ),
                'code'    => '[cooked-nutrition]',
                'options' => [
                    'style'      => [ __( 'The label, or its key numbers with the label behind a button.', 'cooked' ), [ 'tiles' => __( 'Key numbers', 'cooked' ) ] ],
                    'show'       => [ __( 'The key numbers, in this order. Without it, the usual six.', 'cooked' ), \Cooked_Measurements::nutrient_names(), true ],
                    'full_label' => [ __( 'The button with the full label below the key numbers. Shown by default.', 'cooked' ), $yes_no ],
                    'float'      => [ __( 'Float the label so text wraps beside it.', 'cooked' ), $sides ],
                ],
            ],
            'cooked-gallery'     => [
                'icon'    => 'image',
                'title'   => __( 'Gallery', 'cooked' ),
                'desc'    => __( 'The gallery from the Gallery tab. Its style there is the default; these options override it.', 'cooked' ),
                'code'    => '[cooked-gallery]',
                'options' => [
                    'nav'             => [ __( 'Dots, thumbnails or arrows only.', 'cooked' ), $gallery_navs ],
                    'ratio'           => [ __( 'The shape of the slides.', 'cooked' ), \Cooked_Shortcodes::gallery_ratios() ],
                    'fit'             => [ __( 'Fill the frame (may crop) or show the whole image.', 'cooked' ), $gallery_fits ],
                    'width'           => [ __( 'Gallery width, in px or %.', 'cooked' ), '600px, 100%' ],
                    'loop'            => [ __( 'Go from the last image back to the first.', 'cooked' ), $yes_no ],
                    'allowfullscreen' => [ __( 'Open images full screen on click.', 'cooked' ), $yes_no ],
                ],
            ],
        ];

        // Cooked Pro's shortcodes.
        if ( shortcode_exists( 'cooked-sharing' ) ) {
            $blocks['cooked-sharing'] = [
                'icon'  => 'link',
                'title' => __( 'Sharing', 'cooked' ),
                'desc'  => __( 'Buttons to share the recipe.', 'cooked' ),
                'code'  => '[cooked-sharing]',
            ];
        }
        if ( shortcode_exists( 'cooked-next-previous' ) ) {
            $blocks['cooked-next-previous'] = [
                'icon'    => 'angle-right',
                'title'   => __( 'Next and previous recipe', 'cooked' ),
                'desc'    => __( 'Links to the recipes before and after this one.', 'cooked' ),
                'code'    => '[cooked-next-previous]',
                'options' => [
                    'show_image' => [ __( 'Their photos next to the links. Hidden by default.', 'cooked' ), $yes_no ],
                ],
            ];
        }

        $groups = [
            'template' => [
                'title' => __( 'Blocks', 'cooked' ),
                'items' => $blocks,
            ],
        ];

        if ( $recipe_id ) {
            $groups['recipe'] = [
                'title' => __( 'Show this recipe anywhere', 'cooked' ),
                'desc'  => __( 'Paste one into a post, a page or a widget.', 'cooked' ),
                'items' => [
                    'cooked-recipe'          => [
                        'icon'    => 'recipe-icon',
                        'title'   => __( 'Full recipe', 'cooked' ),
                        'desc'    => __( 'The whole recipe, laid out by its template.', 'cooked' ),
                        'code'    => '[cooked-recipe id="' . $recipe_id . '"]',
                        'options' => [
                            'layout' => [ __( 'Show it with another template. Without it, the recipe looks the same as on its own page.', 'cooked' ), implode( ', ', array_map( 'urldecode', array_map( 'strval', array_keys( Templates::names() ) ) ) ) ],
                        ],
                        'example' => '[cooked-recipe id="' . $recipe_id . '" layout="classic"]',
                    ],
                    'cooked-recipe-card'     => [
                        'icon'    => 'desktop',
                        'title'   => __( 'Recipe card', 'cooked' ),
                        'desc'    => __( 'A compact card linking to the recipe: image, title, author and excerpt.', 'cooked' ),
                        'code'    => '[cooked-recipe-card id="' . $recipe_id . '"]',
                        'options' => [
                            'style'        => [ __( 'Card style.', 'cooked' ), 'centered, modern, modern-centered' ],
                            'width'        => [ __( 'Card width, in px or %. Defaults to 100%.', 'cooked' ), '300px, 50%' ],
                            'hide_image'   => [ __( 'Hide the image.', 'cooked' ), $true_or_false ],
                            'hide_title'   => [ __( 'Hide the title.', 'cooked' ), $true_or_false ],
                            'hide_excerpt' => [ __( 'Hide the excerpt.', 'cooked' ), $true_or_false ],
                            'hide_author'  => [ __( 'Hide the author.', 'cooked' ), $true_or_false ],
                        ],
                        'example' => '[cooked-recipe-card id="' . $recipe_id . '" style="modern" width="300px"]',
                    ],
                    'cooked-jump-to-recipe'  => [
                        'icon'    => 'angle-down',
                        'title'   => __( 'Jump to Recipe button', 'cooked' ),
                        'desc'    => __( 'A button for the top of a post that shows the full recipe further down.', 'cooked' ),
                        'code'    => '[cooked-jump-to-recipe id="' . $recipe_id . '"]',
                        'options' => [
                            'id'   => [ __( 'The recipe to jump to. Leave it out to use the first recipe in the post.', 'cooked' ), __( 'a recipe ID', 'cooked' ) ],
                            'text' => [ __( 'The button text.', 'cooked' ), __( 'any text', 'cooked' ) ],
                        ],
                        'example' => '[cooked-jump-to-recipe id="' . $recipe_id . '" text="' . esc_attr__( 'Go to the recipe', 'cooked' ) . '"]',
                    ],
                    'cooked-print-recipe'    => [
                        'icon'    => 'print',
                        'title'   => __( 'Print button', 'cooked' ),
                        'desc'    => __( 'A button that opens the print view of the recipe.', 'cooked' ),
                        'code'    => '[cooked-print-recipe id="' . $recipe_id . '"]',
                        'options' => [
                            'id'   => [ __( 'The recipe to print. Leave it out to use the first recipe in the post.', 'cooked' ), __( 'a recipe ID', 'cooked' ) ],
                            'text' => [ __( 'The button text.', 'cooked' ), __( 'any text', 'cooked' ) ],
                        ],
                        'example' => '[cooked-print-recipe id="' . $recipe_id . '" text="' . esc_attr__( 'Print this recipe', 'cooked' ) . '"]',
                    ],
                    'cooked-roundup'         => [
                        'icon'    => 'list',
                        'title'   => __( 'Recipe roundup', 'cooked' ),
                        'desc'    => __( 'A numbered list of recipes, for a post such as “10 soups for cold days”. Search engines get the list as well.', 'cooked' ),
                        'code'    => '[cooked-roundup recipes="' . $recipe_id . ',101,102"]',
                        'options' => [
                            'recipes'      => [ __( 'The recipes, in this order. To add a note to a recipe, put it between [cooked-roundup] and [/cooked-roundup] instead, as in the example.', 'cooked' ), __( 'comma-separated recipe IDs', 'cooked' ) ],
                            'numbers'      => [ __( 'Set to false to hide the numbers.', 'cooked' ), $true_or_false ],
                            'hide_image'   => [ __( 'Hide the card images.', 'cooked' ), $true_or_false ],
                            'hide_excerpt' => [ __( 'Hide the card excerpts.', 'cooked' ), $true_or_false ],
                            'hide_author'  => [ __( 'Hide the card authors.', 'cooked' ), $true_or_false ],
                        ],
                        'example' => '[cooked-roundup][cooked-roundup-item id="' . $recipe_id . '"]' . esc_html__( 'My favorite.', 'cooked' ) . '[/cooked-roundup-item][cooked-roundup-item id="101"][/cooked-roundup]',
                    ],
                    'cooked-related-recipes' => [
                        'icon'    => 'link',
                        'title'   => __( 'Related recipes', 'cooked' ),
                        'desc'    => __( 'A grid of recipes that share a category, cuisine, cooking method, tag or diet with this one, in random order.', 'cooked' ),
                        'code'    => '[cooked-related-recipes id="' . $recipe_id . '"]',
                        'options' => [
                            'id'           => [ __( 'The recipe to match. Leave it out on a recipe page to use that recipe.', 'cooked' ), __( 'a recipe ID', 'cooked' ) ],
                            'include_ids'  => [ __( 'Recipes to pin at the start of the grid; related recipes fill the rest.', 'cooked' ), __( 'comma-separated recipe IDs', 'cooked' ) ],
                            'title'        => [ __( 'The heading above the grid.', 'cooked' ), __( 'any text', 'cooked' ) ],
                            'limit'        => [ __( 'How many recipes to show. Defaults to 4.', 'cooked' ), __( 'a number', 'cooked' ) ],
                            'columns'      => [ __( 'Grid columns. Defaults to 2.', 'cooked' ), __( 'a number', 'cooked' ) ],
                            'hide_image'   => [ __( 'Hide the card images.', 'cooked' ), $true_or_false ],
                            'hide_excerpt' => [ __( 'Hide the card excerpts.', 'cooked' ), $true_or_false ],
                            'hide_author'  => [ __( 'Hide the card authors.', 'cooked' ), $true_or_false ],
                            'match_*'      => [ __( 'Set one to false to ignore that taxonomy: match_categories, match_cuisines, match_cooking_methods, match_tags, match_diets.', 'cooked' ), $true_or_false ],
                        ],
                        'example' => '[cooked-related-recipes id="' . $recipe_id . '" include_ids="101,102" limit="4" columns="2" title="' . esc_attr__( 'You May Also Like', 'cooked' ) . '"]',
                    ],
                ],
            ];
        }

        $timer_tag            = shortcode_exists( 'cooked-timer' ) ? 'cooked-timer' : 'timer';
        $groups['directions'] = [
            'title' => __( 'Add a timer to a direction', 'cooked' ),
            'desc'  => __( 'Paste it into the text of a step.', 'cooked' ),
            'items' => [
                $timer_tag => [
                    'icon'    => 'clock',
                    'title'   => __( 'Timer', 'cooked' ),
                    'desc'    => __( 'A link in the text that starts a cooking timer. Use it inside a direction step.', 'cooked' ),
                    'code'    => '[' . $timer_tag . ' minutes="5"]' . __( '5 minutes', 'cooked' ) . '[/' . $timer_tag . ']',
                    'options' => [
                        'hours'   => [ __( 'Timer length; combine with minutes and seconds.', 'cooked' ), __( 'a number', 'cooked' ) ],
                        'minutes' => [ __( 'Timer length; combine with hours and seconds.', 'cooked' ), __( 'a number', 'cooked' ) ],
                        'seconds' => [ __( 'Timer length; combine with hours and minutes.', 'cooked' ), __( 'a number', 'cooked' ) ],
                        'desc'    => [ __( 'What the timer is for, shown with it. Defaults to the linked text.', 'cooked' ), __( 'any text', 'cooked' ) ],
                    ],
                    'example' => '[' . $timer_tag . ' minutes="20" desc="' . esc_attr__( 'Boil the pasta', 'cooked' ) . '"]' . __( '20 minutes', 'cooked' ) . '[/' . $timer_tag . ']',
                ],
            ],
        ];

        /**
         * Filters the shortcodes of the recipe editor's Layout and Directions tabs and the Templates
         * screen. The items of the 'template' group, keyed by shortcode tag, are the blocks of a
         * layout. See LayoutEditor::shortcodes() for what an item has.
         *
         * @since 2.0.0
         * @param array<string, array<string, mixed>> $groups    Groups, each with a title, a description and items.
         * @param int                                 $recipe_id Recipe ID, or 0 without a saved recipe.
         */
        return apply_filters( 'cooked_recipe_editor_shortcodes', $groups, $recipe_id );
    }

    /**
     * Prints the editor.
     *
     * @param string      $content   Layout.
     * @param string      $editor_id ID of the text field.
     * @param string      $name      Name of the text field.
     * @param string|null $dark_mode Dark mode of the screen, or null for the recipe editor's.
     * @return void
     */
    public static function render( $content, $editor_id, $name, $dark_mode = null ) {
        // cooked-layout-editor.js starts it when the shortcodes are shown, so that the visual editor does not
        // rewrite a layout that is only opened and saved.
        $tinymce = [ 'wp_skip_init' => true ];
        if ( ! \Cooked_Admin_Enqueues::use_classic_ui() ) {
            $tinymce['content_style'] = \Cooked_Admin_Enqueues::recipe_editor_content_style( true, $dark_mode );
        }

        // Every character that esc_attr() would treat as HTML is escaped as JSON.
        $blocks = wp_json_encode( self::shortcodes()['template']['items'] ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
        $add_id = $editor_id . '-add';
        ?>
        <div class="cooked-layout-editor" data-editor="<?php echo esc_attr( $editor_id ); ?>" data-blocks="<?php echo esc_attr( (string) $blocks ); ?>">
            <div class="cooked-layout-bar">
                <div class="cooked-layout-views" role="group" aria-label="<?php esc_attr_e( 'Editor view', 'cooked' ); ?>">
                    <button type="button" data-view="blocks" aria-pressed="true"><?php esc_html_e( 'Blocks', 'cooked' ); ?></button>
                    <button type="button" data-view="shortcodes" aria-pressed="false"><?php esc_html_e( 'Shortcodes', 'cooked' ); ?></button>
                </div>
                <p class="cooked-layout-hint"><?php esc_html_e( "Drag to reorder and hide what you don't need. Hidden blocks are left out when you save; Add block brings them back.", 'cooked' ); ?></p>
            </div>

            <div class="cooked-layout-blocks">
                <ul class="cooked-layout-list" aria-label="<?php esc_attr_e( 'Blocks', 'cooked' ); ?>"></ul>
                <button type="button" class="button cooked-layout-add" aria-expanded="false" aria-controls="<?php echo esc_attr( $add_id ); ?>"><i class="cooked-icon cooked-icon-plus" aria-hidden="true"></i> <?php esc_html_e( 'Add block', 'cooked' ); ?></button>
                <ul class="cooked-layout-choices" id="<?php echo esc_attr( $add_id ); ?>" aria-label="<?php esc_attr_e( 'Add block', 'cooked' ); ?>" hidden></ul>
                <p class="screen-reader-text cooked-layout-status" role="status"></p>
            </div>

            <div class="cooked-layout-shortcodes" hidden>
                <?php
                wp_editor(
                    wp_specialchars_decode( $content ),
                    $editor_id,
                    [
                        'media_buttons' => false,
                        'wpautop'       => false,
                        'editor_height' => 400,
                        'textarea_name' => $name,
                        'tinymce'       => $tinymce,
                    ]
                );
                ?>
            </div>
        </div>
        <?php
    }
}
