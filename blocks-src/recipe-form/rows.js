import { Button, Flex, FlexBlock, FlexItem, TextControl } from '@wordpress/components';
import { useEffect, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Path, SVG } from '@wordpress/primitives';

// Not Dashicons: the editor's iframe does not load that font.
const icon = ( d ) => (
    <SVG xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
        <Path d={ d } fill="none" stroke="currentColor" strokeWidth="1.5" />
    </SVG>
);
export const UP = icon( 'M6 14.5l6-6 6 6' );
export const DOWN = icon( 'M6 9.5l6 6 6-6' );
export const REMOVE = icon( 'M7 7l10 10M17 7L7 17' );

const newKey = () => 'a' + ( 1000000 + Math.floor( Math.random() * 9000000 ) );

export const newRow = ( fields ) => ( { key: newKey(), ...fields } );

export const isHeading = ( row ) => undefined !== row.section_heading_name;

/**
 * A list of ingredients or directions: rows that can be added, moved and removed.
 *
 * @param {Object}   props
 * @param {string}   props.name     Setting name, for the undo steps.
 * @param {string}   props.label    Label of the list.
 * @param {string}   props.addLabel Label of the button that adds a row.
 * @param {Object}   props.empty    Fields of a new row.
 * @param {Array}    props.rows     Rows.
 * @param {Function} props.onChange Called with the new rows and the name of what changed.
 * @param {Function} props.children Renders the fields of a row: ( row, change, number ).
 * @param {Element}  props.actions  More buttons below the list.
 */
export default function Rows( { name, label, addLabel, empty, rows, onChange, children, actions } ) {
    const ref = useRef();
    const focus = useRef();

    useEffect( () => {
        if ( focus.current ) {
            const { key, target } = focus.current;
            const row = [ ...ref.current.querySelectorAll( '[data-row]' ) ].find( ( element ) => element.dataset.row === key );
            ( row?.querySelector( target ) ?? ref.current.querySelector( '.cooked-rows__add' ) ).focus();
            focus.current = undefined;
        }
    }, [ rows ] );

    const add = ( fields ) => {
        const row = newRow( fields );
        focus.current = { key: row.key, target: 'input, textarea' };
        onChange( [ ...rows, row ], `${ name } add ${ row.key }` );
    };
    const move = ( index, by ) => {
        const moved = [ ...rows ];
        const [ row ] = moved.splice( index, 1 );
        moved.splice( index + by, 0, row );
        focus.current = { key: row.key, target: by < 0 ? '.cooked-rows__up' : '.cooked-rows__down' };
        onChange( moved, `${ name } move ${ row.key } ${ index }` );
    };
    const remove = ( index ) => {
        const { key } = rows[ index + 1 ] ?? rows[ index - 1 ] ?? {};
        focus.current = { key, target: '.cooked-rows__remove' };
        onChange( rows.filter( ( row, position ) => position !== index ), `${ name } remove ${ rows[ index ].key }` );
    };

    let number = 0;

    return (
        <fieldset className="cooked-recipe-form__section" ref={ ref }>
            <legend>{ label }</legend>
            { rows.map( ( row, index ) => {
                number += isHeading( row ) ? 0 : 1;
                const change = ( fields ) =>
                    onChange(
                        rows.map( ( other ) => ( other === row ? { ...row, ...fields } : other ) ),
                        `${ name } ${ row.key } ${ Object.keys( fields ).join() }`
                    );

                return (
                    <Flex
                        key={ row.key }
                        className="cooked-rows__row"
                        align="flex-start"
                        gap={ 2 }
                        data-row={ row.key }
                        role="group"
                        /* translators: 1: "Ingredients" or "Directions", 2: position in the list */
                        aria-label={ sprintf( __( '%1$s: row %2$d', 'cooked' ), label, index + 1 ) }
                    >
                        <FlexBlock>
                            { isHeading( row ) ? (
                                <TextControl
                                    __next40pxDefaultSize
                                    __nextHasNoMarginBottom
                                    hideLabelFromVision
                                    className="cooked-rows__heading"
                                    label={ __( 'Section heading', 'cooked' ) }
                                    placeholder={ __( 'Section Heading', 'cooked' ) }
                                    value={ row.section_heading_name }
                                    onChange={ ( value ) => change( { section_heading_name: value } ) }
                                />
                            ) : (
                                children( row, change, number )
                            ) }
                        </FlexBlock>
                        <FlexItem className="cooked-rows__actions">
                            <Button
                                className="cooked-rows__up"
                                size="small"
                                icon={ UP }
                                label={ __( 'Move up', 'cooked' ) }
                                disabled={ 0 === index }
                                accessibleWhenDisabled
                                onClick={ () => move( index, -1 ) }
                            />
                            <Button
                                className="cooked-rows__down"
                                size="small"
                                icon={ DOWN }
                                label={ __( 'Move down', 'cooked' ) }
                                disabled={ rows.length - 1 === index }
                                accessibleWhenDisabled
                                onClick={ () => move( index, 1 ) }
                            />
                            <Button
                                className="cooked-rows__remove"
                                size="small"
                                icon={ REMOVE }
                                label={ __( 'Remove', 'cooked' ) }
                                onClick={ () => remove( index ) }
                            />
                        </FlexItem>
                    </Flex>
                );
            } ) }
            <Flex justify="flex-start" gap={ 2 } wrap>
                <Button __next40pxDefaultSize className="cooked-rows__add" variant="secondary" onClick={ () => add( empty ) }>
                    { addLabel }
                </Button>
                <Button
                    __next40pxDefaultSize
                    variant="tertiary"
                    onClick={ () => add( { section_heading_name: '', section_heading_element: 'div' } ) }
                >
                    { __( 'Add Section Heading', 'cooked' ) }
                </Button>
                { actions }
            </Flex>
        </fieldset>
    );
}
