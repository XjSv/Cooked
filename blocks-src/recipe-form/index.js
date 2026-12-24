import { TextareaControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { useRecipeEdits } from '../recipe-edits';
import Details from './details';
import Directions from './directions';
import Ingredients from './ingredients';
import Notes from './notes';
import Photo from './photo';
import Title from './title';

/**
 * The form for a full recipe. loadRecipe() has to load the recipe first.
 *
 * @param {Object} props
 * @param {number} props.id Recipe ID.
 */
export default function RecipeForm( { id } ) {
    const { values, setValues, setSettings } = useRecipeEdits( id );
    const { excerpt } = values.cooked_recipe;

    return (
        <div className="cooked-recipe-form">
            <Title id={ id } />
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
            <Notes id={ id } />
        </div>
    );
}
