<?php
/**
 * Recipe editor: Nutrition tab, classic layout
 *
 * Included by cooked_render_recipe_fields(), which provides $post_id and $recipe_settings. Field
 * names and IDs match the new layout (frame/recipe-nutrition.php).
 *
 * @package     Cooked
 * @subpackage  Admin
 * @since       2.0.0
 */

defined( 'ABSPATH' ) || exit;

?>

<div class="recipe-setting-block">
    <h3 class="cooked-settings-title cooked-bm-10"><?php esc_html_e( 'Nutrition Information', 'cooked' ); ?></h3>
    <div class="cooked-clearfix">
        <div class="cooked-setting-column-12">

            <?php
            $cooked_nutrition_groups = Cooked_Measurements::nutrition_facts();

            $cooked_nut_loops = 0;
            foreach ( $cooked_nutrition_groups as $cooked_nutrition_facts ) :
                foreach ( $cooked_nutrition_facts as $cooked_slug => $cooked_nf ) :

                    ++$cooked_nut_loops;
                    if ( 1 === $cooked_nut_loops ) :
                                    echo '<p class="cooked-measurement-inputs">';
endif;
                    echo '<span class="cooked-measurement-column">';
                        echo '<label for="' . esc_attr( $cooked_slug ) . '" class="cooked-nutrition-label">' . esc_html( $cooked_nf['name'] ) . '</label>';
                        echo '<input type="' . esc_attr( $cooked_nf['type'] ) . '"' . ( 'number' === $cooked_nf['type'] ? ' step="any"' : '' ) . ' placeholder="--" name="_recipe_settings[nutrition][' . esc_attr( $cooked_slug ) . ']" id="' . esc_attr( $cooked_slug ) . '" value="' . ( isset( $recipe_settings['nutrition'][ $cooked_slug ] ) ? esc_attr( $recipe_settings['nutrition'][ $cooked_slug ] ) : '' ) . '" />';
                    echo '</span>';
                    if ( 2 === $cooked_nut_loops ) :
                                    echo '</p>';
                                    $cooked_nut_loops = 0;
endif;
                    if ( isset( $cooked_nf['subs'] ) ) :
                        foreach ( $cooked_nf['subs'] as $cooked_sub_slug => $cooked_sub_nf ) :
                            ++$cooked_nut_loops;
                            if ( 1 === $cooked_nut_loops ) :
                                            echo '<p class="cooked-measurement-inputs">';
endif;
                            echo '<span class="cooked-measurement-column">';
                                echo '<label for="' . esc_attr( $cooked_sub_slug ) . '" class="cooked-nutrition-label">' . esc_html( $cooked_sub_nf['name'] ) . '</label>';
                                echo '<input type="' . esc_attr( $cooked_sub_nf['type'] ) . '"' . ( 'number' === $cooked_nf['type'] ? ' step="any"' : '' ) . ' placeholder="--" name="_recipe_settings[nutrition][' . esc_attr( $cooked_sub_slug ) . ']" id="' . esc_attr( $cooked_sub_slug ) . '" value="' . ( isset( $recipe_settings['nutrition'][ $cooked_sub_slug ] ) ? esc_attr( $recipe_settings['nutrition'][ $cooked_sub_slug ] ) : '' ) . '" />';
                            echo '</span>';
                            if ( 2 === $cooked_nut_loops ) :
                                            echo '</p>';
                                            $cooked_nut_loops = 0;
endif;
                        endforeach;
                    endif;
                endforeach;
            endforeach;

            ?>
        </div>
        <div class="cooked-setting-column-12">
            <?php do_action( 'cooked_before_nutrition_information', $post_id ); ?>

            <?php include COOKED_DIR . 'templates/admin/parts/nutrition-label.php'; ?>
        </div>
    </div>
</div>

<input type="hidden" name="_recipe_settings[nutrition][etag]" value="<?php echo ! empty( $recipe_settings['nutrition']['etag'] ) ? esc_attr( $recipe_settings['nutrition']['etag'] ) : ''; ?>" />

