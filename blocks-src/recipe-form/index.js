import { TextareaControl, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { useRecipeEdits } from '../recipe-edits';
import Details from './details';
import Directions from './directions';
import Ingredients from './ingredients';
import Photo from './photo';

/**
 * The form for a full recipe. loadRecipe() has to load the recipe first.
 *
 * @param {Object} props
 * @param {number} props.id Recipe ID.
 */
export default function RecipeForm( { id } ) {
    const { values, setValues, setSettings } = useRecipeEdits( id );
    const { excerpt, notes } = values.cooked_recipe;

    return (
        <div className="cooked-recipe-form">
            <TextControl
                __next40pxDefaultSize
                __nextHasNoMarginBottom
                className="cooked-recipe-form__title"
                label={ __( 'Recipe title', 'cooked' ) }
                value={ values.title }
                onChange={ ( title ) => setValues( { title } ) }
            />
            <Photo id={ values.featured_media } onChange={ ( image ) => setValues( { featured_media: image } ) } />
            <TextareaControl
                __nextHasNoMarginBottom
                label={ __( 'Recipe Excerpt', 'cooked' ) }
                rows={ 3 }
                value={ excerpt ?? '' }
                onChange={ ( value ) => setSettings( { excerpt: value } ) }
            />
            <Details id={ id } />
            <Ingredients id={ id } />
            <Directions id={ id } />
            <TextareaControl
                __nextHasNoMarginBottom
                label={ __( 'Recipe Notes', 'cooked' ) }
                rows={ 4 }
                value={ notes ?? '' }
                onChange={ ( value ) => setSettings( { notes: value } ) }
            />
        </div>
    );
}
