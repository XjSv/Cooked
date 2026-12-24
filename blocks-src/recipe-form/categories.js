import { CheckboxControl } from '@wordpress/components';
import { useEntityRecords } from '@wordpress/core-data';
import { decodeEntities } from '@wordpress/html-entities';
import { __ } from '@wordpress/i18n';

import { useRecipeEdits } from '../recipe-edits';

export const QUERY = { per_page: -1, orderby: 'name', order: 'asc', context: 'view', _fields: 'id,name,parent' };

/** The categories in the order of their tree, each with its depth. */
export function toTree( terms, parent = 0, depth = 0 ) {
    return terms
        .filter( ( term ) => term.parent === parent )
        .flatMap( ( term ) => [ { ...term, depth }, ...toTree( terms, term.id, depth + 1 ) ] );
}

export default function Categories( { id } ) {
    const { values, setValues } = useRecipeEdits( id );
    const { records } = useEntityRecords( 'taxonomy', 'cp_recipe_category', QUERY );
    const chosen = values.recipe_category;

    if ( ! records?.length ) {
        return null;
    }

    return (
        <fieldset className="cooked-recipe-form__categories">
            <legend>{ __( 'Categories', 'cooked' ) }</legend>
            <div>
                { toTree( records ).map( ( { id: term, name, depth } ) => (
                    <div key={ term } style={ { marginInlineStart: depth * 16 } }>
                        <CheckboxControl
                            __nextHasNoMarginBottom
                            label={ decodeEntities( name ) }
                            checked={ chosen.includes( term ) }
                            onChange={ ( isChecked ) =>
                                setValues( { recipe_category: isChecked ? [ ...chosen, term ] : chosen.filter( ( other ) => other !== term ) } )
                            }
                        />
                    </div>
                ) ) }
            </div>
        </fieldset>
    );
}
