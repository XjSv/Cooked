<?php
/**
 * Tests for the words that the timer suggestions look for.
 *
 * @package Cooked
 * @subpackage Tests
 */

class TimerWordsTest extends FilterTestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['post'] );
        parent::tearDown();
    }

    private function recipe() {
        $post     = new WP_Post();
        $post->ID = 5;

        return $post;
    }

    private function words() {
        $method = new ReflectionMethod( Cooked_Admin_Enqueues::class, 'timer_words' );
        if ( PHP_VERSION_ID < 80100 ) {
            $method->setAccessible( true );
        }

        return $method->invoke( null );
    }

    public function test_the_words_are_in_the_language_of_the_user() {
        $this->assertSame( [ 'hours', 'minutes', 'seconds', 'and', 'range' ], array_keys( $this->words() ) );
        $this->assertSame( 'minutes, minute, mins, min', $this->words()['minutes'] );
    }

    public function test_the_words_of_the_language_of_the_recipe_are_added() {
        $GLOBALS['post'] = $this->recipe();
        $GLOBALS['_cooked_test_translations'] = [
            'el'    => [ 'and' => 'και' ],
            'fr_FR' => [ 'and' => 'et' ],
        ];
        $GLOBALS['_cooked_test_locale']       = 'fr_FR';
        $this->assertSame( 'et', $this->words()['and'] );

        $GLOBALS['_cooked_test_user_locale'] = 'el';
        $this->assertSame( 'και, et', $this->words()['and'] );
        $this->assertSame( 'el', determine_locale() );
    }

    public function test_the_filter_gets_the_recipe() {
        $GLOBALS['post'] = $this->recipe();

        $this->with_filter(
            'cooked_timer_words',
            static function ( $words, $post_id, $locale ) {
                $words['minutes'] .= ", minuti {$post_id} {$locale}";
                return $words;
            },
            function () {
                $GLOBALS['_cooked_test_locale']      = 'it_IT';
                $GLOBALS['_cooked_test_user_locale'] = 'en_US';
                $this->assertSame( 'minutes, minute, mins, min, minuti 5 it_IT', $this->words()['minutes'] );
            }
        );
    }
}
