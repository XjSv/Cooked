<?php
/**
 * Step Amounts
 *
 * @package     Cooked
 * @subpackage  Step Amounts
 * @since       2.0.0
 */

namespace Cooked\Recipe;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * StepAmounts Class
 *
 * Shows an ingredient's amount where a recipe's steps first mention it: "the salt (2 tsp)". When it
 * is not clear which ingredient a word means, nothing is shown.
 *
 * The words that this goes by are translated, and the filters cooked_step_amount_rules and
 * cooked_step_amount_terms change them.
 *
 * @since 2.0.0
 */
class StepAmounts {

    /** A space inside a line, as a character class. */
    private const SPACE = '[ \t\x{A0}]';

    /**
     * Whether the site shows amounts in steps.
     *
     * @since 2.0.0
     * @return bool
     */
    public static function enabled() {
        global $_cooked_settings;

        return isset( $_cooked_settings['step_amounts'] ) && is_array( $_cooked_settings['step_amounts'] ) && in_array( 'enabled', $_cooked_settings['step_amounts'], true );
    }

    /**
     * The recipe's directions, with amounts in the text of the steps.
     *
     * Recipes::display_amount() reads the servings from the global $recipe_settings, so this must
     * be the recipe being shown.
     *
     * @since 2.0.0
     * @param array<string, mixed> $settings Recipe settings.
     * @return array<int|string, mixed>
     */
    public static function directions( $settings ) {
        $directions = isset( $settings['directions'] ) && is_array( $settings['directions'] ) ? $settings['directions'] : [];

        if ( ! self::enabled() || ! empty( $settings['hide_step_amounts'] ) || empty( $settings['ingredients'] ) || ! is_array( $settings['ingredients'] ) ) {
            return $directions;
        }

        $rules = self::rules();
        $terms = self::terms( $settings['ingredients'], $rules );
        if ( ! $terms ) {
            return $directions;
        }

        $pattern   = self::pattern( $terms );
        $mentioned = [];

        foreach ( $directions as $key => $direction ) {
            if ( empty( $direction['content'] ) || ! is_string( $direction['content'] ) || ! empty( $direction['section_heading_name'] ) ) {
                continue;
            }

            $content = $direction['content'];
            // False when the text is not valid UTF-8.
            if ( ! preg_match_all( $pattern, $content, $matches, PREG_OFFSET_CAPTURE ) ) {
                continue;
            }

            $result = '';
            $done   = 0;
            foreach ( $matches[0] as list( $words, $offset ) ) {
                $end     = $offset + strlen( $words );
                $result .= substr( $content, $done, $end - $done );
                $done    = $end;

                $fits = $terms[ self::normalize( $words ) ] ?? [];
                $id   = reset( $fits );
                if ( 1 !== count( $fits ) || isset( $mentioned[ $id ] ) ) {
                    continue;
                }

                $after = self::plain_text( substr( $content, $end ) );
                if ( self::is_other_meaning( $after, $rules ) ) {
                    continue;
                }

                $mentioned[ $id ] = true;
                if ( self::has_typed_amount( self::plain_text( substr( $content, 0, $offset ) ), $after, $rules ) ) {
                    continue;
                }

                $display = Recipes::display_amount( $settings['ingredients'][ $id ] );
                if ( $display['amount'] ) {
                    $html = ' <span class="cooked-step-amount">(' . wp_kses_post( trim( $display['amount'] . ' ' . $display['unit'] ) ) . ')</span>';

                    /**
                     * Filters the amount that is shown after an ingredient in a recipe's steps.
                     *
                     * @since 2.0.0
                     * @param string               $html       HTML, with the space before it. Empty shows nothing.
                     * @param array<string, mixed> $display    'amount' and 'unit' as shown, and 'decimal'.
                     * @param array<string, mixed> $ingredient Ingredient.
                     */
                    $result .= apply_filters( 'cooked_step_amount_html', $html, $display, $settings['ingredients'][ $id ] );
                }
            }

            $directions[ $key ]['content'] = $result . substr( $content, $done );
        }

        return $directions;
    }

