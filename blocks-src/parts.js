import { CheckboxControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { all, choice, toggle } from './controls';
import RecipeDetails from './recipe-details/block.json';
import RecipeDirections from './recipe-directions/block.json';
import RecipeGallery from './recipe-gallery/block.json';
import RecipeIngredients from './recipe-ingredients/block.json';
import RecipeNotes from './recipe-notes/block.json';
import RecipeNutrition from './recipe-nutrition/block.json';
import Details from './recipe-form/details';
import Directions from './recipe-form/directions';
import Ingredients from './recipe-form/ingredients';
import Notes from './recipe-form/notes';
import Title from './recipe-form/title';
import RecipeEdit from './recipe/edit';

const { galleryRatios = [], moreDetails = [], nutrients = [] } = window.cookedBlocks ?? {};

const ShowHeading = toggle( 'showHeading', __( 'Show the heading', 'cooked' ) );
const Look = choice( 'look', __( 'Look', 'cooked' ), [
    { value: 'classic', label: __( 'Classic', 'cooked' ) },
    { value: 'modern', label: __( 'Modern', 'cooked' ) },
] );

// In the order in which they are shown.
const DETAILS = [
    [ 'author', __( 'Author', 'cooked' ) ],
    [ 'difficulty', __( 'Difficulty Level', 'cooked' ) ],
    [ 'servings', __( 'Servings', 'cooked' ) ],
    [ 'units', __( 'Unit buttons', 'cooked' ) ],
    [ 'units_dropdown', __( 'Unit dropdown', 'cooked' ) ],
    [ 'prep_time', __( 'Prep Time', 'cooked' ) ],
    [ 'rest_time', __( 'Rest Time', 'cooked' ) ],
    [ 'cook_time', __( 'Cook Time', 'cooked' ) ],
    [ 'total_time', __( 'Total Time', 'cooked' ) ],
    [ 'category', __( 'Category', 'cooked' ) ],
    [ 'taxonomies', __( 'Taxonomies', 'cooked' ) ],
    ...moreDetails.map( ( { value, label } ) => [ value, label ] ),
];

const DetailsOptions = ( { attributes: { details }, setAttributes } ) => (
    <fieldset className="cooked-block-options">
        <legend>{ __( 'Show', 'cooked' ) }</legend>
        { DETAILS.map( ( [ name, label ] ) => (
            <CheckboxControl
                key={ name }
                __nextHasNoMarginBottom
                label={ label }
                checked={ details.includes( name ) }
                onChange={ ( isChecked ) =>
                    setAttributes( {
                        details: DETAILS.map( ( [ other ] ) => other ).filter( ( other ) => ( other === name ? isChecked : details.includes( other ) ) ),
                    } )
                }
            />
        ) ) }
    </fieldset>
);

const KeyNumbers = ( { attributes: { tiles }, setAttributes } ) => (
    <fieldset className="cooked-block-options">
        <legend>{ __( 'Key numbers', 'cooked' ) }</legend>
        { nutrients.map( ( { value, label } ) => (
            <CheckboxControl
                key={ value }
                __nextHasNoMarginBottom
                label={ label }
                checked={ tiles.includes( value ) }
                onChange={ ( isChecked ) => setAttributes( { tiles: isChecked ? [ ...tiles, value ] : tiles.filter( ( other ) => other !== value ) } ) }
            />
        ) ) }
    </fieldset>
);
const TilesOptions = all( toggle( 'fullLabel', __( 'Show the button with the full label', 'cooked' ) ), KeyNumbers );

const AS_IN_RECIPE = { value: '', label: __( 'As set in the recipe', 'cooked' ) };
const YES_OR_NO = [ AS_IN_RECIPE, { value: 'true', label: __( 'Yes', 'cooked' ) }, { value: 'false', label: __( 'No', 'cooked' ) } ];

const GalleryOptions = all(
    choice( 'nav', __( 'Navigation', 'cooked' ), [
        AS_IN_RECIPE,
        { value: 'dots', label: __( 'Dots', 'cooked' ) },
        { value: 'thumbs', label: __( 'Thumbnails', 'cooked' ) },
        { value: 'none', label: __( 'None', 'cooked' ) },
    ] ),
    choice( 'ratio', __( 'Shape', 'cooked' ), [ AS_IN_RECIPE, ...galleryRatios ] ),
    choice( 'fit', __( 'Image fit', 'cooked' ), [
        AS_IN_RECIPE,
        { value: 'cover', label: __( 'Fill the space', 'cooked' ) },
        { value: 'contain', label: __( 'Show the whole image', 'cooked' ) },
    ] ),
    choice( 'loop', __( 'Start again after the last image', 'cooked' ), YES_OR_NO ),
    choice( 'autoplay', __( 'Play automatically', 'cooked' ), YES_OR_NO )
);

/** The form for one part. It has the title too, because a recipe can be created in it. */
const partForm =
    ( Part ) =>
    ( { id } ) => (
        <div className="cooked-recipe-form">
            <Title id={ id } />
            <Part id={ id } />
        </div>
    );

const part = ( metadata, icon, title, Options, Part ) => {
    const Form = Part && partForm( Part );

    return {
        metadata,
        settings: {
            icon,
            edit: ( props ) => <RecipeEdit { ...props } isPart title={ title } Form={ Form } Options={ Options } />,
        },
    };
};

export default [
    part(
        RecipeIngredients,
        'editor-ul',
        __( 'Recipe Ingredients', 'cooked' ),
        all( Look, toggle( 'checkboxes', __( 'Show checkboxes', 'cooked' ) ), ShowHeading ),
        Ingredients
    ),
    part(
        RecipeDirections,
        'editor-ol',
        __( 'Recipe Directions', 'cooked' ),
        all(
            Look,
            toggle( 'numbers', __( 'Show step numbers', 'cooked' ) ),
            ShowHeading,
            choice( 'media', __( 'Step photos and videos', 'cooked' ), [
                { value: 'below', label: __( 'Below the text', 'cooked' ) },
                { value: 'right', label: __( 'To the right of the text', 'cooked' ) },
            ] ),
            toggle( 'mediaToggle', __( 'Let visitors hide the step photos', 'cooked' ) )
        ),
        Directions
    ),
    part( RecipeDetails, 'info-outline', __( 'Recipe Details', 'cooked' ), all( Look, DetailsOptions ), Details ),
    part(
        RecipeNutrition,
        'chart-pie',
        __( 'Nutrition Facts', 'cooked' ),
        all(
            choice( 'display', __( 'Show as', 'cooked' ), [
                { value: 'label', label: __( 'Label', 'cooked' ) },
                { value: 'tiles', label: __( 'Tiles', 'cooked' ) },
            ] ),
            ( props ) => 'tiles' === props.attributes.display && <TilesOptions { ...props } />
        )
    ),
    part( RecipeNotes, 'edit-page', __( 'Recipe Notes', 'cooked' ), ShowHeading, Notes ),
    part( RecipeGallery, 'format-gallery', __( 'Recipe Gallery', 'cooked' ), GalleryOptions ),
];
