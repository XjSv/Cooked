import apiFetch from '@wordpress/api-fetch';
import { BlockControls, InspectorControls, store as blockEditorStore } from '@wordpress/block-editor';
import { Button, Disabled, ExternalLink, Flex, Notice, PanelBody, Placeholder, ToolbarButton, ToolbarGroup } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';

import icon from '../icon';
import usePreviewProps from '../preview-props';
import { firstRecipeInPost, hasUnsavedChanges, loadRecipe, replaceRecipe, useCurrentEdits, useHasMainBlock, useIsFirstOfRecipe } from '../recipe-edits';
import Categories from '../recipe-form/categories';
import { RANGE_WARNING } from '../recipe-form/ingredients';
import PasteRecipe from './paste-recipe';
import RecipeSelect, { useRecipe } from './recipe-select';
import UsageNotice from './usage-notice';

const { canCreate = false, editUrl = '' } = window.cookedBlocks ?? {};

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

/**
 * Whether the post in the editor is for some readers only, by its password or because it is private.
 *
 * @return {boolean} Whether it is.
 */
const useIsRestrictedPost = () =>
    useSelect( ( select ) => {
        const { getEditedPostAttribute } = select( 'core/editor' ) ?? {};

        return !! getEditedPostAttribute && ( !! getEditedPostAttribute( 'password' ) || 'private' === getEditedPostAttribute( 'status' ) );
    }, [] );

const NothingToShow = () => (
    <p>{ __( 'Nothing to show here yet. The recipe has no content for this block, or the settings of Cooked hide it.', 'cooked' ) }</p>
);

/**
 * The editor of a block that shows a recipe or a part of one.
 *
 * @param {Object}         props
 * @param {string}         props.name          Block name.
 * @param {string}         props.title         Block title.
 * @param {Object}         props.attributes    Block attributes. All except "edits" are used for the preview.
 * @param {Function}       props.setAttributes Changes the attributes.
 * @param {string}         props.clientId      Block.
 * @param {Object}         props.context       Block context.
 * @param {Function|null}  props.Form          Form for the recipe, null when the block's content cannot be edited in a post.
 * @param {Function|null}  props.Options       Display options in the sidebar.
 * @param {boolean}        props.isPart        Whether the block shows a part. A new one takes the recipe that is in the post.
 */