    /**
     * What the search for ingredients goes by in the current language.
     *
     * @return array<string, string> 'main_word', and the other word lists as patterns.
     */
    private static function rules() {
        $locale = determine_locale();

        /* translators: comma-separated words that start a note after an ingredient's name, as in "salt to taste" or "butter for the pan". */
        $notes = __( 'to, for, at, with, in, from, plus, or', 'cooked' );

        // Where the main word is depends on the language, so a language without its own words gets whole names only.
        $known = 0 === strpos( $locale, 'en' ) || 'to, for, at, with, in, from, plus, or' !== $notes;

        $defaults = [
            /* translators: which word of an ingredient's name also stands for it alone. Write "last" if it is the last word, as in "olive oil", or "first" if it is the first, as in "huile d'olive". Do not translate these two words. */
            'main_word'     => $known ? _x( 'last', 'main word of an ingredient name', 'cooked' ) : '',
            'notes'         => self::words( $notes ),
            /* translators: comma-separated words that describe an ingredient, as in "boneless, skinless chicken" or "butter softened". */
            'describing'    => self::words( __( 'boneless, skinless, fresh, dried, large, medium, small, whole, ripe, cold, warm, chopped, diced, sliced, minced, grated, shredded, crushed, melted, softened, divided', 'cooked' ) ),
            /* translators: comma-separated words that join two ingredients, as in "salt and pepper". */
            'joining'       => self::words( __( 'and, or, with, plus, &', 'cooked' ) ),
            /* translators: comma-separated words that give an amount without a number, as in "half of the butter". */
            'amounts'       => self::words( __( 'a, an, half, quarter, third, pinch, dash, handful, rest, remaining, one, two, three, four, five, six', 'cooked' ) ),
            /* translators: comma-separated words between an amount and an ingredient, as in "half of the butter". A word can end in an apostrophe, as in "d'huile". */
            'links'         => self::words( __( 'of, the, your', 'cooked' ) ),
            /* translators: comma-separated words that come after an ingredient's name when it means something else or only a part of it, as in "butter the pan" or "flour mixture". */
            'other_meaning' => self::words( __( 'the, a, an, your, mixture', 'cooked' ) ),
        ];

        /**
         * Filters what the search for ingredients in the recipe's steps goes by.
         *
         * Units come from the cooked_measurements filter.
         *
         * @since 2.0.0
         * @param array<string, string|string[]> $rules {
         *     Rules. A missing one keeps its default.
         *
         *     @type string   $main_word     The word of a name that also stands for it alone: 'last' ("olive oil"),
         *                                   'first' ("huile d'olive"), or '' to look for whole names only.
         *     @type string[] $notes         Start a note after a name: "salt to taste".
         *     @type string[] $describing    Describe an ingredient: "boneless, skinless chicken".
         *     @type string[] $joining       Join two ingredients: "salt and pepper".
         *     @type string[] $amounts       Give an amount without a number: "half of the butter".
         *     @type string[] $links         Come between an amount and an ingredient: "half of the butter".
         *     @type string[] $other_meaning Come after a name that means something else: "flour mixture".
         * }
         * @param string $locale Locale of the page, which the words are in.
         */
        $rules    = array_merge( $defaults, (array) apply_filters( 'cooked_step_amount_rules', $defaults, $locale ) );
        $patterns = [ 'main_word' => is_string( $rules['main_word'] ) ? $rules['main_word'] : '' ];

        foreach ( [ 'notes', 'describing', 'joining', 'amounts', 'links', 'other_meaning' ] as $key ) {
            $patterns[ $key ] = self::any_of( (array) $rules[ $key ] );
        }

        $units = [];
        foreach ( \Cooked_Measurements::get() as $unit ) {
            $units = array_merge( $units, \Cooked_Measurements::names( $unit ) );
        }
        $patterns['units'] = self::any_of( $units );

        return $patterns;
    }

