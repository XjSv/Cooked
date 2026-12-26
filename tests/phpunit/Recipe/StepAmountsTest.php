<?php
/**
 * Tests for the ingredient amounts shown in the steps.
 *
 * @package Cooked
 * @subpackage Tests
 */

use Cooked\Recipe\StepAmounts;

class StepAmountsTest extends FilterTestCase {

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['_cooked_settings']['step_amounts'] = [ 'enabled' ];
    }

    protected function tearDown(): void {
        unset( $GLOBALS['recipe_settings'] );
        parent::tearDown();
    }

    /** The steps of a recipe, with each amount as "{2 tsp}". */
    private function steps( $ingredients, $steps, $settings = [] ) {
        $GLOBALS['recipe_settings'] = $settings + [
            'nutrition'   => [ 'servings' => 4 ],
            'ingredients' => array_map(
                static fn( $ing ) => isset( $ing['section_heading_name'] ) ? $ing : array_combine( [ 'amount', 'measurement', 'name' ], $ing ),
                $ingredients
            ),
            'directions'  => array_map( static fn( $step ) => is_array( $step ) ? $step : [ 'content' => $step ], $steps ),
        ];

        return array_map(
            static fn( $direction ) => preg_replace( '/<span class="cooked-step-amount">\((.*?)\)<\/span>/', '{$1}', $direction['content'] ?? '' ),
            StepAmounts::directions( $GLOBALS['recipe_settings'] )
        );
    }

    public function test_the_markup() {
        $this->steps( [ [ '1/2', 'tsp', 'salt' ] ], [ 'Add the salt.' ] );
        $this->assertSame(
            [ [ 'content' => 'Add the salt <span class="cooked-step-amount">(&#189; tsp)</span>.' ] ],
            StepAmounts::directions( $GLOBALS['recipe_settings'] )
        );
    }

    // One ingredient of 2 tsp: its name, the step, and the step with its amount.
    public static function names() {
        return [
            'full name'                  => [ 'kosher salt', 'Add kosher salt.', 'Add kosher salt {2 tsp}.' ],
            'shorter ending'             => [ 'kosher salt', 'Add salt.', 'Add salt {2 tsp}.' ],
            'not the first word'         => [ 'kosher salt', 'Add kosher.', 'Add kosher.' ],
            'letter case'                => [ 'Kosher Salt', 'KOSHER SALT goes in.', 'KOSHER SALT {2 tsp} goes in.' ],
            'note after a comma'         => [ 'kosher salt, divided', 'Add salt, divided.', 'Add salt {2 tsp}, divided.' ],
            'note in brackets'           => [ 'salt (fine)', 'Add fine salt.', 'Add fine salt {2 tsp}.' ],
            'note after a dash'          => [ 'salt – to finish', 'Finish with salt.', 'Finish with salt {2 tsp}.' ],
            'note after a word'          => [ 'salt to taste', 'Taste, then add salt.', 'Taste, then add salt {2 tsp}.' ],
            'HTML in the name'           => [ '<strong>sea</strong> salt', 'Add sea salt.', 'Add sea salt {2 tsp}.' ],
            'joined name'                => [ 'half and half', 'Cut in half. Add half and half.', 'Cut in half. Add half and half {2 tsp}.' ],
            'ampersand'                  => [ 'salt &amp; pepper', 'Add pepper, salt &amp; pepper.', 'Add pepper, salt &amp; pepper {2 tsp}.' ],
            'plural in the step'         => [ 'egg', 'Beat eggs.', 'Beat eggs {2 tsp}.' ],
            'singular in the step'       => [ 'eggs', 'Beat egg.', 'Beat egg {2 tsp}.' ],
            'plural with es'             => [ 'tomato', 'Dice tomatoes.', 'Dice tomatoes {2 tsp}.' ],
            'singular of es'             => [ 'tomatoes', 'Dice tomato.', 'Dice tomato {2 tsp}.' ],
            'plural of us'               => [ 'hummus', 'Mix both hummuses.', 'Mix both hummuses {2 tsp}.' ],
            'singular of uses'           => [ 'baby octopuses', 'Grill the octopus.', 'Grill the octopus {2 tsp}.' ],
            'plural of che'              => [ 'quiche', 'Cool the quiches.', 'Cool the quiches {2 tsp}.' ],
            'singular of ches'           => [ 'mini quiches', 'Cool each quiche.', 'Cool each quiche {2 tsp}.' ],
            'plural of sse'              => [ 'mousse', 'Chill the mousses.', 'Chill the mousses {2 tsp}.' ],
            'singular of zes'            => [ 'glazes', 'Brush with glaze.', 'Brush with glaze {2 tsp}.' ],
            'singular of oes with e'     => [ 'sloes', 'Prick every sloe.', 'Prick every sloe {2 tsp}.' ],
            'plural of use'              => [ 'grouse', 'Roast the grouses.', 'Roast the grouses {2 tsp}.' ],
            'name that ends in e'        => [ 'crème fraîche', 'Add crème fraîche.', 'Add crème fraîche {2 tsp}.' ],
            'another word with an e'     => [ 'past', 'Add the paste.', 'Add the paste.' ],
            'plural with ies'            => [ 'berry', 'Add berries.', 'Add berries {2 tsp}.' ],
            'singular of ies'            => [ 'berries', 'Add berry.', 'Add berry {2 tsp}.' ],
            'singular with ie'           => [ 'cookies', 'Crush cookie.', 'Crush cookie {2 tsp}.' ],
            'name that ends in s'        => [ 'hummus', 'Add hummus.', 'Add hummus {2 tsp}.' ],
            'whole words only'           => [ 'salt', 'Boil salted water in a basalt pot.', 'Boil salted water in a basalt pot.' ],
            'not part of a hyphenated'   => [ 'salt', 'Use salt-free stock and sea-salt.', 'Use salt-free stock and sea-salt.' ],
            'not a possessive'           => [ 'chicken', "Lift the chicken's skin.", "Lift the chicken's skin." ],
            'hyphen or space'            => [ 'all-purpose flour', 'Add all purpose flour.', 'Add all purpose flour {2 tsp}.' ],
            'curly apostrophe'           => [ "confectioner's sugar", 'Dust with confectioner’s sugar.', 'Dust with confectioner’s sugar {2 tsp}.' ],
            'non-breaking space'         => [ 'olive oil', 'Add olive&nbsp;oil.', 'Add olive&nbsp;oil {2 tsp}.' ],
            'accents'                    => [ 'Crème fraîche', 'Add CRÈME FRAÎCHE.', 'Add CRÈME FRAÎCHE {2 tsp}.' ],
            'accent beside the name'     => [ 'th', 'Du thé.', 'Du thé.' ],
            'other alphabet'             => [ 'θαλασσινό αλάτι', 'Προσθέστε αλάτι.', 'Προσθέστε αλάτι {2 tsp}.' ],
            'inside bold text'           => [ 'salt', 'Add <strong>salt</strong>.', 'Add <strong>salt {2 tsp}</strong>.' ],
            'inside an HTML tag'         => [ 'salt', '<em title="salt">Season</em>', '<em title="salt">Season</em>' ],
            'inside a link'              => [ 'salt', 'See <a href="/salt">my <b>salt</b></a>, add salt.', 'See <a href="/salt">my <b>salt</b></a>, add salt {2 tsp}.' ],
            'inside a timer'             => [ 'salt', '[cooked-timer minutes="5"]Rest the salt[/cooked-timer] Add salt.', '[cooked-timer minutes="5"]Rest the salt[/cooked-timer] Add salt {2 tsp}.' ],
            'inside a shortcode'         => [ 'salt', '[other title="salt"] Add salt.', '[other title="salt"] Add salt {2 tsp}.' ],
            'used as a verb'             => [ 'butter', 'Butter the pan. Melt butter.', 'Butter the pan. Melt butter {2 tsp}.' ],
            'part of a mixture'          => [ 'flour', 'Add the flour mixture.', 'Add the flour mixture.' ],
            'typed amount'               => [ 'salt', 'Add 1 tsp salt. Add salt.', 'Add 1 tsp salt. Add salt.' ],
            'typed fraction'             => [ 'salt', 'Add 1½ tsp. of the salt.', 'Add 1½ tsp. of the salt.' ],
            'typed fraction entity'      => [ 'salt', 'Add &frac12;&nbsp;tsp <em>salt</em>.', 'Add &frac12;&nbsp;tsp <em>salt</em>.' ],
            'typed amount and a word'    => [ 'eggs', 'Add 2 large eggs.', 'Add 2 large eggs.' ],
            'typed amount of a word'     => [ 'cheese', 'Add 2 slices of cheese.', 'Add 2 slices of cheese.' ],
            'typed amount in words'      => [ 'black pepper', 'Add one teaspoon of black pepper.', 'Add one teaspoon of black pepper.' ],
            'typed amount after it'      => [ 'salt', 'Add salt (about 1 tsp).', 'Add salt (about 1 tsp).' ],
            'part of the amount'         => [ 'butter', 'Melt half of the butter.', 'Melt half of the butter.' ],
            'one of several'             => [ 'eggs', 'Crack an egg.', 'Crack an egg.' ],
            'amount of something else'   => [ 'salt', 'Mix 2 cups water and salt.', 'Mix 2 cups water and salt {2 tsp}.' ],
            'number in another sentence' => [ 'salt', 'Bake at 350. Add salt.', 'Bake at 350. Add salt {2 tsp}.' ],
            'number in another line'     => [ 'salt', 'Bake at 350<br>Salt goes in.', 'Bake at 350<br>Salt {2 tsp} goes in.' ],
            'time before it'             => [ 'salt', 'After 5 minutes add salt.', 'After 5 minutes add salt {2 tsp}.' ],
            'described before a comma'   => [ 'boneless, skinless chicken', 'Brown the chicken.', 'Brown the chicken {2 tsp}.' ],
            'described after the name'   => [ 'butter softened', 'Beat the butter.', 'Beat the butter {2 tsp}.' ],
            'only a description'         => [ 'large', 'Heat a large pan.', 'Heat a large pan.' ],
            'invalid UTF-8'              => [ 'salt', "Add salt \xC3.", "Add salt \xC3." ],
        ];
    }

    /** @dataProvider names */
    public function test_finding_an_ingredient( $name, $step, $expected ) {
        $this->assertSame( [ $expected ], $this->steps( [ [ '2', 'tsp', $name ] ], [ $step ] ) );
    }

    public function test_only_the_first_mention_in_the_recipe() {
        $this->assertSame(
            [ '', 'Add salt {2 tsp} and more salt.', 'Add kosher salt.' ],
            $this->steps( [ [ '2', 'tsp', 'kosher salt' ] ], [ [ 'section_heading_name' => 'Salt' ], 'Add salt and more salt.', 'Add kosher salt.' ] )
        );
    }

    public function test_a_term_for_two_ingredients_shows_nothing() {
        $peppers = [ [ '1', 'tsp', 'black pepper' ], [ '2', '', 'bell peppers' ] ];
        $this->assertSame(
            [ 'Add pepper.', 'Add black pepper {1 tsp} and bell pepper {2}.' ],
            $this->steps( $peppers, [ 'Add pepper.', 'Add black pepper and bell pepper.' ] )
        );

        $sections = [ [ '1', 'tsp', 'salt' ], [ 'section_heading_name' => 'Sauce' ], [ '2', 'tsp', 'Salt' ] ];
        $this->assertSame( [ 'Add salt.' ], $this->steps( $sections, [ 'Add salt.' ] ) );
    }

    public function test_the_longest_term_wins() {
        $this->assertSame(
            [ 'Melt peanut butter {1 cup}, then unsalted butter {2 tbsp}.' ],
            $this->steps( [ [ '2', 'tbsp', 'unsalted butter' ], [ '1', 'cup', 'peanut butter' ] ], [ 'Melt peanut butter, then unsalted butter.' ] )
        );
    }

    public function test_ingredients_without_an_amount() {
        $this->assertSame( [ 'Add water.' ], $this->steps( [ [ '', 'cup', 'water' ] ], [ 'Add water.' ] ) );
        $this->assertSame( [ 'Add salt.' ], $this->steps( [ [ '', '', 'salt' ], [ '1', 'tsp', 'sea salt' ] ], [ 'Add salt.' ] ) );
    }

    public function test_amounts_follow_the_servings_and_units() {
        $GLOBALS['_cooked_test_query_vars'] = [ 'servings' => 8 ];
        $this->assertSame( [ 'Brown the beef {2 lbs}.' ], $this->steps( [ [ '1', 'lb', 'beef' ] ], [ 'Brown the beef.' ] ) );

        $GLOBALS['_cooked_test_query_vars'] = [ 'measurement_system' => 'metric' ];
        $this->assertSame( [ 'Brown the beef {455 g}.' ], $this->steps( [ [ '1', 'lb', 'beef' ] ], [ 'Brown the beef.' ] ) );
    }

    public function test_the_setting_and_the_recipe_can_turn_amounts_off() {
        $recipe = [ [ [ '2', 'tsp', 'salt' ] ], [ 'Add salt.' ] ];

        $this->assertSame( [ 'Add salt.' ], $this->steps( $recipe[0], $recipe[1], [ 'hide_step_amounts' => '1' ] ) );
        $this->assertSame( [ 'Add salt {2 tsp}.' ], $this->steps( $recipe[0], $recipe[1], [ 'hide_step_amounts' => '0' ] ) );

        $GLOBALS['_cooked_settings']['step_amounts'] = [];
        $this->assertSame( [ 'Add salt.' ], $this->steps( $recipe[0], $recipe[1] ) );
        unset( $GLOBALS['_cooked_settings']['step_amounts'] );
        $this->assertSame( [ 'Add salt.' ], $this->steps( $recipe[0], $recipe[1] ) );
    }

    public function test_the_terms_filter() {
        $this->with_filter(
            'cooked_step_amount_terms',
            static fn( $terms, $ingredient ) => 'aceite de oliva' === $ingredient['name'] ? [ 'aceite de oliva', 'aceite' ] : $terms,
            function () {
                $this->assertSame( [ 'Calentar el aceite {2 tbsp}.' ], $this->steps( [ [ '2', 'tbsp', 'aceite de oliva' ] ], [ 'Calentar el aceite.' ] ) );
            }
        );
    }

    // One ingredient of 2 tbsp in French, where the main word comes first.
    public static function french_names() {
        return [
            'shorter beginning'        => [ "huile d'olive", 'Chauffer l’huile.', 'Chauffer l’huile {2 tbsp}.' ],
            'not the ending'           => [ "huile d'olive", 'Ajouter une olive.', 'Ajouter une olive.' ],
            'another ingredient'       => [ 'beurre doux', 'Ajouter le beurre de cacahuète, puis le beurre.', 'Ajouter le beurre de cacahuète, puis le beurre {2 tbsp}.' ],
            'another with apostrophe'  => [ 'huile', "Ajouter l'huile d'arachide.", "Ajouter l'huile d'arachide." ],
            'not a cut-off beginning'  => [ 'pommes de terre', 'Des pommes de pin.', 'Des pommes de pin.' ],
            'plural'                   => [ 'oignon rouge', 'Émincer les oignons.', 'Émincer les oignons {2 tbsp}.' ],
            'described before'         => [ 'petits oignons', 'Émincer les oignons.', 'Émincer les oignons {2 tbsp}.' ],
            'note'                     => [ 'sel au goût', 'Ajouter le sel.', 'Ajouter le sel {2 tbsp}.' ],
            'typed amount'             => [ "huile d'olive", "Verser 2 cuillères d'huile.", "Verser 2 cuillères d'huile." ],
            'typed amount with a unit' => [ "huile d'olive", 'Verser 2 tbsp d’huile.', 'Verser 2 tbsp d’huile.' ],
            'typed amount in words'    => [ 'beurre', 'Fondre la moitié du beurre.', 'Fondre la moitié du beurre.' ],
            'English word'             => [ 'sel', 'Ajouter the sel.', 'Ajouter the sel {2 tbsp}.' ],
        ];
    }

    /** @dataProvider french_names */
    public function test_the_rules_filter_can_describe_another_language( $name, $step, $expected ) {
        $rules = [
            'main_word'     => 'first',
            'notes'         => [ 'pour', 'au goût' ],
            'describing'    => [ 'petit', 'petits' ],
            'joining'       => [ 'et', 'ou' ],
            'amounts'       => [ 'un', 'une', 'moitié' ],
            'links'         => [ 'de', "d'", 'du', 'la', 'le', 'les', "l'" ],
            'other_meaning' => [ 'restant' ],
        ];

        $this->with_filter(
            'cooked_step_amount_rules',
            static fn() => $rules,
            function () use ( $name, $step, $expected ) {
                $this->assertSame( [ $expected ], $this->steps( [ [ '2', 'tbsp', $name ] ], [ $step ] ) );
            }
        );
    }

    public function test_a_rule_can_be_changed_emptied_or_left_out() {
        $add = static function ( $rules ) {
            $rules['other_meaning'][] = 'dish';
            return $rules;
        };
        $this->with_filter(
            'cooked_step_amount_rules',
            $add,
            function () {
                $this->assertSame( [ 'Fill the butter dish.' ], $this->steps( [ [ '2', 'tbsp', 'butter' ] ], [ 'Fill the butter dish.' ] ) );
            }
        );
        $this->with_filter(
            'cooked_step_amount_rules',
            static fn() => [ 'other_meaning' => [] ],
            function () {
                $this->assertSame( [ 'Butter {2 tbsp} the pan.' ], $this->steps( [ [ '2', 'tbsp', 'butter to taste' ] ], [ 'Butter the pan.' ] ) );
            }
        );
    }

    public function test_a_language_without_its_own_words_uses_whole_names_only() {
        $recipe = [ [ [ '2', 'tbsp', 'aceite de oliva' ] ], [ 'Una oliva, aceite de oliva.' ] ];

        $GLOBALS['_cooked_test_locale'] = 'es_ES';
        $this->assertSame( [ 'Una oliva, aceite de oliva {2 tbsp}.' ], $this->steps( ...$recipe ) );

        $this->with_filter(
            'cooked_step_amount_rules',
            static fn( $rules, $locale ) => 'es_ES' === $locale ? [ 'main_word' => 'first' ] : $rules,
            function () use ( $recipe ) {
                $this->assertSame( [ 'Calentar el aceite {2 tbsp}.' ], $this->steps( $recipe[0], [ 'Calentar el aceite.' ] ) );
            }
        );

        $GLOBALS['_cooked_test_translations']['es_ES'] = [
            'to, for, at, with, in, from, plus, or' => 'para, al gusto',
            'last'                                  => 'first',
        ];
        $this->assertSame( [ 'Calentar el aceite {2 tbsp}.' ], $this->steps( $recipe[0], [ 'Calentar el aceite.' ] ) );
    }

    public function test_the_html_filter() {
        $this->with_filter(
            'cooked_step_amount_html',
            static fn( $html, $display, $ingredient ) => 'salt' === $ingredient['name'] ? '' : ' [' . $display['decimal'] . $display['unit'] . ']',
            function () {
                $this->assertSame( [ 'Add salt and flour [2cups].' ], $this->steps( [ [ '1', 'tsp', 'salt' ], [ '2', 'cup', 'flour' ] ], [ 'Add salt and flour.' ] ) );
            }
        );
    }

    public function test_the_directions_shortcode_starts_fresh_each_time() {
        $this->steps( [ [ '2', 'tsp', 'salt' ] ], [ 'Add salt.' ] );
        $shortcodes = new Cooked_Shortcodes();

        for ( $i = 0; $i < 2; $i++ ) {
            $this->assertStringContainsString( 'Add salt <span class="cooked-step-amount">(2 tsp)</span>.', $shortcodes->cooked_directions_shortcode( [] ) );
        }
        $this->assertSame( 'Add salt.', $GLOBALS['recipe_settings']['directions'][0]['content'] );
    }

    public function test_the_stored_post_content_has_no_amounts() {
        $this->steps( [ [ '2', 'tsp', 'salt' ] ], [ 'Add salt.' ] );
        $settings   = $GLOBALS['recipe_settings'];
        $shortcodes = new Cooked_Shortcodes();

        $GLOBALS['_cooked_test_do_shortcode'] = static function ( $content ) use ( $shortcodes ) {
            return 'steps' === $content ? $shortcodes->cooked_directions_shortcode( [ 'numbers' => 'false' ] ) : $content;
        };
        try {
            $html = Cooked_Recipe_Meta::render_seo_content( 'steps', $settings );
        } finally {
            unset( $GLOBALS['_cooked_test_do_shortcode'] );
        }

        $this->assertStringContainsString( 'Add salt.', $html );
        $this->assertSame( $settings, $GLOBALS['recipe_settings'] );
    }

    public function test_the_recipe_switch_is_kept_while_the_editor_does_not_show_it() {
        $method = new ReflectionMethod( Cooked_Recipe_Meta::class, 'keep_permitted_values' );
        if ( PHP_VERSION_ID < 80100 ) {
            $method->setAccessible( true );
        }

        $this->assertSame( '1', Cooked_Recipe_Meta::meta_cleanup( [ 'hide_step_amounts' => '1' ] )['hide_step_amounts'] );
        $this->assertSame( '1', $method->invoke( null, [], [ 'hide_step_amounts' => '1' ] )['hide_step_amounts'] );
        $this->assertSame( '0', $method->invoke( null, [ 'hide_step_amounts' => '0' ], [ 'hide_step_amounts' => '1' ] )['hide_step_amounts'] );
    }
}
