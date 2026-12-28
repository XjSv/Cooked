<?php
/**
 * Recipe editor: groups of shortcodes to copy
 *
 * Included on the Layout and Directions tabs, with $cooked_shortcode_groups (see
 * Cooked\Admin\LayoutEditor::shortcodes()). Each row copies its shortcode; its options open below
 * it with an example.
 *
 * @package     Cooked
 * @subpackage  Admin
 * @since       2.0.0
 */

defined( 'ABSPATH' ) || exit;

foreach ( $cooked_shortcode_groups as $cooked_group_key => $cooked_group ) :
    ?>
    <section class="cooked-recipe-section">
        <div class="cooked-recipe-section-head">
            <h3 class="cooked-recipe-section-title"><?php echo esc_html( $cooked_group['title'] ); ?></h3>
            <?php if ( ! empty( $cooked_group['desc'] ) ) : ?>
                <p class="cooked-recipe-section-desc"><?php echo esc_html( $cooked_group['desc'] ); ?></p>
            <?php endif; ?>
        </div>

        <ul class="cooked-shortcode-list">
            <?php
            foreach ( $cooked_group['items'] as $cooked_tag => $cooked_item ) :
                $cooked_code_id = 'cooked-sc-' . sanitize_html_class( $cooked_group_key . '-' . $cooked_tag );
                ?>
                <li class="cooked-shortcode-item">
                    <div class="cooked-shortcode-main">
                        <span class="cooked-shortcode-icon" aria-hidden="true"><i class="cooked-icon cooked-icon-<?php echo esc_attr( isset( $cooked_item['icon'] ) ? $cooked_item['icon'] : 'code' ); ?>"></i></span>
                        <div class="cooked-shortcode-text">
                            <h4 class="cooked-shortcode-title"><?php echo esc_html( $cooked_item['title'] ); ?></h4>
                            <p class="cooked-shortcode-desc"><?php echo esc_html( $cooked_item['desc'] ); ?></p>
                        </div>
                        <div class="cooked-shortcode-copy">
                            <code id="<?php echo esc_attr( $cooked_code_id ); ?>"><?php echo esc_html( $cooked_item['code'] ); ?></code>
                            <button type="button" class="button cooked-copy-code" data-target="<?php echo esc_attr( $cooked_code_id ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: shortcode name, e.g. "Ingredients" */ __( 'Copy the %s shortcode', 'cooked' ), $cooked_item['title'] ) ); ?>"><?php esc_html_e( 'Copy', 'cooked' ); ?></button>
                        </div>
                    </div>

                    <?php if ( ! empty( $cooked_item['options'] ) ) : ?>
                        <details class="cooked-shortcode-options">
                            <summary>
                                <i class="cooked-icon cooked-icon-angle-right" aria-hidden="true"></i>
                                <?php
                                echo esc_html(
                                    sprintf(
                                        /* translators: %d: number of shortcode options */
                                        _n( '%d option', '%d options', count( $cooked_item['options'] ), 'cooked' ),
                                        count( $cooked_item['options'] )
                                    )
                                );
                                ?>
                            </summary>
                            <div class="cooked-shortcode-options-body">
                                <table class="cooked-shortcode-options-table">
                                    <thead>
                                        <tr>
                                            <th scope="col"><?php esc_html_e( 'Option', 'cooked' ); ?></th>
                                            <th scope="col"><?php esc_html_e( 'What it does', 'cooked' ); ?></th>
                                            <th scope="col"><?php esc_html_e( 'Values', 'cooked' ); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ( $cooked_item['options'] as $cooked_option => $cooked_option_info ) : ?>
                                            <tr>
                                                <th scope="row"><code><?php echo esc_html( $cooked_option ); ?></code></th>
                                                <td><?php echo esc_html( $cooked_option_info[0] ); ?></td>
                                                <td class="cooked-shortcode-values"><?php echo esc_html( $cooked_option_info[1] ); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                                <?php if ( ! empty( $cooked_item['example'] ) ) : ?>
                                    <div class="cooked-shortcode-example">
                                        <span class="cooked-shortcode-example-label"><?php esc_html_e( 'Example', 'cooked' ); ?></span>
                                        <div class="cooked-shortcode-copy">
                                            <code id="<?php echo esc_attr( $cooked_code_id ); ?>-example"><?php echo esc_html( $cooked_item['example'] ); ?></code>
                                            <button type="button" class="button cooked-copy-code" data-target="<?php echo esc_attr( $cooked_code_id ); ?>-example" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: shortcode name, e.g. "Ingredients" */ __( 'Copy the %s example', 'cooked' ), $cooked_item['title'] ) ); ?>"><?php esc_html_e( 'Copy', 'cooked' ); ?></button>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </details>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endforeach; ?>
