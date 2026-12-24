import apiFetch from '@wordpress/api-fetch';
import { store as blockEditorStore } from '@wordpress/block-editor';
import { serialize } from '@wordpress/blocks';
import { store as coreStore } from '@wordpress/core-data';
import { dispatch, resolveSelect, select, useDispatch, useSelect } from '@wordpress/data';
import { useMemo } from '@wordpress/element';
import { addAction, addFilter } from '@wordpress/hooks';
import { decodeEntities } from '@wordpress/html-entities';
import { __ } from '@wordpress/i18n';

// Unsaved changes to a recipe are in the "edits" attribute of its blocks. WordPress does not write a
// "local" attribute to the post, but it covers it with undo and with the post's Save button.

const BLOCK = 'cooked/recipe';
const EDITOR = 'core/editor';
const DRAFTS = [ 'draft', 'auto-draft' ];

/**
 * The recipes this page has loaded into the form, by ID.
 * original: the values it was loaded with. saved: the values that were saved last.
 * server: the settings as the server returned them last.
 */
const recipes = new Map();

const isEqual = ( a, b ) => JSON.stringify( a ) === JSON.stringify( b );

/** Decodes the text once, as a browser does for the fields of the recipe editor. */
function decode( value ) {
    if ( Array.isArray( value ) ) {
        return value.map( decode );
    }
    if ( value && 'object' === typeof value ) {
        return Object.fromEntries( Object.entries( value ).map( ( [ key, item ] ) => [ key, decode( item ) ] ) );
    }

    return 'string' === typeof value ? decodeEntities( value ) : value;
}

const merge = ( values, changes ) => ( {
    ...values,
    ...changes,
    cooked_recipe: { ...values?.cooked_recipe, ...changes?.cooked_recipe },
} );

const recipeBlocks = ( { getBlocksByName, getBlockAttributes }, id ) =>
    getBlocksByName( BLOCK ).filter( ( clientId ) => getBlockAttributes( clientId )?.id === id );

function findEdits( blockEditor, id ) {
    const clientId = recipeBlocks( blockEditor, id ).find( ( block ) => blockEditor.getBlockAttributes( block ).edits );

    return clientId && blockEditor.getBlockAttributes( clientId ).edits;
}

/**
 * Whether a recipe has changes that are not saved yet.
 *
 * @param {number}           id    Recipe ID.
 * @param {Object|undefined} edits Changes in its block.
 * @return {boolean} Whether there are any.
 */
export function hasUnsavedChanges( id, edits = findEdits( select( blockEditorStore ), id ) ) {
    const recipe = recipes.get( id );

    return !! recipe && ! isEqual( merge( recipe.original, edits ), recipe.saved );
}

const autosaveLock = ( id ) => `cooked-recipe-${ id }`;

/**
 * Loads a recipe for the form. A recipe without unsaved changes is loaded again, because it may have
 * been changed in the recipe editor.
 *
 * @param {number} id Recipe ID.
 */
export async function loadRecipe( id ) {
    if ( recipes.has( id ) && ( findEdits( select( blockEditorStore ), id ) || hasUnsavedChanges( id ) ) ) {
        return;
    }

    dispatch( coreStore ).invalidateResolution( 'getEntityRecord', [ 'postType', 'cp_recipe', id ] );
    const recipe = await resolveSelect( coreStore ).getEntityRecord( 'postType', 'cp_recipe', id );
    if ( ! recipe ) {
        throw new Error( __( 'The recipe could not be loaded.', 'cooked' ) );
    }

    const values = {
        // WordPress leaves out the title of an auto-draft.
        title: recipe.title.raw ?? '',
        featured_media: recipe.featured_media,
        recipe_category: recipe.recipe_category,
        cooked_recipe: decode( recipe.cooked_recipe ),
    };
    recipes.set( id, { original: values, saved: values, server: recipe.cooked_recipe } );
}

let lastField;

/**
 * The values of a loaded recipe with the unsaved changes, and functions to change them.
 *
 * @param {number} id Recipe ID.
 * @return {Object} values, setValues( changes ) and setSettings( changes ).
 */
export function useRecipeEdits( id ) {
    const edits = useSelect( ( selectStore ) => findEdits( selectStore( blockEditorStore ), id ), [ id ] );
    const values = useMemo( () => merge( recipes.get( id )?.original, edits ), [ id, edits ] );
    const { updateBlockAttributes, __unstableMarkLastChangeAsPersistent: endUndoStep } = useDispatch( blockEditorStore );

    const setValues = ( changes, field = Object.keys( changes ).join() ) => {
        const blockEditor = select( blockEditorStore );

        // Changes to the same attribute are one undo step, so each field starts its own.
        if ( lastField !== `${ id } ${ field }` ) {
            lastField = `${ id } ${ field }`;
            endUndoStep();
        }
        updateBlockAttributes( recipeBlocks( blockEditor, id ), { edits: merge( findEdits( blockEditor, id ), changes ) } );

        // An autosave would mark the draft post as saved, without its recipe.
        const { status } = select( coreStore ).getEntityRecord( 'postType', 'cp_recipe', id );
        if ( DRAFTS.includes( select( EDITOR ).getCurrentPost().status ) && ! DRAFTS.includes( status ) ) {
            dispatch( EDITOR ).lockPostAutosaving( autosaveLock( id ) );
        }
    };

    return {
        values,
        setValues,
        setSettings: ( changes, field = Object.keys( changes ).join() ) => setValues( { cooked_recipe: changes }, field ),
    };
}

