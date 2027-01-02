<?php

use PHPUnit\Framework\TestCase;

class MultilingualTest extends TestCase {

    public function test_is_polylang_active_returns_false_by_default() {
        $this->assertFalse(Cooked_Multilingual::is_polylang_active());
    }

    public function test_is_wpml_active_returns_false_by_default() {
        $this->assertFalse(Cooked_Multilingual::is_wpml_active());
    }

    public function test_is_multilingual_active_returns_false_when_none_active() {
        $this->assertFalse(Cooked_Multilingual::is_multilingual_active());
    }

    public function test_get_browse_page_id_returns_false_when_no_settings() {
        $this->assertFalse(Cooked_Multilingual::get_browse_page_id());
    }

    public function test_get_browse_page_id_uses_provided_id() {
        $result = Cooked_Multilingual::get_browse_page_id(42);
        $this->assertSame(42, $result);
    }

    public function test_get_browse_page_id_returns_false_for_falsy_id() {
        $this->assertFalse(Cooked_Multilingual::get_browse_page_id(0));
        $this->assertFalse(Cooked_Multilingual::get_browse_page_id(false));
    }

    public function test_a_post_is_in_the_language_of_the_site_without_a_multilingual_plugin() {
        $GLOBALS['_cooked_test_locale'] = 'fr_FR';
        $this->assertSame('fr_FR', Cooked_Multilingual::get_post_locale(5));
        unset($GLOBALS['_cooked_test_locale']);
    }

    public function test_a_path_is_added_before_the_query_string() {
        $this->assertSame( 'http://example.com/recipes/author/jo/', Cooked_Multilingual::add_url_path( 'http://example.com/recipes/', 'author/jo/' ) );
        $this->assertSame( 'http://example.com/recettes/author/jo/?lang=fr', Cooked_Multilingual::add_url_path( 'http://example.com/recettes/?lang=fr', 'author/jo/' ) );
    }
}
