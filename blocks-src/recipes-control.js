import { Button, Flex, FlexBlock } from '@wordpress/components';
import { useEntityRecords } from '@wordpress/core-data';
import { Fragment, useEffect, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { DOWN, REMOVE, UP } from './recipe-form/rows';
import RecipeSelect, { FIELDS, toOption } from './recipe/recipe-select';

/**
 * A list of recipes that can be added, moved and removed.
 *
 * @param {Object}   props
 * @param {string}   props.label    Label of the list.
 * @param {string}   props.help     Help text.
 * @param {number[]} props.value    Recipe IDs.
 * @param {Function} props.onChange Called with the new recipe IDs.
 * @param {Function} props.children Renders more fields below a recipe: ( id, name ).
 */
export default function RecipesControl( { label, help, value, onChange, children } ) {
    const ref = useRef();
    const focus = useRef();
    const { records } = useEntityRecords(
        'postType',
        'cp_recipe',
        // Only published recipes show in a list. Another one has its ID as its name here.
        { ...FIELDS, include: value, per_page: 100 },
        { enabled: value.length > 0 }
    );
    const nameOf = ( id ) => {
        const recipe = records?.find( ( record ) => record.id === id );

        return recipe ? toOption( recipe ).label : `#${ id }`;
    };

    useEffect( () => {
        if ( focus.current ) {
            ( ref.current.querySelector( focus.current ) ?? ref.current.querySelector( 'input' ) ).focus();
            focus.current = undefined;
        }
    }, [ value ] );

    const move = ( index, by ) => {
        const moved = [ ...value ];
        moved.splice( index + by, 0, ...moved.splice( index, 1 ) );
        focus.current = `[data-recipe="${ value[ index ] }"] .cooked-recipes__${ by < 0 ? 'up' : 'down' }`;
        onChange( moved );
    };
    const remove = ( index ) => {
        focus.current = `[data-recipe="${ value[ index + 1 ] ?? value[ index - 1 ] }"] .cooked-recipes__remove`;
        onChange( value.filter( ( id, position ) => position !== index ) );
    };

    return (
        <fieldset className="cooked-block-options" ref={ ref }>
            <legend>{ label }</legend>
            { value.map( ( id, index ) => {
                const name = nameOf( id );

                return (
                    <Fragment key={ id }>
                        <Flex data-recipe={ id } gap={ 1 }>
                            <FlexBlock>{ name }</FlexBlock>
                            <Button
                                className="cooked-recipes__up"
                                size="small"
                                icon={ UP }
                                /* translators: %s: recipe title */
                                label={ sprintf( __( 'Move up: %s', 'cooked' ), name ) }
                                disabled={ 0 === index }
                                accessibleWhenDisabled
                                onClick={ () => move( index, -1 ) }
                            />
                            <Button
                                className="cooked-recipes__down"
                                size="small"
                                icon={ DOWN }
                                /* translators: %s: recipe title */
                                label={ sprintf( __( 'Move down: %s', 'cooked' ), name ) }
                                disabled={ value.length - 1 === index }
                                accessibleWhenDisabled
                                onClick={ () => move( index, 1 ) }
                            />
                            <Button
                                className="cooked-recipes__remove"
                                size="small"
                                icon={ REMOVE }
                                /* translators: %s: recipe title */
                                label={ sprintf( __( 'Remove: %s', 'cooked' ), name ) }
                                onClick={ () => remove( index ) }
                            />
                        </Flex>
                        { children?.( id, name ) }
                    </Fragment>
                );
            } ) }
            <RecipeSelect
                label={ __( 'Add a recipe', 'cooked' ) }
                placeholder={ __( 'Search recipes', 'cooked' ) }
                help={ help }
                onChange={ ( id ) => id && ! value.includes( id ) && onChange( [ ...value, id ] ) }
            />
        </fieldset>
    );
}
