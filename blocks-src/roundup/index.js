import { BlockControls, InspectorControls, RichText } from '@wordpress/block-editor';
import { Disabled, Flex, PanelBody, ToolbarButton, ToolbarGroup } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';

import { all, toggle } from '../controls';
import usePreviewProps from '../preview-props';
import RecipesControl from '../recipes-control';
import metadata from './block.json';

const Options = all(
    toggle( 'numbers', __( 'Number the recipes', 'cooked' ) ),
    toggle( 'showImage', __( 'Show the photo', 'cooked' ) ),
    toggle( 'showExcerpt', __( 'Show the excerpt', 'cooked' ) ),
    toggle( 'showAuthor', __( 'Show the author', 'cooked' ) )
);

const NothingToShow = () => <p>{ __( 'The recipes show here once they are published.', 'cooked' ) }</p>;

function Edit( props ) {
    const { name, attributes, setAttributes, context } = props;
    const { items } = attributes;
    const [ isEditing, setIsEditing ] = useState( ! items.length );

    const noteOf = ( id ) => items.find( ( item ) => item.id === id )?.note ?? '';
    const setNote = ( id, note ) => setAttributes( { items: items.map( ( item ) => ( item.id === id ? { id, note } : item ) ) } );

    return (
        <div { ...usePreviewProps() }>
            { items.length > 0 && (
                <BlockControls>
                    <ToolbarGroup>
                        <ToolbarButton onClick={ () => setIsEditing( ! isEditing ) }>
                            { isEditing ? __( 'Preview', 'cooked' ) : __( 'Edit', 'cooked' ) }
                        </ToolbarButton>
                    </ToolbarGroup>
                </BlockControls>
            ) }
            <InspectorControls>
                <PanelBody title={ __( 'Recipe Roundup', 'cooked' ) }>
                    <Flex direction="column" gap={ 4 }>
                        <Options { ...props } />
                    </Flex>
                </PanelBody>
            </InspectorControls>
            { isEditing || ! items.length ? (
                <div className="cooked-recipe-form">
                    <RecipesControl
                        label={ __( 'Recipe Roundup', 'cooked' ) }
                        help={ __( 'Visitors only see published recipes.', 'cooked' ) }
                        value={ items.map( ( { id } ) => id ) }
                        onChange={ ( ids ) => {
                            // Without this, adding the first recipe would switch to the preview.
                            setIsEditing( true );
                            setAttributes( { items: ids.map( ( id ) => ( { id, note: noteOf( id ) } ) ) } );
                        } }
                    >
                        { ( id, recipe ) => (
                            <RichText
                                identifier={ `note-${ id }` }
                                className="cooked-recipes__note"
                                /* translators: %s: recipe title */
                                aria-label={ sprintf( __( 'Note for: %s', 'cooked' ), recipe ) }
                                placeholder={ __( 'Add a note…', 'cooked' ) }
                                allowedFormats={ [ 'core/bold', 'core/italic', 'core/link' ] }
                                value={ noteOf( id ) }
                                onChange={ ( note ) => setNote( id, note ) }
                            />
                        ) }
                    </RecipesControl>
                </div>
            ) : (
                <Disabled>
                    <ServerSideRender
                        block={ name }
                        attributes={ attributes }
                        EmptyResponsePlaceholder={ NothingToShow }
                        urlQueryArgs={ context.postId ? { post_id: context.postId } : {} }
                    />
                </Disabled>
            ) }
        </div>
    );
}

export default {
    metadata,
    settings: { icon: 'editor-ol', edit: Edit },
};
