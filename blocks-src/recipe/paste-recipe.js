import { Button, Flex, TextareaControl } from '@wordpress/components';
import { useFocusOnMount } from '@wordpress/compose';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { parseIngredients } from '../recipe-form/bulk-add';
import { isHeading, newRow } from '../recipe-form/rows';
import splitRecipe from './split-recipe';

/**
 * Turns the text of a recipe into values for the form.
 *
 * @param {string} text Text.
 * @return {Promise<Object>} values, and ranges: the ingredients that start with a range.
 */
async function parseRecipe( text ) {
    const { title, ingredients, directions, ...settings } = splitRecipe( text );
    if ( ! ingredients.length && ! directions.length ) {
        throw new Error(
            __( 'No ingredients or directions found. Put a line that says "Ingredients" above the ingredients and one that says "Directions" above the steps.', 'cooked' )
        );
    }

    const lines = ingredients.filter( ( row ) => ! isHeading( row ) ).map( ( { name } ) => name );
    const parsed = lines.length ? await parseIngredients( lines ) : [];
    const ranges = parsed.filter( ( { range } ) => range ).map( ( { name } ) => name );

    return {
        values: {
            title,
            cooked_recipe: {
                ...settings,
                ingredients: ingredients.map( ( row ) => {
                    if ( isHeading( row ) ) {
                        return newRow( row );
                    }
                    const { amount, measurement, name } = parsed.shift();

                    return newRow( { amount, measurement, name } );
                } ),
                directions: directions.map( newRow ),
            },
        },
        ranges,
    };
}

/**
 * Asks for the text of a recipe.
 *
 * @param {Object}   props
 * @param {boolean}  props.isBusy   Whether the recipe is being created.
 * @param {Function} props.onCreate Called with a function that parses the text.
 * @param {Function} props.onClose  Called when the user cancels.
 */
export default function PasteRecipe( { isBusy, onCreate, onClose } ) {
    const [ text, setText ] = useState( '' );
    const ref = useFocusOnMount();

    return (
        <div className="cooked-paste-recipe" ref={ ref }>
            <TextareaControl
                __nextHasNoMarginBottom
                label={ __( 'Recipe text', 'cooked' ) }
                help={ __(
                    'Start with the title. Put "Ingredients" and "Directions" on a line of their own, and each ingredient and step on its own line. You can check everything before you save.',
                    'cooked'
                ) }
                placeholder={ __(
                    'Pancakes\nServes 4\nPrep time: 10 minutes\n\nIngredients\n2 cups flour\n3 large eggs\n\nDirections\nMix everything.\nFry until golden.',
                    'cooked'
                ) }
                rows={ 12 }
                value={ text }
                onChange={ setText }
            />
            <Flex justify="flex-start" gap={ 2 }>
                <Button
                    __next40pxDefaultSize
                    variant="primary"
                    isBusy={ isBusy }
                    disabled={ isBusy || ! text.trim() }
                    accessibleWhenDisabled
                    onClick={ () => onCreate( () => parseRecipe( text ) ) }
                >
                    { __( 'Create a recipe from this text', 'cooked' ) }
                </Button>
                <Button __next40pxDefaultSize variant="tertiary" disabled={ isBusy } accessibleWhenDisabled onClick={ onClose }>
                    { __( 'Cancel', 'cooked' ) }
                </Button>
            </Flex>
        </div>
    );
}
