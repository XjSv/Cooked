import apiFetch from '@wordpress/api-fetch';
import { Button, Flex, Notice, TextareaControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { newRow } from './rows';

const { ajaxUrl, bulkAddNonce } = window.cookedBlocks ?? {};

// The list markers that Bulk Add in the recipe editor removes (cooked-bulk-add.js).
export const MARKER = /^(\d+\)\s+|\d+\.\s+|[a-z]+\)\s+|[•·\-*]\s+|[A-Z]+\.\s+|[IVX]+\.\s+)/;

const toLines = ( text ) =>
    text
        .split( /[\r\n]+/ )
        .map( ( line ) => line.trim().replace( MARKER, '' ).trim() )
        .filter( Boolean );

/**
 * Splits lines into amount, unit and name, as Bulk Add in the recipe editor does.
 *
 * @param {string[]} lines Lines.
 * @return {Promise<Object[]>} The parts of each line. "range" marks a line that starts with a range.
 */
export async function parseIngredients( lines ) {
    const body = new window.FormData();
    body.append( 'action', 'cooked_parse_bulk_ingredients' );
    body.append( 'nonce', bulkAddNonce );
    lines.forEach( ( line ) => body.append( 'lines[]', line ) );

    const { success, data } = await apiFetch( { url: ajaxUrl, method: 'POST', body } );
    if ( ! success ) {
        throw new Error( data.message );
    }

    return Object.values( data.parsed );
}

/**
 * Adds several rows at once, one per line.
 *
 * @param {Object}   props
 * @param {string}   props.label       Label of the text field.
 * @param {string}   props.placeholder Example.
 * @param {Function} props.parse       Turns lines into the fields of rows, may be async.
 * @param {Function} props.onAdd       Called with the new rows.
 * @param {Function} props.onClose     Called when the user cancels.
 */
export default function BulkAdd( { label, placeholder, parse, onAdd, onClose } ) {
    const [ text, setText ] = useState( '' );
    const [ isBusy, setIsBusy ] = useState( false );
    const [ error, setError ] = useState( '' );
    const lines = toLines( text );

    const add = async () => {
        setIsBusy( true );
        setError( '' );
        try {
            const items = lines.filter( ( line ) => ! line.endsWith( ':' ) );
            const parsed = items.length ? await parse( items ) : [];
            onAdd(
                lines.map( ( line ) =>
                    newRow(
                        line.endsWith( ':' )
                            ? { section_heading_name: line.slice( 0, -1 ).trim(), section_heading_element: 'div' }
                            : parsed.shift()
                    )
                )
            );
        } catch ( { message } ) {
            setError( message );
            setIsBusy( false );
        }
    };

    return (
        <div className="cooked-recipe-form__bulk-add">
            <TextareaControl
                __nextHasNoMarginBottom
                label={ label }
                help={ __( 'Enter one item per line. A line that ends with a colon becomes a section heading.', 'cooked' ) }
                placeholder={ placeholder }
                rows={ 6 }
                value={ text }
                onChange={ setText }
            />
            { error && (
                <Notice status="error" isDismissible={ false }>
                    { error }
                </Notice>
            ) }
            <Flex justify="flex-start" gap={ 2 }>
                <Button __next40pxDefaultSize variant="primary" isBusy={ isBusy } disabled={ isBusy || ! lines.length } accessibleWhenDisabled onClick={ add }>
                    { __( 'Add lines', 'cooked' ) }
                </Button>
                <Button __next40pxDefaultSize variant="tertiary" onClick={ onClose }>
                    { __( 'Cancel', 'cooked' ) }
                </Button>
            </Flex>
        </div>
    );
}
