import { Button, TextareaControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { useRecipeEdits } from '../recipe-edits';
import BulkAdd from './bulk-add';
import Photo from './photo';
import Rows from './rows';

export default function Directions( { id } ) {
    const { values, setSettings } = useRecipeEdits( id );
    const [ isBulkAdding, setIsBulkAdding ] = useState( false );
    const rows = values.cooked_recipe.directions;
    const setRows = ( directions, field ) => setSettings( { directions }, field );

    return (
        <>
            <Rows
                name="directions"
                label={ __( 'Directions', 'cooked' ) }
                addLabel={ __( 'Add Direction', 'cooked' ) }
                empty={ { image: '', content: '' } }
                rows={ rows }
                onChange={ setRows }
                actions={
                    ! isBulkAdding && (
                        <Button __next40pxDefaultSize variant="tertiary" onClick={ () => setIsBulkAdding( true ) }>
                            { __( 'Bulk Add Directions', 'cooked' ) }
                        </Button>
                    )
                }
            >
                { ( row, change, number ) => (
                    <>
                        <TextareaControl
                            __nextHasNoMarginBottom
                            /* translators: %d: number of the step */
                            label={ sprintf( __( 'Step %d', 'cooked' ), number ) }
                            rows={ 3 }
                            value={ row.content ?? '' }
                            onChange={ ( content ) => change( { content } ) }
                        />
                        <Photo id={ Number( row.image ) || 0 } onChange={ ( image ) => change( { image: image ? String( image ) : '' } ) } />
                    </>
                ) }
            </Rows>
            { isBulkAdding && (
                <BulkAdd
                    label={ __( 'Bulk Add Directions', 'cooked' ) }
                    placeholder={ __( 'Preheat oven to 350°F.\nMix dry ingredients together.\nAdd wet ingredients and stir.', 'cooked' ) }
                    parse={ ( lines ) => lines.map( ( content ) => ( { image: '', content } ) ) }
                    onAdd={ ( added ) => {
                        setRows( [ ...rows, ...added ], 'directions bulk add' );
                        setIsBulkAdding( false );
                    } }
                    onClose={ () => setIsBulkAdding( false ) }
                />
            ) }
        </>
    );
}
