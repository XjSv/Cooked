import { ComboboxControl } from '@wordpress/components';
import { useDebounce } from '@wordpress/compose';
import { store as coreStore, useEntityRecords } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __, sprintf } from '@wordpress/i18n';

// The view context, because not every writer may edit recipes.
const FIELDS = { context: 'view', _fields: 'id,title,status' };

const toOption = ( { id, title, status } ) => {
    const name = ( 'auto-draft' !== status && decodeEntities( title.rendered ) ) || __( '(no title)', 'cooked' );

    return {
        value: String( id ),
        /* translators: %s: recipe title */
        label: 'publish' === status ? name : sprintf( __( '%s (not published)', 'cooked' ), name ),
    };
};

/**
 * The recipe with this ID, or undefined while it loads and when the user may not read it.
 *
 * @param {number|undefined} id Recipe ID.
 * @return {Object|undefined} Recipe.
 */
export function useRecipe( id ) {
    return useSelect(
        ( select ) => ( id ? select( coreStore ).getEntityRecord( 'postType', 'cp_recipe', id, FIELDS ) : undefined ),
        [ id ]
    );
}

export default function RecipeSelect( { recipe, onChange, ...props } ) {
    const [ search, setSearch ] = useState( '' );
    const debouncedSearch = useDebounce( setSearch, 250 );
    const id = recipe?.id;

    // Asking for unpublished recipes is an error for users who may not edit recipes.
    const canEdit = useSelect(
        ( select ) => select( coreStore ).canUser( 'create', { kind: 'postType', name: 'cp_recipe' } ),
        []
    );

    const { records } = useEntityRecords(
        'postType',
        'cp_recipe',
        {
            ...FIELDS,
            per_page: 20,
            status: canEdit ? 'publish,future,draft,pending,private' : 'publish',
            ...( search && { search, search_columns: 'post_title' } ),
        },
        { enabled: undefined !== canEdit }
    );

    // The chosen recipe may have been saved since the list was loaded.
    const options = ( records ?? [] ).map( ( record ) => toOption( record.id === id ? recipe : record ) );
    if ( recipe && ! options.some( ( { value } ) => value === String( id ) ) ) {
        options.unshift( toOption( recipe ) );
    }

    return (
        <ComboboxControl
            __next40pxDefaultSize
            __nextHasNoMarginBottom
            value={ id ? String( id ) : null }
            options={ options }
            onFilterValueChange={ debouncedSearch }
            onChange={ ( value ) => onChange( value ? Number( value ) : undefined ) }
            { ...props }
        />
    );
}
