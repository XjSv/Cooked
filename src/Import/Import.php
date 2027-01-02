<?php
/**
 * Register Import
 *
 * @package     Cooked
 * @subpackage  Import
 * @since       1.8.2
 */

namespace Cooked\Import;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Import Class
 *
 * This class handles the import of recipes from other plugins.
 *
 * @since 1.8.2
 */
class Import {

    /**
     * Meta key of an imported recipe's source: the importer and the other plugin's recipe ID, such as "wp_recipe_maker:123".
     */
    const SOURCE_META_KEY = '_cooked_import_source';

    /**
     * Registers the import settings hooks.
     */
    public function __construct() {
        add_action( 'admin_init', [ &$this, 'init' ] );
        add_action( 'init', [ &$this, 'init' ] );
    }

    /**
     * Registers the import settings with the Settings API.
     *
     * @return void
     */
    public static function init() {
        register_setting( 'cooked_import_group', 'cooked_import', [ 'sanitize_callback' => [ 'Cooked_Import', 'sanitize_saved_flag' ] ] );
        register_setting( 'cooked_import_group', 'cooked_import_saved', [ 'sanitize_callback' => [ 'Cooked_Import', 'sanitize_saved_flag' ] ] );
    }

    /**
     * Sanitizes the "import saved" flag.
     *
     * @param mixed $value Submitted value.
     * @return bool
     */
    public static function sanitize_saved_flag( $value ) {
        return rest_sanitize_boolean( $value );
    }

    /**
     * The Import tabs (one per importer) and their fields.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function tabs_fields() {
        $Cooked_Delicious_Recipes          = new \Cooked_Delicious_Recipes();
        $delicious_recipes                 = $Cooked_Delicious_Recipes::get_recipes();
        $cooked_delicious_recipes_imported = get_option( 'cooked_delicious_recipes_imported', false );

        $Cooked_Recipe_Maker_Recipes     = new \Cooked_Recipe_Maker_Recipes();
        $wp_recipe_maker_recipes         = $Cooked_Recipe_Maker_Recipes::get_recipes();
        $cooked_wp_recipe_maker_imported = get_option( 'cooked_wp_recipe_maker_imported', false );

        $import_tabs = [];
        if ( ! empty( $delicious_recipes ) ) {
            $total = count( $delicious_recipes );

            /* translators: for displaying singular or plural versions depending on the number of recipes. */
            $html_desc      = sprintf( esc_html( _n( 'There is %1$s recipe that should be imported from %2$s.', 'There are %1$s recipes that should be imported from %2$s.', $total, 'cooked' ) ), '<strong>' . number_format( $total ) . '</strong>', '<strong>WP Delicious (formerly Delicious Recipes)</strong>' );
            $html_desc     .= '<br>';
            $html_desc     .= __( 'Before you begin, please make sure you <b>backup your database</b> in case something goes wrong.', 'cooked' );
            $html_desc     .= '<br>';
            $html_desc     .= __( 'Click the button below to import these recipes. Here is what will happen to your recipes:', 'cooked' );
            $html_desc     .= '<ul class="cooked-admin-ul">';
                $html_desc .= '<li>' . __( 'Recipes will be imported with the <b>\'Draft\'</b> status.', 'cooked' ) . '</li>';
                $html_desc .= '<li>' . __( 'Comments and ratings data will also be imported (ratings are available in Cooked Pro).', 'cooked' ) . '</li>';
                $html_desc .= '<li>' . __( 'After the import is complete, you can bulk edit the recipes and change their status to <b>\'Published\'</b>.', 'cooked' ) . '</li>';
                $html_desc .= '<li>' . __( 'The existing WP Delicious recipes and data will not be modified or deleted.', 'cooked' ) . '</li>';
                $html_desc .= '<li>' . __( 'Certain data that is not suppoted by Cooked will not be imported (such as Cooking Temp, Estimated Cost, Recipe Keywords, etc).', 'cooked' ) . '</li>';
                $html_desc .= '<li>' . __( 'You can run the import multiple times, but keep in mind that duplicate recipes will be created.', 'cooked' ) . '</li>';
                $html_desc .= '<li>' . __( 'Posts keep showing the old recipes. After the import, use <b>Update Posts</b> on this screen to show the new ones instead.', 'cooked' ) . '</li>';
            $html_desc     .= '</ul>';