    /**
     * The words that stand for each ingredient.
     *
     * @param array<int|string, mixed> $ingredients Ingredients.
     * @param array<string, string>    $rules       From rules().
     * @return array<string, array<int|string>> Normalized term => keys of the ingredients it fits.
     */
    private static function terms( $ingredients, $rules ) {
        $terms = [];

        foreach ( $ingredients as $key => $ingredient ) {
            if ( ! is_array( $ingredient ) || empty( $ingredient['name'] ) || ! is_string( $ingredient['name'] ) || ! empty( $ingredient['section_heading_name'] ) ) {
                continue;
            }

            /**
             * Filters the words that stand for an ingredient in the recipe's steps.
             *
             * By default the name and its shorter endings ("kosher salt", "salt"), or its shorter
             * beginnings in a language where the main word comes first. Letter case and plurals in
             * "s" are handled later. Add other forms of a word here: "Ei", "Eier".
             *
             * @since 2.0.0
             * @param string[]             $terms      Terms.
             * @param array<string, mixed> $ingredient Ingredient.
             */
            $names = (array) apply_filters( 'cooked_step_amount_terms', self::name_terms( $ingredient['name'], $rules ), $ingredient );

            foreach ( $names as $name ) {
                $term = self::normalize( (string) $name );
                if ( preg_match( '/\p{L}/u', $term ) ) {
                    $terms[ $term ][ $key ] = $key;
                }
            }
        }

        return $terms;
    }

