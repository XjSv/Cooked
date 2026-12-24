import apiFetch from '@wordpress/api-fetch';
import { BlockControls, InspectorControls, store as blockEditorStore, useBlockProps } from '@wordpress/block-editor';
import { Button, Disabled, ExternalLink, Flex, Notice, PanelBody, Placeholder, SelectControl, ToolbarButton, ToolbarGroup } from '@wordpress/components';
import { useRefEffect } from '@wordpress/compose';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';

import icon from '../icon';
import { hasUnsavedChanges, loadRecipe } from '../recipe-edits';
import RecipeForm from '../recipe-form';
import Categories from '../recipe-form/categories';
import RecipeSelect, { useRecipe } from './recipe-select';
import UsageNotice from './usage-notice';

const { templates = [], darkMode = 'off', canCreate = false, editUrl = '' } = window.cookedBlocks ?? {};

/**
 * The post in the editor, or an empty object where recipes cannot be edited: in templates, synced
 * patterns, widgets, and in a recipe.
 *
 * @param {string} clientId Block.
 * @return {Object} Post.
 */
function useEditedPost( clientId ) {
    return useSelect(
        ( select ) => {
            const post = select( 'core/editor' )?.getCurrentPost() ?? {};
            const isPost = 'number' === typeof post.id && 'cp_recipe' !== post.type && ! post.type.startsWith( 'wp_' );
            const isInPattern = select( blockEditorStore ).getBlockParentsByBlockName( clientId, 'core/block' ).length > 0;

            return isPost && ! isInPattern ? post : {};
        },
        [ clientId ]
    );
}

