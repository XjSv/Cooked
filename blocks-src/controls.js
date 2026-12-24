import { RangeControl, SelectControl, TextControl, ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

// Each function makes a component for the sidebar that changes one attribute of a block.

export const toggle =
    ( attribute, label ) =>
    ( { attributes, setAttributes } ) => (
        <ToggleControl
            __nextHasNoMarginBottom
            label={ label }
            checked={ attributes[ attribute ] }
            onChange={ ( value ) => setAttributes( { [ attribute ]: value } ) }
        />
    );

export const choice =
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

export const all =
    ( ...controls ) =>
    ( props ) =>
        controls.map( ( Control, index ) => <Control key={ index } { ...props } /> );

export const text =
    ( attribute, label, props ) =>
    ( { attributes, setAttributes } ) => (
        <TextControl
            __next40pxDefaultSize
            __nextHasNoMarginBottom
            label={ label }
            value={ attributes[ attribute ] }
            onChange={ ( value ) => setAttributes( { [ attribute ]: value } ) }
            { ...props }
        />
    );

export const range =
    ( attribute, label, max ) =>
    ( { attributes, setAttributes } ) => (
        <RangeControl
            __next40pxDefaultSize
            __nextHasNoMarginBottom
            label={ label }
            min={ 1 }
            max={ max }
            value={ attributes[ attribute ] }
            onChange={ ( value ) => setAttributes( { [ attribute ]: value } ) }
        />
    );

export const Width = text( 'width', __( 'Width', 'cooked' ), { placeholder: '100%', help: __( 'In px or %, ex. 300px', 'cooked' ) } );
