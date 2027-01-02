import { createBlock } from '@wordpress/blocks';
import { next } from '@wordpress/shortcode';

const TAG = 'cooked-recipe';

const recipeId = ( { named } ) => parseInt( named.id, 10 ) || undefined;

export default {
    from: [
        {
            type: 'shortcode',
            tag: TAG,
            isMatch: ( attributes ) => !! recipeId( attributes ),
            attributes: {
                id: {
                    type: 'number',
                    shortcode: recipeId,
                },
                layout: {
                    type: 'string',
                    shortcode: ( { named } ) => named.layout,
                },
            },
        },
        {
            type: 'block',
            blocks: [ 'core/shortcode' ],
            isMatch: ( { text } ) => {
                const match = next( TAG, text ?? '' );

                // Only when the shortcode is all there is.
                return !! match && match.content === text.trim() && !! recipeId( match.shortcode.attrs );
            },
            transform: ( { text } ) => {
                const { attrs } = next( TAG, text ).shortcode;

                return createBlock( 'cooked/recipe', { id: recipeId( attrs ), layout: attrs.named.layout } );
            },
        },
    ],
};
