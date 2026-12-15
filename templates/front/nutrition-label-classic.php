<?php
/**
 * The classic Nutrition Facts label ([cooked-nutrition]), the Cooked 1.x design.
 * Used when Settings > Design > Nutrition Facts Label is set to Classic.
 *
 * Expects the same $nutrition_label as templates/front/nutrition-label.php.
 *
 * @package     Cooked
 * @subpackage  Templates
 * @since       2.0.0
 */

$cooked_nut_classes = 'cooked-nutrition-label cooked-nutrition-label-classic' . ( $nutrition_label['float'] ? ' cooked-float-' . $nutrition_label['float'] : '' );
$cooked_nut_fields  = Cooked_Measurements::nutrition_facts();
$cooked_nut_bottom  = array_map( 'strval', array_keys( (array) ( $cooked_nut_fields['bottom'] ?? [] ) ) );
$cooked_nut_main    = [];
$cooked_nut_lower   = [];

foreach ( $nutrition_label['groups'] as $cooked_nut_group ) {
    if ( $cooked_nut_group && in_array( $cooked_nut_group[0]['slug'], $cooked_nut_bottom, true ) ) {
        $cooked_nut_lower = $cooked_nut_group;
    } else {
        $cooked_nut_main = $cooked_nut_group;
    }
}

$cooked_nut_pdv = function ( $row ) {
    if ( null === $row['pdv'] ) {
        return '';
    }
    return '<strong class="cooked-nut-right"><span class="cooked-nut-percent" data-labeltype="' . esc_attr( $row['slug'] ) . '">' . esc_html( (string) $row['pdv'] ) . '</span>%</strong>';
};

