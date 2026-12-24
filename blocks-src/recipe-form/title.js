import { TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { useRecipeEdits } from '../recipe-edits';

export default function Title( { id } ) {
    const { values, setValues } = useRecipeEdits( id );

    return (
        <TextControl
            __next40pxDefaultSize
            __nextHasNoMarginBottom
            className="cooked-recipe-form__title"
            label={ __( 'Recipe title', 'cooked' ) }
            value={ values.title }
            onChange={ ( title ) => setValues( { title } ) }
        />
    );
}
