import { SelectControl, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { useRecipeEdits } from '../recipe-edits';

const { difficultyLevels = [] } = window.cookedBlocks ?? {};

const PARTS = [ 'prep_time', 'cook_time', 'rest_time' ];

export default function Details( { id } ) {
    const { values, setSettings } = useRecipeEdits( id );
    const settings = values.cooked_recipe;

    const setTime = ( name, value ) => {
        const times = { ...settings, [ name ]: value };
        const total = PARTS.reduce( ( sum, part ) => sum + ( parseFloat( times[ part ] ) || 0 ), 0 );

        setSettings( { [ name ]: value, total_time: String( Math.round( total * 1000 ) / 1000 ) }, name );
    };

    const number = ( label, value, onChange ) => (
        <TextControl __next40pxDefaultSize __nextHasNoMarginBottom type="number" min="0" step="any" label={ label } value={ value || '' } onChange={ onChange } />
    );

    return (
        <fieldset className="cooked-recipe-form__section">
            <legend>{ __( 'Details', 'cooked' ) }</legend>
            <div className="cooked-recipe-form__details">
                { number( __( 'Prep Time (minutes)', 'cooked' ), settings.prep_time, ( value ) => setTime( 'prep_time', value ) ) }
                { number( __( 'Cook Time (minutes)', 'cooked' ), settings.cook_time, ( value ) => setTime( 'cook_time', value ) ) }
                { number( __( 'Rest Time (minutes)', 'cooked' ), settings.rest_time, ( value ) => setTime( 'rest_time', value ) ) }
                { number( __( 'Total Time (minutes)', 'cooked' ), settings.total_time, ( value ) => setSettings( { total_time: value } ) ) }
                { number( __( 'Servings', 'cooked' ), settings.nutrition?.servings, ( servings ) =>
                    setSettings( { nutrition: { ...settings.nutrition, servings } } )
                ) }
                <SelectControl
                    __next40pxDefaultSize
                    __nextHasNoMarginBottom
                    label={ __( 'Difficulty Level', 'cooked' ) }
                    value={ settings.difficulty_level || '0' }
                    options={ [ { value: '0', label: '--' }, ...difficultyLevels ] }
                    onChange={ ( value ) => setSettings( { difficulty_level: value } ) }
                />
            </div>
        </fieldset>
    );
}