export default function Edit( { attributes: { id, layout, edits }, setAttributes, clientId, context: { postId } } ) {
    const [ isEditing, setIsEditing ] = useState( false );
    const [ isBusy, setIsBusy ] = useState( false );
    const [ error, setError ] = useState( '' );

    const post = useEditedPost( clientId );
    const viewed = useRecipe( id );
    const editable = useSelect(
        ( select ) => {
            const { canUser, getEntityRecord } = select( coreStore );

            return id && post.id && canUser( 'update', { kind: 'postType', name: 'cp_recipe', id } )
                ? getEntityRecord( 'postType', 'cp_recipe', id )
                : undefined;
        },
        [ id, post.id ]
    );
    const recipe = editable ?? viewed;

    // The Dark Mode styles look for this attribute on <html>, as on the front end.
    const ref = useRefEffect( ( element ) => {
        if ( 'off' !== darkMode ) {
            element.ownerDocument.documentElement.dataset.cookedDarkMode = darkMode;
        }
    }, [] );
    const blockProps = useBlockProps( { ref } );

    const run = async ( task ) => {
        setIsBusy( true );
        setError( '' );
        try {
            await task();
        } catch ( { message } ) {
            setError( message );
        }
        setIsBusy( false );
    };
    const create = ( copy ) =>
        run( async () => {
            const { id: created, title } = await apiFetch( { path: '/cooked/v2/post-recipes', method: 'POST', data: { post: post.id, copy } } );
            await loadRecipe( created );
            // Unsaved changes go to the copy, and the original stays as it is.
            setAttributes( { id: created, edits: copy && { title, ...( hasUnsavedChanges( copy ) && edits ) } } );
            setIsEditing( true );
        } );
    const edit = () =>
        run( async () => {
            await loadRecipe( id );
            setIsEditing( true );
        } );
    const choose = ( value ) => {
        setIsEditing( false );
        setAttributes( { id: value, edits: undefined } );
    };

    const errorNotice = error && (
        <Notice status="error" onRemove={ () => setError( '' ) }>
            { error }
        </Notice>
    );

    if ( ! id ) {
        return (
            <div { ...blockProps }>
                { errorNotice }
                <Placeholder
                    icon={ icon }
                    label={ __( 'Recipe', 'cooked' ) }
                    instructions={ canCreate && post.id ? __( 'Create a recipe here, or choose one you already have.', 'cooked' ) : undefined }
                >
                    <Flex direction="column" gap={ 4 }>
                        { canCreate && post.id && (
                            <div>
                                <Button __next40pxDefaultSize variant="primary" isBusy={ isBusy } disabled={ isBusy } accessibleWhenDisabled onClick={ () => create() }>
                                    { __( 'Create a recipe', 'cooked' ) }
                                </Button>
                            </div>
                        ) }
                        <RecipeSelect
                            label={ __( 'Choose a recipe', 'cooked' ) }
                            placeholder={ __( 'Search recipes', 'cooked' ) }
                            onChange={ choose }
                        />
                    </Flex>
                </Placeholder>
            </div>
        );
    }

    const isOutdated = editable && ! editable.cooked_recipe;
    const isPublishedWithPost =
        'auto-draft' === editable?.status ||
        ( 'draft' === editable?.status && editable.cooked_recipe_info?.post === post.id && 'publish' !== post.status );
    const lockedBy = editable?.cooked_recipe_info?.locked_by;

    return (
        <div { ...blockProps }>
            { editable?.cooked_recipe && (
                <BlockControls>
                    <ToolbarGroup>
                        <ToolbarButton disabled={ isBusy } onClick={ isEditing ? () => setIsEditing( false ) : edit }>
                            { isEditing ? __( 'Preview', 'cooked' ) : __( 'Edit', 'cooked' ) }
                        </ToolbarButton>
                    </ToolbarGroup>
                </BlockControls>
            ) }
            <InspectorControls>
                <PanelBody title={ __( 'Recipe', 'cooked' ) }>
                    <Flex direction="column" gap={ 4 }>
                        <RecipeSelect recipe={ recipe } label={ __( 'Recipe', 'cooked' ) } onChange={ choose } />
                        <SelectControl
                            __next40pxDefaultSize
                            __nextHasNoMarginBottom
                            label={ __( 'Template', 'cooked' ) }
                            value={ layout }
                            options={ [ { value: '', label: __( "The recipe's own template", 'cooked' ) }, ...templates ] }
                            onChange={ ( value ) => setAttributes( { layout: value } ) }
                        />
                        { isEditing && editable?._links?.[ 'wp:action-assign-recipe_category' ] && <Categories id={ id } /> }
                        { editable && 'auto-draft' !== editable.status && (
                            <div>
                                <ExternalLink href={ editUrl + id }>{ __( 'Open the full recipe editor', 'cooked' ) }</ExternalLink>
                                <p>{ __( 'For nutrition, gallery, videos, substitutes and allergens. Save your changes here first.', 'cooked' ) }</p>
                            </div>
                        ) }
                    </Flex>
                </PanelBody>
            </InspectorControls>
            { errorNotice }
            { lockedBy && (
                <Notice status="warning" isDismissible={ false }>
                    {
                        /* translators: %s: name of a user */
                        sprintf( __( '%s is editing this recipe in the recipe editor right now.', 'cooked' ), lockedBy )
                    }
                </Notice>
            ) }
            { isOutdated && (
                <Notice status="warning" isDismissible={ false }>
                    { __( 'This recipe is from an old version of Cooked. Open it in the recipe editor and save it once to edit it here.', 'cooked' ) }
                </Notice>
            ) }
            { isPublishedWithPost && (
                <Notice status="info" isDismissible={ false }>
                    { __( 'This recipe is saved and published together with the post.', 'cooked' ) }
                </Notice>
            ) }
            { recipe && 'publish' !== recipe.status && ! isPublishedWithPost && (
                <Notice status="warning" isDismissible={ false }>
                    { __( 'This recipe is not published, so visitors cannot see it yet.', 'cooked' ) }
                </Notice>
            ) }
            { isEditing && editable && (
                <UsageNotice
                    id={ id }
                    postId={ post.id }
                    isCreatedHere={ editable.cooked_recipe_info?.post === post.id }
                    onCopy={ canCreate ? () => create( id ) : null }
                    isBusy={ isBusy }
                />
            ) }
            { isEditing ? (
                <RecipeForm id={ id } />
            ) : (
                <>
                    { hasUnsavedChanges( id, edits ) && (
                        <Notice status="info" isDismissible={ false }>
                            { __( 'The preview shows the recipe as it was last saved.', 'cooked' ) }
                        </Notice>
                    ) }
                    <Disabled>
                        <ServerSideRender
                            block="cooked/recipe"
                            attributes={ { id, layout } }
                            urlQueryArgs={ {
                                ...( postId && { post_id: postId } ),
                                // Loads the preview again when the recipe has been saved.
                                ...( editable && { modified: editable.modified } ),
                            } }
                        />
                    </Disabled>
                </>
            ) }
        </div>
    );
}