    /**
     * An ingredient's name without notes, and its shorter endings or beginnings.
     *
     * @param string                $name  Ingredient name.
     * @param array<string, string> $rules From rules().
     * @return string[]
     */
    private static function name_terms( $name, $rules ) {
        $name = html_entity_decode( wp_strip_all_tags( $name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $name = (string) preg_replace( '/\([^)]*\)|\[[^\]]*\]/u', ' ', $name );
        // "Boneless, skinless chicken": the name comes after the comma.
        $name = (string) preg_replace( '/^(?:\s*' . $rules['describing'] . '\s*,)+/iu', '', $name );
        $name = (string) preg_replace( '/[,;].*$|\s[-–—]\s.*$/su', '', $name );
        $name = trim( (string) preg_replace( '/\s+' . $rules['notes'] . '(?:\s.*)?$/isu', '', $name ) );

        // "Half and half" and "salt & pepper" are one thing: no shorter names.
        if ( ! in_array( $rules['main_word'], [ 'first', 'last' ], true ) || preg_match( '/\s' . $rules['joining'] . '\s/iu', $name ) ) {
            return [ $name ];
        }

        $first = 'first' === $rules['main_word'];
        $terms = $first ? [ $name ] : [];
        // The describing words on the other side of the main word: "petit oignon", "butter softened".
        $name  = (string) preg_replace( $first ? '/^(?:' . $rules['describing'] . '\s+)+/iu' : '/(?:\s+' . $rules['describing'] . ')+$/iu', '', $name );
        $words = (array) preg_split( '/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY );

        while ( $words ) {
            // Not "pommes de".
            if ( ! $first || ! preg_match( '/^' . $rules['links'] . '$/iu', (string) end( $words ) ) ) {
                $terms[] = implode( ' ', $words );
            }
            if ( $first ) {
                array_pop( $words );
            } else {
                array_shift( $words );
            }
        }

        return $terms;
    }

    /**
     * The pattern that finds the terms in a step's text, the longest first.
     *
     * @param array<string, array<int|string>> $terms Terms from terms().
     * @return string
     */
    private static function pattern( $terms ) {
        $terms = array_keys( $terms );
        usort( $terms, static fn( $a, $b ) => strlen( $b ) <=> strlen( $a ) );

        $patterns = [];
        foreach ( $terms as $term ) {
            // The last word is as normalize() leaves it: singular, "y" for "ie", and "quich" for "quiche".
            $pattern = preg_quote( $term, '/' );
            $pattern = preg_match( '/[^aeiou\W]y$/u', $term ) ? substr( $pattern, 0, -1 ) . '(?:y|ie|ies)' : $pattern . 'e?s?';

            $patterns[] = strtr(
                $pattern,
                [
                    ' ' => '(?:[\s\x{A0}-]|&nbsp;)+',
                    '&' => '&(?:amp;|#0?38;)?',
                    "'" => "(?:['’]|&#0?39;|&#8217;)",
                ]
            );
        }

        // Comments, links, other tags, and shortcodes with their content.
        $skip = '<!--.*?-->|<a\b[^>]*>.*?<\/a>|<[a-z\/][^>]*>|\[([\w-]+)[^\[\]]*\](?:.*?\[\/\1\])?';

        return '/(?:' . $skip . ')(*SKIP)(*FAIL)|(?<![\p{L}\p{M}\p{N}_&#])(?<![\p{L}\p{N}]-)(?:' . implode( '|', $patterns ) . ')(?![\p{L}\p{M}\p{N}_]|[-\'’]\p{L})/isu';
    }

    /**
     * Makes different spellings of a term equal: letter case, hyphens, and a plural last word.
     *
     * @param string $term Term.
     * @return string
     */
    private static function normalize( $term ) {
        $term = html_entity_decode( $term, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $term = \Cooked_Functions::lowercase( $term );
        $term = trim( (string) preg_replace( [ '/’/u', '/[\s\x{A0}-]+/u' ], [ "'", ' ' ], $term ) );

        return (string) preg_replace(
            [ '/(?<=\w[^aeiou\W])(?:ie|ies)$/u', '/(?<=ch|sh|ss|us|x|z|o)es?$/u', '/(?<=[^\Wsui])s$/u' ],
            [ 'y', '', '' ],
            $term
        );
    }

    /**
     * Whether the words around a mention already give an amount.
     *
     * @param string                $before Text before the mention.
     * @param string                $after  Text after it.
     * @param array<string, string> $rules  From rules().
     * @return bool
     */
    private static function has_typed_amount( $before, $after, $rules ) {
        // "Salt (about 2 tsp)".
        if ( preg_match( '/^\s*\([^)]*\p{N}/u', $after ) ) {
            return true;
        }

        $space = self::SPACE;
        // No space after an apostrophe: "2 tasses d'huile".
        $gap    = '(?:' . $space . '+|(?<=[\'’]))';
        $number = '\p{N}(?:(?:[.,\/⁄]|' . $space . ')?\p{N})*';
        $word   = '(?:' . $space . '+(?!' . $rules['joining'] . $space . ')[\p{L}\p{M}\'’-]+)';
        $links  = '(?:' . $gap . $rules['links'] . ')*';
        $unit   = $space . '*-?' . $rules['units'];

        // Up to two words may come between, as in "1 cup finely chopped onion" or "half of the butter".
        return (bool) preg_match( '/(?<![\p{L}\p{N}])(?:' . $number . '|' . $rules['amounts'] . ')(?:' . $unit . $links . $word . '{0,2}|' . $links . $word . '?' . $links . ')' . $gap . '$/iu', $before );
    }

    /**
     * Whether the words after a term show that it is not the ingredient: "butter the pan", "flour mixture".
     *
     * @param string                $after Text after the term.
     * @param array<string, string> $rules From rules().
     * @return bool
     */
    private static function is_other_meaning( $after, $rules ) {
        // "Beurre de cacahuète" is not the butter.
        $words = $rules['other_meaning'] . ( 'first' === $rules['main_word'] ? '|' . $rules['links'] : '' );

        return (bool) preg_match( '/^' . self::SPACE . '+(?:' . $words . ')/iu', $after );
    }

    /**
     * The words in a comma-separated list.
     *
     * @param string $words Comma-separated words.
     * @return string[]
     */
    private static function words( $words ) {
        return array_map( 'trim', explode( ',', $words ) );
    }

    /**
     * A pattern for any of the words, the longest first.
     *
     * @param string[] $words Words. Without any, the pattern matches nothing.
     * @return string
     */
    private static function any_of( $words ) {
        $words = array_unique( array_filter( array_map( 'strval', $words ), static fn( $word ) => '' !== $word ) );
        usort( $words, static fn( $a, $b ) => strlen( $b ) <=> strlen( $a ) );

        $patterns = [];
        foreach ( $words as $word ) {
            $pattern    = str_replace( "'", "['’]", preg_quote( $word, '/' ) );
            $patterns[] = preg_match( '/[\p{L}\p{M}\p{N}]$/u', $word ) ? $pattern . '(?![\p{L}\p{M}\p{N}])' : $pattern;
        }

        return $patterns ? '(?:' . implode( '|', $patterns ) . ')' : '(?!)';
    }

    /**
     * A part of a step's text without its markup. A shortcode, line break or block ends the line.
     *
     * @param string $html Part of a step's text.
     * @return string
     */
    private static function plain_text( $html ) {
        $text = (string) preg_replace( '/<\/?(?:a|abbr|b|em|i|mark|small|span|strong|u)\b[^>]*>/i', '', $html );
        $text = (string) preg_replace( '/<[^>]*>|\[[^\]]*\]/', "\n", $text );

        return html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    }
}
