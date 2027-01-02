<?php
/**
 * Recipe editor: the Nutrition Facts label preview, filled in from the Nutrition tab's fields by
 * init_nutrition_facts() (cooked-admin-functions.js). Shared by both layouts' Nutrition tab.
 *
 * Expects $cooked_nutrition_groups (Cooked_Measurements::nutrition_facts()) from the including template.
 *
 * @package     Cooked
 * @subpackage  Admin
 * @since       2.0.0
 */

defined( 'ABSPATH' ) || exit;

global $_cooked_settings;

$cooked_nut_classic = isset( $_cooked_settings['nutrition_style'] ) && 'classic' === $_cooked_settings['nutrition_style'];
?>
<section id="cooked-nutrition-label" class="cooked-nut-label-1<?php echo $cooked_nut_classic ? ' cooked-nut-label-classic' : ''; ?>">

    <h2><?php esc_html_e( 'Nutrition Facts', 'cooked' ); ?></h2>

    <ul class="cooked-nut-servings">
        <?php
        $cooked_nutrition_facts = $cooked_nutrition_groups['top'];
        foreach ( $cooked_nutrition_facts as $cooked_slug => $cooked_nf ) :
            if ( 'serving_size' === $cooked_slug ) :
                echo '<li class="cooked-serving-size"><strong>' . esc_html( $cooked_nf['name'] ) . '</strong> ';
                    echo '<ul class="cooked-right"><li><strong class="cooked-nut-label" data-labeltype="' . esc_attr( $cooked_slug ) . '">___</strong></li></ul>';
                echo '</li>';
            else :
                echo '<li class="cooked-nut-servings-count"><strong class="cooked-nut-label" data-labeltype="' . esc_attr( $cooked_slug ) . '">___</strong> ' . esc_html( strtolower( $cooked_nf['name'] ) ) . '</li>';
            endif;
        endforeach;
        ?>
    </ul>

    <hr class="cooked-nut-hr" />

    <ul>
        <li><strong class="cooked-nut-heading"><?php esc_html_e( 'Amount per serving', 'cooked' ); ?></strong></li>

        <?php
        $cooked_nutrition_facts = $cooked_nutrition_groups['mid'];
        foreach ( $cooked_nutrition_facts as $cooked_slug => $cooked_nf ) :
            echo '<li class="cooked-calories no-after"><strong>' . esc_html( $cooked_nf['name'] ) . '</strong> ';
                echo '<ul class="cooked-right"><li><strong class="cooked-nut-label" data-labeltype="' . esc_attr( $cooked_slug ) . '">___</strong></li></ul>';
            echo '</li>';
        endforeach;
        ?>

        <li class="cooked-nut-spacer"></li>
        <li class="cooked-nut-no-border"><strong class="cooked-nut-heading cooked-nut-right"><?php esc_html_e( '% Daily Value *', 'cooked' ); ?></strong></li>

        <?php
        $cooked_nutrition_facts = $cooked_nutrition_groups['main'];
        $cooked_nut_loops       = 0;

        foreach ( $cooked_nutrition_facts as $cooked_slug => $cooked_nf ) :
            echo '<li>';
            echo '<strong>' . esc_html( $cooked_nf['name'] ) . '</strong> <strong class="cooked-nut-label" data-labeltype="' . esc_html( $cooked_slug ) . '">___</strong>' . ( isset( $cooked_nf['measurement'] ) ? '<strong class="cooked-nut-label" data-labeltype="' . esc_html( $cooked_slug ) . '_measurement">' . esc_html( $cooked_nf['measurement'] ) . '</strong>' : '' );
            echo ( isset( $cooked_nf['pdv'] ) ? '<strong class="cooked-nut-right"><span class="cooked-nut-percent" data-pdv="' . esc_attr( $cooked_nf['pdv'] ) . '" data-labeltype="' . esc_html( $cooked_slug ) . '">0</span>%</strong>' : '' );

            if ( isset( $cooked_nf['subs'] ) ) :
                foreach ( $cooked_nf['subs'] as $cooked_sub_slug => $cooked_sub_nf ) :
                    echo '<ul>';
                    if ( 'trans_fat' === $cooked_sub_slug ) :
                        echo '<li>';
                            echo wp_kses_post( $cooked_sub_nf['nutrition_info_name'] ) . ' <strong class="cooked-nut-label" data-labeltype="' . esc_attr( $cooked_sub_slug ) . '">___</strong>' . ( isset( $cooked_sub_nf['measurement'] ) ? '<strong class="cooked-nut-label" data-labeltype="' . esc_attr( $cooked_sub_slug ) . '_measurement">' . esc_html( $cooked_sub_nf['measurement'] ) . '</strong>' : '' );
                        echo '</li>';
                        elseif ( 'added_sugars' === $cooked_sub_slug ) :
                            echo '<li class="cooked-nut-indent">';
                                echo esc_html__( 'Includes', 'cooked' ) . ' <strong class="cooked-nut-label" data-labeltype="' . esc_attr( $cooked_sub_slug ) . '">___</strong>' . ( isset( $cooked_sub_nf['measurement'] ) ? '<strong class="cooked-nut-label" data-labeltype="' . esc_attr( $cooked_sub_slug ) . '_measurement">' . esc_html( $cooked_sub_nf['measurement'] ) . '</strong>' : '' ) . ' ' . esc_html( $cooked_sub_nf['name'] );
                                echo ( isset( $cooked_sub_nf['pdv'] ) ? '<strong class="cooked-nut-right"><span class="cooked-nut-percent" data-pdv="' . esc_attr( $cooked_sub_nf['pdv'] ) . '" data-labeltype="' . esc_attr( $cooked_sub_slug ) . '">0</span>%</strong>' : '' );
                            echo '</li>';
                        else :
                            echo '<li>';
                            echo esc_html( $cooked_sub_nf['name'] ) . ' <strong class="cooked-nut-label" data-labeltype="' . esc_attr( $cooked_sub_slug ) . '">___</strong>' . ( isset( $cooked_sub_nf['measurement'] ) ? '<strong class="cooked-nut-label" data-labeltype="' . esc_attr( $cooked_sub_slug ) . '_measurement">' . esc_html( $cooked_sub_nf['measurement'] ) . '</strong>' : '' );
                            echo ( isset( $cooked_sub_nf['pdv'] ) ? '<strong class="cooked-nut-right"><span class="cooked-nut-percent" data-pdv="' . esc_attr( $cooked_sub_nf['pdv'] ) . '" data-labeltype="' . esc_attr( $cooked_sub_slug ) . '">0</span>%</strong>' : '' );
                            echo '</li>';
                        endif;
                                                echo '</ul>';
                endforeach;
            endif;
            echo '</li>';
        endforeach;
        ?>
    </ul>

    <hr class="cooked-nut-hr" />

    <ul class="cooked-nut-bottom cooked-clearfix">
        <?php
        $cooked_nutrition_facts = $cooked_nutrition_groups['bottom'];
        foreach ( $cooked_nutrition_facts as $cooked_slug => $cooked_nf ) :
            echo '<li>';
                echo esc_html( $cooked_nf['name'] ) . ' <strong class="cooked-nut-label" data-labeltype="' . esc_attr( $cooked_slug ) . '">___</strong>' . ( isset( $cooked_nf['measurement'] ) ? '<strong class="cooked-nut-label" data-labeltype="' . esc_attr( $cooked_slug ) . '_measurement">' . esc_html( $cooked_nf['measurement'] ) . '</strong>' : '' );
                echo ( isset( $cooked_nf['pdv'] ) ? '<strong class="cooked-nut-right"><span class="cooked-nut-percent" data-pdv="' . esc_attr( $cooked_nf['pdv'] ) . '" data-labeltype="' . esc_attr( $cooked_slug ) . '">0</span>%</strong>' : '' );
            echo '</li>';
        endforeach;
        ?>
    </ul>

    <ul>
        <li class="cooked-nut-spacer"></li>
    </ul>

    <p class="cooked-daily-value-text">* <?php esc_html_e( 'The % Daily Value (DV) tells you how much a nutrient in a serving of food contributes to a daily diet. 2,000 calories a day is used for general nutrition advice.', 'cooked' ); ?></p>

</section>