/** Whether a row of a list was left empty. A photo or a field of another plugin counts as content. */
function isEmptyRow( { key, section_heading_element: element, ...fields } ) {
    return Object.values( fields ).every( ( value ) => ! value || ( 'string' === typeof value && ! value.trim() ) || ( Array.isArray( value ) && ! value.length ) );
}

const changedFields = ( values, saved ) =>
    Object.fromEntries( Object.entries( values ).filter( ( [ key, value ] ) => ! isEqual( value, saved[ key ] ) ) );

async function saveRecipe( id, isPostPublished ) {
    const loaded = recipes.get( id );
    const recipe = select( coreStore ).getEntityRecord( 'postType', 'cp_recipe', id );
    const values = merge( loaded.original, findEdits( select( blockEditorStore ), id ) );
    const isNew = 'auto-draft' === recipe.status;

    const { cooked_recipe: settings, ...changes } = changedFields( values, loaded.saved );
    const changedSettings = settings ? changedFields( settings, loaded.saved.cooked_recipe ) : {};
    if ( ! isNew && ! settings && ! Object.keys( changes ).length ) {
        return;
    }

    if ( settings ) {
        const { cooked_recipe: current } = await apiFetch( { path: `/wp/v2/cooked_recipe/${ id }?context=edit&_fields=cooked_recipe` } );
        if ( Object.keys( changedSettings ).some( ( key ) => ! isEqual( current?.[ key ], loaded.server[ key ] ) ) ) {
            throw new Error( __( 'The recipe was changed somewhere else in the meantime. Copy your changes to it and reload this page.', 'cooked' ) );
        }
    }

    for ( const list of [ 'ingredients', 'directions' ] ) {
        if ( changedSettings[ list ] ) {
            changedSettings[ list ] = changedSettings[ list ].filter( ( row ) => ! isEmptyRow( row ) );
        }
    }

    if ( isNew ) {
        // The server publishes a draft recipe together with its post, but this post is published already.
        changes.status = isPostPublished && recipe._links?.[ 'wp:action-publish' ] ? 'publish' : 'draft';
        changes.title = values.title;
    }

    // Always with cooked_recipe: the server then also updates the recipe's generated content.
    const updated = await dispatch( coreStore ).saveEntityRecord(
        'postType',
        'cp_recipe',
        { id, ...changes, cooked_recipe: changedSettings },
        { throwOnError: true }
    );
    recipes.set( id, { ...loaded, saved: values, server: updated.cooked_recipe } );
    dispatch( EDITOR ).unlockPostAutosaving( autosaveLock( id ) );
}

const loadedRecipesInPost = () => {
    const { getBlocksByName, getBlockAttributes } = select( blockEditorStore );
    const ids = getBlocksByName( BLOCK ).map( ( clientId ) => getBlockAttributes( clientId )?.id );

    return [ ...new Set( ids ) ].filter( ( id ) => recipes.has( id ) );
};

// Before the post: publishing it only publishes recipes that are saved.
addFilter( 'editor.preSavePost', 'cooked/save-recipes', async ( edits, options ) => {
    const { status } = select( EDITOR ).getCurrentPost();

    for ( const id of loadedRecipesInPost() ) {
        const recipe = select( coreStore ).getEntityRecord( 'postType', 'cp_recipe', id );

        // An autosave or a preview must not change a recipe that visitors can see.
        if ( ! ( options?.isAutosave || options?.isPreview ) || ( DRAFTS.includes( status ) && DRAFTS.includes( recipe.status ) ) ) {
            await saveRecipe( id, 'publish' === status && 'publish' === ( edits.status ?? status ) );
        }
    }

    return edits;
} );

addAction( 'editor.savePost', 'cooked/refresh-recipes', () => {
    const inPost = loadedRecipesInPost();

    // A recipe that was taken out of the post is not saved anymore.
    [ ...recipes.keys() ]
        .filter( ( id ) => ! inPost.includes( id ) )
        .forEach( ( id ) => dispatch( EDITOR ).unlockPostAutosaving( autosaveLock( id ) ) );

    inPost.forEach( ( id ) => {
        // Saving the post can have published the recipe.
        dispatch( coreStore ).invalidateResolution( 'getEntityRecord', [ 'postType', 'cp_recipe', id ] );

        // After a preview, the post still has something to save. WordPress sets the content to a function too.
        if ( hasUnsavedChanges( id ) ) {
            dispatch( EDITOR ).editPost( { content: ( { blocks = [] } ) => serialize( blocks ) }, { undoIgnore: true } );
        }
    } );
} );
