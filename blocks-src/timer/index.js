import { useBlockProps } from '@wordpress/block-editor';
import { Disabled, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';

import metadata from './block.json';

const UNITS = [
    [ 'hours', __( 'Hours', 'cooked' ) ],
    [ 'minutes', __( 'Minutes', 'cooked' ) ],
    [ 'seconds', __( 'Seconds', 'cooked' ) ],
];

function Edit( { name, attributes, setAttributes, isSelected } ) {
    const hasLength = UNITS.some( ( [ unit ] ) => attributes[ unit ] > 0 );

    return (
        <div { ...useBlockProps() }>
            { hasLength && (
                <Disabled>
                    <ServerSideRender block={ name } attributes={ attributes } />
                </Disabled>
            ) }
            { ( isSelected || ! hasLength ) && (
                <fieldset className="cooked-recipe-form">
                    <legend>{ __( 'Cooking Timer', 'cooked' ) }</legend>
                    <TextControl
                        __next40pxDefaultSize
                        __nextHasNoMarginBottom
                        label={ __( 'Label', 'cooked' ) }
                        placeholder={ __( 'ex. Simmer for 10 minutes', 'cooked' ) }
                        value={ attributes.label }
                        onChange={ ( label ) => setAttributes( { label } ) }
                    />
                    <div className="cooked-recipe-form__details">
                        { UNITS.map( ( [ unit, label ] ) => (
                            <TextControl
                                key={ unit }
                                __next40pxDefaultSize
                                __nextHasNoMarginBottom
                                type="number"
                                min="0"
                                label={ label }
                                value={ attributes[ unit ] || '' }
                                onChange={ ( value ) => setAttributes( { [ unit ]: Math.max( 0, parseInt( value, 10 ) || 0 ) } ) }
                            />
                        ) ) }
                    </div>
                </fieldset>
            ) }
        </div>
    );
}

export default {
    metadata,
    settings: { icon: 'clock', edit: Edit },
};
