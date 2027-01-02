import { TextareaControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { useRecipeEdits } from '../recipe-edits';

export default function Notes( { id } ) {
    const { values, setSettings } = useRecipeEdits( id );

    return (
        <TextareaControl
            __nextHasNoMarginBottom
            label={ __( 'Recipe Notes', 'cooked' ) }
            rows={ 4 }
            value={ values.cooked_recipe.notes ?? '' }
            onChange={ ( value ) => setSettings( { notes: value } ) }
        />
    );
}