export default function RecipeEdit( { name, title, attributes, setAttributes, clientId, context: { postId }, Form = null, Options = null, isPart = false } ) {
    const { id, edits, ...saved } = attributes;
    const [ isEditing, setIsEditing ] = useState( false );
    const [ isBusy, setIsBusy ] = useState( false );
    const [ error, setError ] = useState( '' );
    const [ isPasting, setIsPasting ] = useState( false );
    const [ ranges, setRanges ] = useState( [] );
    const content = useRef();
    const focus = useRef();

    const post = useEditedPost( clientId );
    const viewed = useRecipe( id );
    const isFirst = useIsFirstOfRecipe( clientId, id );
    const isRestrictedPost = useIsRestrictedPost();
    const { __unstableMarkNextChangeAsNotPersistent: skipUndoStep } = useDispatch( blockEditorStore );
    const canCreateHere = canCreate && post.id && Form;

    useEffect( () => {
        const inPost = isPart && ! id && post.id && firstRecipeInPost();
        if ( inPost ) {
            skipUndoStep();
            setAttributes( { id: inPost } );
        }
    }, [ post.id ] );
    useCurrentEdits( clientId, id );

    // The button that had the focus is gone after these changes.
    useEffect( () => {
        const target = focus.current && content.current?.querySelector( focus.current );
        if ( target ) {
            target.focus();
            focus.current = undefined;
        }
    }, [ id, isEditing, isPasting ] );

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
    const hasMainBlock = useHasMainBlock( id, editable?.cooked_recipe );

    const blockProps = usePreviewProps( content );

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
    const create = ( { copy, parse } = {} ) =>
        run( async () => {
            const pasted = await parse?.();
            const { id: created, title: copyTitle } = await apiFetch( { path: '/cooked/v2/post-recipes', method: 'POST', data: { post: post.id, copy } } );
            await loadRecipe( created );
            focus.current = '.cooked-recipe-form__title input';
            if ( copy ) {
                // Unsaved changes go to the copy, and the original stays as it is.
                replaceRecipe( copy, { id: created, edits: { ...( hasUnsavedChanges( copy ) && edits ), title: copyTitle } } );
            } else {
                setAttributes( { id: created, edits: pasted?.values } );
            }
            setRanges( pasted?.ranges ?? [] );
            setIsPasting( false );
            setIsEditing( true );
        } );
    const cancelPaste = () => {
        focus.current = '.cooked-recipe__paste';
        setIsPasting( false );
    };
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
                    label={ title }
                    instructions={ canCreateHere ? __( 'Create a recipe here, or choose one you already have.', 'cooked' ) : undefined }
                >
                    { isPasting ? (
                        <PasteRecipe isBusy={ isBusy } onCreate={ ( parse ) => create( { parse } ) } onClose={ cancelPaste } />
                    ) : (
                        <Flex direction="column" gap={ 4 }>
                            { canCreateHere && (
                                <Flex justify="flex-start" gap={ 2 } wrap>
                                    <Button __next40pxDefaultSize variant="primary" isBusy={ isBusy } disabled={ isBusy } accessibleWhenDisabled onClick={ () => create() }>
                                        { __( 'Create a recipe', 'cooked' ) }
                                    </Button>
                                    { ! isPart && (
                                        <Button
                                            __next40pxDefaultSize
                                            className="cooked-recipe__paste"
                                            variant="secondary"
                                            disabled={ isBusy }
                                            accessibleWhenDisabled
                                            onClick={ () => setIsPasting( true ) }
                                        >
                                            { __( 'Paste a recipe', 'cooked' ) }
                                        </Button>
                                    ) }
                                </Flex>
                            ) }
                            <RecipeSelect
                                label={ __( 'Choose a recipe', 'cooked' ) }
                                placeholder={ __( 'Search recipes', 'cooked' ) }
                                onChange={ choose }
                            />
                        </Flex>
                    ) }
                </Placeholder>
            </div>
        );
    }

    const isOutdated = editable && ! editable.cooked_recipe;
    const { post: createdIn, is_new: isUnpublished, members_only: isMembersOnly, locked_by: lockedBy } = editable?.cooked_recipe_info ?? {};
    const isCreatedHere = !! createdIn && createdIn === post.id;
    const isNew = isCreatedHere && isUnpublished;
    const isPostOpen = ! isRestrictedPost && ! isMembersOnly;
    const isPublishedWithPost = isNew && isPostOpen && hasMainBlock && ( 'publish' !== post.status || !! editable._links?.[ 'wp:action-publish' ] );

    return (
        <div { ...blockProps }>
            { Form && editable?.cooked_recipe && (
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
                        { Options && <Options attributes={ attributes } setAttributes={ setAttributes } /> }
                        { isEditing && ! isPart && editable?._links?.[ 'wp:action-assign-recipe_category' ] && <Categories id={ id } /> }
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
            { ranges.length > 0 && (
                <Notice status="warning" onRemove={ () => setRanges( [] ) }>
                    { RANGE_WARNING }
                    <ul className="cooked-recipe-usage">
                        { ranges.map( ( line, index ) => (
                            <li key={ index }>{ line }</li>
                        ) ) }
                    </ul>
                </Notice>
            ) }
            { isFirst && lockedBy && (
                <Notice status="warning" isDismissible={ false }>
                    {
                        /* translators: %s: name of a user */
                        sprintf( __( '%s is editing this recipe in the recipe editor right now.', 'cooked' ), lockedBy )
                    }
                </Notice>
            ) }
            { isFirst && isOutdated && (
                <Notice status="warning" isDismissible={ false }>
                    { __( 'This recipe is from an old version of Cooked. Open it in the recipe editor and save it once to edit it here.', 'cooked' ) }
                </Notice>
            ) }
            { isFirst && isPublishedWithPost && (
                <Notice status="info" isDismissible={ false }>
                    { __( 'This recipe is saved and published together with the post.', 'cooked' ) }
                </Notice>
            ) }
            { isFirst && isNew && ! isPublishedWithPost && (
                <Notice status="info" isDismissible={ false }>
                    { __( 'This recipe is saved with the post, and only this post shows it. It has no page of its own, and visitors do not find it in recipe lists or the search.', 'cooked' ) }
                </Notice>
            ) }
            { isFirst && isCreatedHere && ! isPostOpen && 'publish' === editable.status && (
                <Notice status="warning" isDismissible={ false }>
                    { __( 'This recipe is public: everyone can read it on its own page, also without access to this post.', 'cooked' ) }
                </Notice>
            ) }
            { isFirst && recipe && 'publish' !== recipe.status && ! isNew && (
                <Notice status="warning" isDismissible={ false }>
                    { __( 'This recipe is not published, so visitors cannot see it yet.', 'cooked' ) }
                </Notice>
            ) }
            { isEditing && editable && (
                <UsageNotice
                    id={ id }
                    postId={ post.id }
                    isCreatedHere={ isCreatedHere }
                    onCopy={ canCreate ? () => create( { copy: id } ) : null }
                    isBusy={ isBusy }
                />
            ) }
            { isEditing ? (
                <Form id={ id } />
            ) : (
                <>
                    { isFirst && hasUnsavedChanges( id, edits ) && (
                        <Notice status="info" isDismissible={ false }>
                            { __( 'The preview shows the recipe as it was last saved.', 'cooked' ) }
                        </Notice>
                    ) }
                    <Disabled>
                        <ServerSideRender
                            block={ name }
                            attributes={ { id, ...saved } }
                            EmptyResponsePlaceholder={ NothingToShow }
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
