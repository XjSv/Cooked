import { Button, Notice, SelectControl, TextControl } from '@wordpress/components';
import { useInstanceId } from '@wordpress/compose';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { useRecipeEdits } from '../recipe-edits';
import BulkAdd, { parseIngredients } from './bulk-add';
import Rows from './rows';

const { measurements = [] } = window.cookedBlocks ?? {};

export const RANGE_WARNING = __( 'Ranges are not supported as an amount. Enter one amount (e.g. 2) and put the range in the item name.', 'cooked' );

// The same check as in the recipe editor (cooked-bulk-add.js).
const isRange = ( amount ) => /[\d\u00BC-\u00BE\u2150-\u215E]\s*[-\u2013\u2014]\s*[\d\u00BC-\u00BE\u2150-\u215E]/.test( amount ?? '' );

function Ingredient( { row, onChange } ) {
    const warningId = useInstanceId( Ingredient, 'cooked-range-warning' );
    const hasRange = isRange( row.amount );

    return (
        <>
            <div className="cooked-recipe-form__ingredient">
                <TextControl
                    __next40pxDefaultSize
                    __nextHasNoMarginBottom
                    hideLabelFromVision
                    label={ __( 'Amount', 'cooked' ) }
                    placeholder={ __( 'Amount', 'cooked' ) }
                    aria-invalid={ hasRange || undefined }
                    aria-describedby={ hasRange ? warningId : undefined }
                    value={ row.amount ?? '' }
                    onChange={ ( amount ) => onChange( { amount } ) }
                />
                <SelectControl
                    __next40pxDefaultSize
                    __nextHasNoMarginBottom
                    hideLabelFromVision
                    label={ __( 'Measurement', 'cooked' ) }
                    value={ row.measurement || '' }
                    options={ [ { value: '', label: '--' }, ...measurements ] }
                    onChange={ ( measurement ) => onChange( { measurement } ) }
                />
                <TextControl
                    __next40pxDefaultSize
                    __nextHasNoMarginBottom
                    hideLabelFromVision
                    label={ __( 'Item', 'cooked' ) }
                    placeholder={ __( 'ex. Eggs, Milk, etc.', 'cooked' ) }
                    value={ row.name ?? '' }
                    onChange={ ( name ) => onChange( { name } ) }
                />
            </div>
            { hasRange && (
                <p id={ warningId } className="cooked-recipe-form__warning" role="status">
                    { RANGE_WARNING }
                </p>
            ) }
        </>
    );
}

export default function Ingredients( { id } ) {
    const { values, setSettings } = useRecipeEdits( id );
    const [ isBulkAdding, setIsBulkAdding ] = useState( false );
    const [ hasBulkRange, setHasBulkRange ] = useState( false );
    const rows = values.cooked_recipe.ingredients;
    const setRows = ( ingredients, field ) => setSettings( { ingredients }, field );

    return (
        <>
            <Rows
                name="ingredients"
                label={ __( 'Ingredients', 'cooked' ) }
                addLabel={ __( 'Add Ingredient', 'cooked' ) }
                empty={ { amount: '', measurement: '', name: '' } }
                rows={ rows }
                onChange={ setRows }
                actions={
                    ! isBulkAdding && (
                        <Button __next40pxDefaultSize variant="tertiary" onClick={ () => setIsBulkAdding( true ) }>
                            { __( 'Bulk Add Ingredients', 'cooked' ) }
                        </Button>
                    )
                }
            >
                { ( row, change ) => <Ingredient row={ row } onChange={ change } /> }
            </Rows>
            { hasBulkRange && (
                <Notice status="warning" onRemove={ () => setHasBulkRange( false ) }>
                    { RANGE_WARNING }
                </Notice>
            ) }
            { isBulkAdding && (
                <BulkAdd
                    label={ __( 'Bulk Add Ingredients', 'cooked' ) }
                    placeholder={ __( '2 cups flour\n1 tsp salt\n1/2 cup sugar\n3 large eggs', 'cooked' ) }
                    parse={ async ( lines ) => {
                        const parsed = await parseIngredients( lines );
                        setHasBulkRange( parsed.some( ( { range } ) => range ) );

                        return parsed.map( ( { amount, measurement, name } ) => ( { amount, measurement, name } ) );
                    } }
                    onAdd={ ( added ) => {
                        setRows( [ ...rows, ...added ], 'ingredients bulk add' );
                        setIsBulkAdding( false );
                    } }
                    onClose={ () => setIsBulkAdding( false ) }
                />
            ) }
        </>
    );
}
