<?php

use PHPUnit\Framework\TestCase;

class RecipeImportersTest extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['_cooked_test_update_post_meta_fails'], $GLOBALS['_cooked_test_deleted_posts'] );
    }

    /**
     * @dataProvider importers
     */
    public function test_import_removes_a_recipe_whose_data_could_not_be_saved( $importer, $message ) {
        $GLOBALS['_cooked_test_update_post_meta_fails'] = true;
        $GLOBALS['_cooked_test_deleted_posts']          = [];

        $result = $importer::import_recipe( 50 );

        $this->assertSame( [ 'status' => false, 'message' => $message ], $result );
        $this->assertSame( [ 1 ], $GLOBALS['_cooked_test_deleted_posts'] );
    }

    public function importers() {
        return [
            'WP Delicious'    => [ Cooked_Delicious_Recipes::class, 'Error importing WP Delicious recipe.' ],
            'WP Recipe Maker' => [ Cooked_Recipe_Maker_Recipes::class, 'Error importing WP Recipe Maker recipe.' ],
        ];
    }
}
