import { CheckboxControl, SelectControl, ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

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

const { galleryRatios = [] } = window.cookedBlocks ?? {};

const toggle =
    ( attribute, label ) =>
    ( { attributes, setAttributes } ) => (
        <ToggleControl
            __nextHasNoMarginBottom
            label={ label }
            checked={ attributes[ attribute ] }
            onChange={ ( value ) => setAttributes( { [ attribute ]: value } ) }
        />
    );

const choice =
    ( attribute, label, options ) =>
    ( { attributes, setAttributes } ) => (
        <SelectControl
            __next40pxDefaultSize
            __nextHasNoMarginBottom
            label={ label }
            value={ attributes[ attribute ] }
            options={ options }
            onChange={ ( value ) => setAttributes( { [ attribute ]: value } ) }
        />
    );

const all =
    ( ...controls ) =>
    ( props ) =>
        controls.map( ( Control, index ) => <Control key={ index } { ...props } /> );

const ShowHeading = toggle( 'showHeading', __( 'Show the heading', 'cooked' ) );

// In the order in which they are shown.
const DETAILS = [
    [ 'author', __( 'Author', 'cooked' ) ],
    [ 'difficulty', __( 'Difficulty Level', 'cooked' ) ],
    [ 'servings', __( 'Servings and units', 'cooked' ) ],
    [ 'units', __( 'Unit buttons', 'cooked' ) ],
    [ 'prep_time', __( 'Prep Time', 'cooked' ) ],
    [ 'rest_time', __( 'Rest Time', 'cooked' ) ],
    [ 'cook_time', __( 'Cook Time', 'cooked' ) ],
    [ 'total_time', __( 'Total Time', 'cooked' ) ],
    [ 'taxonomies', __( 'Categories', 'cooked' ) ],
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
        all( toggle( 'checkboxes', __( 'Show checkboxes', 'cooked' ) ), ShowHeading ),
        Ingredients
    ),
    part(
        RecipeDirections,
        'editor-ol',
        __( 'Recipe Directions', 'cooked' ),
        all( toggle( 'numbers', __( 'Show step numbers', 'cooked' ) ), ShowHeading ),
        Directions
    ),
    part( RecipeDetails, 'info-outline', __( 'Recipe Details', 'cooked' ), DetailsOptions, Details ),
    part(
        RecipeNutrition,
        'chart-pie',
        __( 'Nutrition Facts', 'cooked' ),
        choice( 'display', __( 'Show as', 'cooked' ), [
            { value: 'label', label: __( 'Label', 'cooked' ) },
            { value: 'tiles', label: __( 'Tiles', 'cooked' ) },
        ] )
    ),
    part( RecipeNotes, 'edit-page', __( 'Recipe Notes', 'cooked' ), ShowHeading, Notes ),
    part( RecipeGallery, 'format-gallery', __( 'Recipe Gallery', 'cooked' ), GalleryOptions ),
];