$cooked_nut_unit = function ( $row ) {
    return '' !== $row['unit'] ? '<strong class="cooked-nut-label cooked-nut-measurement">' . esc_html( $row['unit'] ) . '</strong>' : '';
};
?>
<div class="<?php echo esc_attr( $cooked_nut_classes ); ?>">
    <div class="cooked-nutrition-title"><?php esc_html_e( 'Nutrition Facts', 'cooked' ); ?></div>

    <?php if ( $nutrition_label['servings'] ) : ?>
        <div class="cooked-nut-servings">
            <?php foreach ( $nutrition_label['servings'] as $cooked_nut_item ) : ?>
                <?php if ( 'serving_size' === $cooked_nut_item['slug'] ) : ?>
                    <div class="cooked-serving-size">
                        <strong><?php echo esc_html( $cooked_nut_item['name'] ); ?></strong>
                        <p class="cooked-right"><strong class="cooked-nut-label" data-labeltype="serving_size"><?php echo esc_html( $cooked_nut_item['value'] ); ?></strong></p>
                    </div>
                <?php else : ?>
                    <p><strong class="cooked-nut-label" data-labeltype="<?php echo esc_attr( $cooked_nut_item['slug'] ); ?>"><?php echo esc_html( $cooked_nut_item['value'] ); ?></strong> <?php echo esc_html( strtolower( $cooked_nut_item['name'] ) ); ?></p>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ( $nutrition_label['headline'] || $cooked_nut_main ) : ?>
        <hr class="cooked-nut-hr" />
        <dl>
            <dt><strong class="cooked-nut-heading"><?php esc_html_e( 'Amount per serving', 'cooked' ); ?></strong></dt>

            <?php if ( $nutrition_label['headline'] ) : ?>
                <section class="cooked-clearfix">
                    <?php foreach ( $nutrition_label['headline'] as $cooked_nut_item ) : ?>
                        <dt class="cooked-calories no-after">
                            <strong><?php echo esc_html( $cooked_nut_item['name'] ); ?></strong>
                            <strong class="cooked-nut-label" data-labeltype="<?php echo esc_attr( $cooked_nut_item['slug'] ); ?>"><?php echo esc_html( $cooked_nut_item['value'] ); ?></strong>
                        </dt>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>

            <?php if ( $cooked_nut_main ) : ?>
                <dt class="cooked-nut-spacer"></dt>
                <dt class="cooked-nut-no-border"><strong class="cooked-nut-heading cooked-nut-right"><?php esc_html_e( '% Daily Value *', 'cooked' ); ?></strong></dt>
                <section class="cooked-clearfix">
                    <?php
                    $cooked_nut_open = false;
                    foreach ( $cooked_nut_main as $cooked_nut_row ) :
                        if ( 0 === $cooked_nut_row['level'] ) :
                            echo $cooked_nut_open ? '</dt>' : '';
                            $cooked_nut_open = true;
                            ?>
                            <dt>
                                <strong><?php echo wp_kses( $cooked_nut_row['name'], [ 'i' => [] ] ); ?></strong>
                                <strong class="cooked-nut-label" data-labeltype="<?php echo esc_attr( $cooked_nut_row['slug'] ); ?>"><?php echo esc_html( $cooked_nut_row['amount'] ); ?></strong><?php echo $cooked_nut_unit( $cooked_nut_row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                <?php echo $cooked_nut_pdv( $cooked_nut_row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            <?php
                        elseif ( 1 === $cooked_nut_row['level'] ) :
                            ?>
                            <dl><dt>
                                <?php echo wp_kses( $cooked_nut_row['name'], [ 'i' => [] ] ); ?>
                                <strong class="cooked-nut-label" data-labeltype="<?php echo esc_attr( $cooked_nut_row['slug'] ); ?>"><?php echo esc_html( $cooked_nut_row['amount'] ); ?></strong><?php echo $cooked_nut_unit( $cooked_nut_row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                <?php echo $cooked_nut_pdv( $cooked_nut_row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            </dt></dl>
                            <?php
                        else :
                            ?>
                            <dl><dl><dt>
                                <span data-labeltype="<?php echo esc_attr( $cooked_nut_row['slug'] ); ?>"><?php echo wp_kses( $cooked_nut_row['name'], [ 'i' => [] ] ); ?></span>
                                <?php echo $cooked_nut_pdv( $cooked_nut_row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            </dt></dl></dl>
                            <?php
                        endif;
                    endforeach;
                    echo $cooked_nut_open ? '</dt>' : '';
                    ?>
                </section>
            <?php endif; ?>
        </dl>
        <hr class="cooked-nut-hr" />
    <?php endif; ?>

    <?php if ( $cooked_nut_lower ) : ?>
        <dl class="cooked-nut-bottom cooked-clearfix">
            <?php foreach ( $cooked_nut_lower as $cooked_nut_row ) : ?>
                <dt>
                    <strong><?php echo wp_kses( $cooked_nut_row['name'], [ 'i' => [] ] ); ?></strong>
                    <span class="cooked-nut-label" data-labeltype="<?php echo esc_attr( $cooked_nut_row['slug'] ); ?>"><?php echo esc_html( $cooked_nut_row['amount'] ); ?></span><?php echo '' !== $cooked_nut_row['unit'] ? '<span class="cooked-nut-label">' . esc_html( $cooked_nut_row['unit'] ) . '</span>' : ''; ?>
                    <?php echo $cooked_nut_pdv( $cooked_nut_row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </dt>
            <?php endforeach; ?>
        </dl>
    <?php endif; ?>

    <?php if ( $cooked_nut_main || $cooked_nut_lower ) : ?>
        <div class="cooked-nut-spacer"></div>
        <p class="cooked-daily-value-text">* <?php esc_html_e( 'The % Daily Value (DV) tells you how much a nutrient in a serving of food contributes to a daily diet. 2,000 calories a day is used for general nutrition advice.', 'cooked' ); ?></p>
    <?php endif; ?>

    <?php if ( $nutrition_label['powered_by'] ) : ?>
        <div class="cooked-nutrition-edamam">
            <?php
            // The Edamam attribution, when the nutrition API is on: https://developer.edamam.com/attribution.
            do_action( 'cooked_nutrition_facts_powered_by_edamam' );
            ?>
        </div>
    <?php endif; ?>
</div>