            if ( $total > 2000 ) {
                $html_desc .= '<p class="cooked-import-note"><strong>' . __( 'Wow, you have a lot of recipes!', 'cooked' ) . '</strong><br><em style="color:#333;">' . __( 'It is definitely recommended that you get yourself a cup of coffee or tea after clicking this button.', 'cooked' ) . '</em></p>';
            } else {
                $html_desc .= '<p class="cooked-import-note"><strong>' . __( 'Note:', 'cooked' ) . '</strong> ' . __( 'The more recipes you have, the longer this will take.', 'cooked' ) . '</p>';
            }

            if ( $total > 0 ) {
                $import_tabs['delicious_recipes_import'] = [
                    'name'   => __( 'WP Delicious - Import', 'cooked' ),
                    'icon'   => 'migrate',
                    'fields' => [
                        'cooked_import_button' => [
                            'title'       => 'WP Delicious (formerly Delicious Recipes) <i class="cooked-icon cooked-icon-angle-right"></i> Cooked',
                            'desc'        => $html_desc,
                            'type'        => 'import_button',
                            'total'       => $total,
                            'import_type' => $Cooked_Delicious_Recipes->import_type,
                        ],
                    ],
                ];
            }
        } else {
            $import_tabs['no_delicious_recipes'] = [
                'name'   => __( 'WP Delicious - Import', 'cooked' ),
                'icon'   => 'migrate',
                'fields' => [
                    'cooked_no_delicious_recipes' => [
                        'title'       => 'WP Delicious (formerly Delicious Recipes)',
                        'desc'        => '',
                        'type'        => 'message',
                        'message'     => __( 'No recipes were found in WP Delicious. If you add recipes there, they will appear here ready to import.', 'cooked' ),
                        'empty_state' => 'migrate',
                    ],
                ],
            ];
        }

        if ( ! empty( $wp_recipe_maker_recipes ) ) {
            $total = count( $wp_recipe_maker_recipes );

            /* translators: for displaying singular or plural versions depending on the number of recipes. */
            $html_desc      = sprintf( esc_html( _n( 'There is %1$s recipe that should be imported from %2$s.', 'There are %1$s recipes that should be imported from %2$s.', $total, 'cooked' ) ), '<strong>' . number_format( $total ) . '</strong>', '<strong>WP Recipe Maker</strong>' );
            $html_desc     .= '<br>';
            $html_desc     .= __( 'Before you begin, please make sure you <b>backup your database</b> in case something goes wrong.', 'cooked' );
            $html_desc     .= '<br>';
            $html_desc     .= __( 'Click the button below to import these recipes. Here is what will happen to your recipes:', 'cooked' );
            $html_desc     .= '<ul class="cooked-admin-ul">';
                $html_desc .= '<li>' . __( 'Recipes will be imported with the <b>\'Draft\'</b> status.', 'cooked' ) . '</li>';
                $html_desc .= '<li>' . __( 'Comments and ratings data will also be imported (ratings are available in Cooked Pro).', 'cooked' ) . '</li>';
                $html_desc .= '<li>' . __( 'The difficulty level will be set to <b>Beginner</b> since it is not supported by WP Recipe Maker.', 'cooked' ) . '</li>';
                $html_desc .= '<li>' . __( 'After the import is complete, you can bulk edit the recipes and change their status to <b>\'Published\'</b>.', 'cooked' ) . '</li>';
                $html_desc .= '<li>' . __( 'The existing WP Recipe Maker and data will not be modified or deleted.', 'cooked' ) . '</li>';
                $html_desc .= '<li>' . __( 'Certain data that is not suppoted by Cooked will not be imported (such as Cooking Temp, Estimated Cost, Recipe Keywords, etc).', 'cooked' ) . '</li>';
                $html_desc .= '<li>' . __( 'You can run the import multiple times, but keep in mind that duplicate recipes will be created.', 'cooked' ) . '</li>';
                $html_desc .= '<li>' . __( 'Posts keep showing the old recipes. After the import, use <b>Update Posts</b> on this screen to show the new ones instead.', 'cooked' ) . '</li>';
            $html_desc     .= '</ul>';

            if ( $total > 2000 ) {
                $html_desc .= '<p class="cooked-import-note"><strong>' . __( 'Wow, you have a lot of recipes!', 'cooked' ) . '</strong><br><em style="color:#333;">' . __( 'It is definitely recommended that you get yourself a cup of coffee or tea after clicking this button.', 'cooked' ) . '</em></p>';
            } else {
                $html_desc .= '<p class="cooked-import-note"><strong>' . __( 'Note:', 'cooked' ) . '</strong> ' . __( 'The more recipes you have, the longer this will take.', 'cooked' ) . '</p>';
            }

            if ( $total > 0 ) {
                $import_tabs['wp_recipe_maker_import'] = [
                    'name'   => __( 'WP Recipe Maker - Import', 'cooked' ),
                    'icon'   => 'migrate',
                    'fields' => [
                        'cooked_import_button' => [
                            'title'       => 'WP Recipe Maker <i class="cooked-icon cooked-icon-angle-right"></i> Cooked',
                            'desc'        => $html_desc,
                            'type'        => 'import_button',
                            'total'       => $total,
                            'import_type' => $Cooked_Recipe_Maker_Recipes->import_type,
                        ],
                    ],
                ];
            }
        } else {
            $import_tabs['no_wp_recipe_maker_recipes'] = [
                'name'   => __( 'WP Recipe Maker - Import', 'cooked' ),
                'icon'   => 'migrate',
                'fields' => [
                    'cooked_no_wp_recipe_maker_recipes' => [
                        'title'       => 'WP Recipe Maker',
                        'desc'        => '',
                        'type'        => 'message',
                        'message'     => __( 'No recipes were found in WP Recipe Maker. If you add recipes there, they will appear here ready to import.', 'cooked' ),
                        'empty_state' => 'migrate',
                    ],
                ],
            ];
        }

        if ( PostEmbeds::has_sources() ) {
            $html_desc      = __( 'Your posts can still show recipes with the blocks and shortcodes of WP Recipe Maker or WP Delicious. Replace them with the recipes that you imported into Cooked.', 'cooked' );
            $html_desc     .= '<ul class="cooked-admin-ul">';
                $html_desc .= '<li>' . __( 'First you see the posts, and you choose which ones to change.', 'cooked' ) . '</li>';
                $html_desc .= '<li>' . __( 'Only recipes that are <b>published</b> in Cooked are used, so that visitors never see an empty spot.', 'cooked' ) . '</li>';
                $html_desc .= '<li>' . __( 'Recipes, jump and print buttons, nutrition labels and roundups are replaced. A template, title or photo that was set in the post itself is not kept.', 'cooked' ) . '</li>';
                $html_desc .= '<li>' . __( 'The old version of each post is kept as a revision, which you can restore in the post. If your site keeps only a few revisions, later changes to the post remove it, so make a backup first.', 'cooked' ) . '</li>';
            $html_desc     .= '</ul>';

            $import_tabs['update_posts'] = [
                'name'   => __( 'Update Posts', 'cooked' ),
                'icon'   => 'migrate',
                'fields' => [
                    'cooked_update_posts' => [
                        'title' => __( 'Show the Imported Recipes in Your Posts', 'cooked' ),
                        'desc'  => $html_desc,
                        'type'  => 'update_posts',
                    ],
                ],
            ];
        }

        // CSV Import Tab.
        $html_desc      = __( 'Import recipes from a CSV file. Your CSV file should include the following columns:', 'cooked' );
        $html_desc     .= '<ul class="cooked-admin-ul">';
        $html_desc     .= '<li><strong>title</strong> - ' . __( 'Recipe title (required)', 'cooked' ) . '</li>';
        $html_desc     .= '<li><strong>excerpt</strong> - ' . __( 'Excerpt/description', 'cooked' ) . '</li>';
        $html_desc     .= '<li><strong>seo_description</strong> - ' . __( 'SEO description (defaults to the excerpt)', 'cooked' ) . '</li>';
        $html_desc     .= '<li><strong>prep_time</strong> - ' . __( 'Prep time in minutes', 'cooked' ) . '</li>';
        $html_desc     .= '<li><strong>rest_time</strong> - ' . __( 'Rest time in minutes', 'cooked' ) . '</li>';
        $html_desc     .= '<li><strong>cook_time</strong> - ' . __( 'Cook time in minutes', 'cooked' ) . '</li>';
        $html_desc     .= '<li><strong>total_time</strong> - ' . __( 'Total time in minutes (defaults to prep + rest + cook time)', 'cooked' ) . '</li>';
        $html_desc     .= '<li><strong>difficulty_level</strong> - ' . __( 'Difficulty level (1=Beginner, 2=Intermediate, 3=Advanced)', 'cooked' ) . '</li>';
        $html_desc     .= '<li style="line-height: 1.6;"><strong>ingredients</strong> - ' . __( 'Ingredients, separated by pipe <code>(|)</code>. <br>Format: <code>"amount|measurement|name"</code> or <code>"name"</code> for simple ingredients.<br>Add substitutions with double pipe <code>(||)</code>: <code>"amount|measurement|name||sub_amount|sub_measurement|sub_name"</code>. Add more with another double pipe.', 'cooked' ) . '<br>' . __( 'Without a measurement, leave it blank: <code>"4||Eggs"</code>.', 'cooked' ) . '</li>';
        $html_desc     .= '<li><strong>directions</strong> - ' . __( 'Directions/instructions, separated by pipe <code>(|)</code>', 'cooked' ) . '</li>';
        $html_desc     .= '<li><strong>notes</strong> - ' . __( 'Notes', 'cooked' ) . '</li>';
        $html_desc     .= '<li><strong>servings</strong> - ' . __( 'Number of servings', 'cooked' ) . '</li>';
        $html_desc     .= '<li><strong>calories</strong> - ' . __( 'Calories per serving', 'cooked' ) . '</li>';
            $html_desc .= '<li><strong>categories</strong> - ' . __( 'Categories, separated by comma', 'cooked' ) . '</li>';
		if ( defined( 'COOKED_PRO_VERSION' ) ) {
			$html_desc .= '<li><strong>cuisine</strong> - ' . __( 'Cuisine, separated by comma', 'cooked' ) . '</li>';
			$html_desc .= '<li><strong>cooking_method</strong> - ' . __( 'Cooking method, separated by comma', 'cooked' ) . '</li>';
			$html_desc .= '<li><strong>tags</strong> - ' . __( 'Tags, separated by comma', 'cooked' ) . '</li>';
			$html_desc .= '<li><strong>diet</strong> - ' . __( 'Restricted diet type (Schema.org RestrictedDiet), separated by comma', 'cooked' ) . '</li>';
		}
            $html_desc .= '</ul>';
        $html_desc     .= '<p class="cooked-import-note"><strong>' . __( 'Note:', 'cooked' ) . '</strong> ' . __( 'Recipes will be imported with the <b>\'Draft\'</b> status. After the import is complete, you can bulk edit the recipes and change their status to <b>\'Published\'</b>.', 'cooked' ) . '</p>';

        $import_tabs['csv_import'] = [
            'name'   => __( 'CSV Import', 'cooked' ),
            'icon'   => 'migrate',
            'fields' => [
                'cooked_csv_import' => [
                    'title' => __( 'Import Recipes via CSV', 'cooked' ),
                    'desc'  => $html_desc,
                    'type'  => 'csv_upload',
                ],
            ],
        ];

        $import_tabs['more_imports_coming_soon'] = [
            'name'   => __( 'More Imports are Coming Soon...', 'cooked' ),
            'icon'   => 'migrate',
            'fields' => [
                'cooked_more_imports_coming_soon' => [
                    'title'   => 'More Imports are Coming Soon...',
                    'desc'    => '',
                    'type'    => 'message',
                    'message' => 'More Imports are Coming Soon...',
                ],
            ],
        ];

        return apply_filters( 'cooked_import_tabs_fields', $import_tabs );
    }

    /**
     * Renders the "Begin Import" button and progress bar for an importer.
     *
     * @param string               $name          Field key.
     * @param mixed                $field_options Unused.
     * @param mixed                $color         Unused.
     * @param array<string, mixed> $field         Field definition.
     * @return void
     */
    public static function field_import_button( $name, $field_options, $color, $field ) {
        $total       = $field['total'];
        $import_type = $field['import_type'];

        if ( $total > 0 ) {
            echo '<p>';
                echo '<input type="button" class="button-secondary cooked-import-button" data-import-type="' . esc_attr( $import_type ) . '" name="begin_cooked_migration" value="' . esc_attr__( 'Begin Import', 'cooked' ) . '">';
            echo '</p>';
            echo '<p>';
                echo '<span class="cooked-progress cooked-import-progress"><span class="cooked-progress-bar"></span></span><span class="cooked-progress-text cooked-import-progress-text">0 / ' . esc_html( $total ) . '</span>';
            echo '</p>';
            echo '<p class="cooked-batch-errors" role="alert" style="display:none; color:#d63638;"></p>';
            echo '<div class="cooked-import-warnings" role="status" style="display:none;"></div>';
            echo '<p class="cooked-batch-completed cooked-import-completed"><strong>Import Complete!</strong> You can now <a href="' . esc_url( add_query_arg( [ 'page' => 'cooked_import' ], esc_url( admin_url( 'admin.php' ) ) ) ) . '">' . esc_html__( 'reload', 'cooked' ) . '</a> the import screen.</p>';
        }
    }

    /**
     * Renders the list of posts that show another plugin's recipes. The script fills it.
     *
     * @since 2.0.0
     * @param string $name Field key.
     * @return void
     */
    public static function field_update_posts( $name ) {
        echo '<div class="cooked-update-posts">';
            echo '<p><input type="button" class="button-secondary cooked-find-posts" value="' . esc_attr__( 'Find Posts', 'cooked' ) . '"></p>';
            echo '<p class="cooked-update-posts-status" role="status"></p>';
            echo '<div class="cooked-update-posts-results" style="display:none;">';
                echo '<p><label><input type="checkbox" class="cooked-update-posts-all"> ' . esc_html__( 'Select all', 'cooked' ) . '</label></p>';
                echo '<ul class="cooked-update-posts-list" aria-labelledby="' . esc_attr( \Cooked_Settings::title_id( $name ) ) . '"></ul>';
                echo '<p><input type="button" class="button-primary cooked-replace-posts" value="' . esc_attr__( 'Replace in Selected Posts', 'cooked' ) . '"></p>';
            echo '</div>';
        echo '</div>';
    }

    /**
     * Outputs a message field. A field flagged `empty_state` (an importer with nothing to
     * import) reads as an empty state rather than a lone sentence.
     *
     * @param string               $name          Field key.
     * @param mixed                $field_options Unused.
     * @param mixed                $color         Unused.
     * @param array<string, mixed> $field         Field definition.
     * @return void
     */
    public static function field_message( $name, $field_options, $color, $field ) {
        if ( ! empty( $field['empty_state'] ) ) {
            $icon = is_string( $field['empty_state'] ) ? $field['empty_state'] : 'migrate';
            echo '<div class="cooked-import-empty">';
                echo '<span class="cooked-import-empty-icon" aria-hidden="true"><i class="cooked-icon cooked-icon-' . esc_attr( $icon ) . '"></i></span>';
                echo '<div class="cooked-import-empty-body">';
                    echo '<p class="cooked-import-empty-title">' . esc_html__( 'Nothing to import yet', 'cooked' ) . '</p>';
                    echo '<p>' . wp_kses_post( $field['message'] ) . '</p>';
                echo '</div>';
            echo '</div>';
            return;
        }

        echo '<p>' . wp_kses_post( $field['message'] ) . '</p>';
    }

    /**
     * Renders the CSV upload form and the sample files.
     *
     * @param string $name Field key.
     * @return void
     */
    public static function field_csv_upload( $name ) {
        $samples = [
            'recipes-small.csv'  => __( 'Small (1 recipe)', 'cooked' ),
            'recipes-medium.csv' => __( 'Medium (3 recipes)', 'cooked' ),
            'recipes-large.csv'  => __( 'Large (10 recipes)', 'cooked' ),
        ];
        $links   = [];
        foreach ( $samples as $file => $label ) {
            // Downloads; in the admin frame a click opens a preview instead (cooked-admin-app.js).
            $links[] = '<a href="' . esc_url( COOKED_URL . 'sample-data/' . $file ) . '" class="cooked-csv-sample" download="' . esc_attr( $file ) . '">' . esc_html( $label ) . '</a>';
        }
        $label = \Cooked\Admin\Enqueues::use_classic_ui() ? __( 'Download sample CSV files:', 'cooked' ) : __( 'Preview a sample CSV file:', 'cooked' );
        echo '<p class="cooked-import-note cooked-csv-samples"><strong>' . esc_html( $label ) . '</strong> ' . implode( ', ', $links ) . '</p>';  // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
        echo '<form id="cooked-csv-import-form" enctype="multipart/form-data">';
        echo '<p>';
        echo '<input type="file" id="cooked-csv-file" name="csv_file" accept=".csv" required aria-labelledby="' . esc_attr( \Cooked_Settings::title_id( $name ) ) . '">';
        echo '</p>';
        echo '<p>';
        echo '<input id="cooked-csv-import-button" type="button" class="button-primary" value="' . esc_attr__( 'Upload and Import CSV', 'cooked' ) . '">';
        echo '</p>';
        echo '<p>';
        echo '<span id="cooked-csv-import-progress" class="cooked-progress"><span class="cooked-progress-bar"></span></span><span id="cooked-csv-import-progress-text" class="cooked-progress-text"></span>';
        echo '</p>';
        echo '<p id="cooked-csv-import-completed" style="display:none;"><strong>' . esc_html__( 'Import Complete!', 'cooked' ) . '</strong> ' . esc_html__( 'You can now', 'cooked' ) . ' <a href="' . esc_url( add_query_arg( [ 'page' => 'cooked_import' ], admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'reload', 'cooked' ) . '</a> ' . esc_html__( 'the import screen or', 'cooked' ) . ' <a href="' . esc_url( admin_url( 'edit.php?post_type=cp_recipe' ) ) . '">' . esc_html__( 'view your recipes', 'cooked' ) . '</a>.</p>';
        echo '<div id="cooked-csv-import-errors" style="display:none; color: #d63638; margin-top: 10px;"></div>';
        echo '<div class="cooked-import-warnings" role="status" style="display:none;"></div>';
        echo '</form>';
    }

    /**
     * Copies the comments of another plugin's recipe to an imported recipe.
     *
     * @since 2.0.0
     * @param int $from_id The other plugin's recipe ID.
     * @param int $to_id   The imported recipe ID.
     * @return void
     */
    public static function copy_comments( $from_id, $to_id ) {
        $new_ids = [];

        // By ID, so that a comment is copied before its replies.
        $comments = get_comments(
            [
                'post_id' => $from_id,
                'orderby' => 'comment_ID',
                'order'   => 'ASC',
            ]
        );

        foreach ( $comments as $comment ) {
            $new_ids[ (int) $comment->comment_ID ] = (int) wp_insert_comment(
                [
                    'comment_post_ID'      => $to_id,
                    'comment_author'       => $comment->comment_author,
                    'comment_author_email' => $comment->comment_author_email,
                    'comment_author_url'   => $comment->comment_author_url,
                    'comment_content'      => $comment->comment_content,
                    'comment_type'         => $comment->comment_type,
                    'comment_parent'       => $new_ids[ (int) $comment->comment_parent ] ?? 0,
                    'user_id'              => (int) $comment->user_id,
                    'comment_author_IP'    => $comment->comment_author_IP,
                    'comment_agent'        => $comment->comment_agent,
                    'comment_date'         => $comment->comment_date,
                    'comment_approved'     => $comment->comment_approved,
                ]
            );
        }
    }

    /**
     * Saves the ratings in approved comments as votes for an imported recipe, in the format of Cooked Pro.
     *
     * @since 2.0.0
     * @param int[]  $post_ids   The posts with the comments.
     * @param int    $recipe_id  The imported recipe ID.
     * @param string $rating_key The comment meta key that holds a rating.
     * @return void
     */
    public static function import_votes( $post_ids, $recipe_id, $rating_key ) {
        $votes    = [];
        $comments = get_comments(
            [
                'post__in' => $post_ids,
                'status'   => 'approve',
                'orderby'  => 'comment_ID',
                'order'    => 'ASC',
            ]
        );

        foreach ( $comments as $comment ) {
            $rating = (float) get_comment_meta( $comment->comment_ID, $rating_key, true );
            if ( $rating <= 0 ) {
                continue;
            }

            // A member has one vote, the latest. A guest's ID is 12 hex characters with a letter, as in Cooked Pro.
            $voter_id           = (int) $comment->user_id > 0 ? (int) $comment->user_id : 'a' . substr( bin2hex( random_bytes( 6 ) ), 1 );
            $votes[ $voter_id ] = max( 1, min( 5, (int) round( $rating ) ) );
        }

        update_post_meta( $recipe_id, '_recipe_rating', $votes ? number_format( array_sum( $votes ) / count( $votes ), 1 ) : 0 );

        if ( $votes ) {
            $thumbs_up = count(
                array_filter(
                    $votes,
                    function ( $vote ) {
                        return $vote >= 3;
                    }
                )
            );
            update_post_meta( $recipe_id, '_recipe_votes', $votes );
            update_post_meta( $recipe_id, '_recipe_thumbs_up', $thumbs_up );
            update_post_meta( $recipe_id, '_recipe_thumbs_down', count( $votes ) - $thumbs_up );
        }
    }
}
