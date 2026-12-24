import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { Disabled, Flex, Notice, PanelBody, Placeholder, SelectControl } from '@wordpress/components';
import { useRefEffect } from '@wordpress/compose';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';

import icon from '../icon';
import RecipeSelect, { useRecipe } from './recipe-select';

const { templates = [], darkMode = 'off' } = window.cookedBlocks ?? {};

export default function Edit( { attributes: { id, layout }, setAttributes, context: { postId } } ) {
    const recipe = useRecipe( id );

    // The Dark Mode styles look for this attribute on <html>, as on the front end.
    const ref = useRefEffect( ( element ) => {
        if ( 'off' !== darkMode ) {
            element.ownerDocument.documentElement.dataset.cookedDarkMode = darkMode;
        }
    }, [] );
    const blockProps = useBlockProps( { ref } );

    if ( ! id ) {
        return (
            <div { ...blockProps }>
                <Placeholder icon={ icon } label={ __( 'Recipe', 'cooked' ) }>
                    <RecipeSelect
                        label={ __( 'Choose a recipe', 'cooked' ) }
                        placeholder={ __( 'Search recipes', 'cooked' ) }
                        onChange={ ( value ) => setAttributes( { id: value } ) }
                    />
                </Placeholder>
            </div>
        );
    }

    return (
        <div { ...blockProps }>
            <InspectorControls>
                <PanelBody title={ __( 'Recipe', 'cooked' ) }>
                    <Flex direction="column" gap={ 4 }>
                        <RecipeSelect
                            id={ id }
                            label={ __( 'Recipe', 'cooked' ) }
                            onChange={ ( value ) => setAttributes( { id: value } ) }
                        />
                        <SelectControl
                            __next40pxDefaultSize
                            __nextHasNoMarginBottom
                            label={ __( 'Template', 'cooked' ) }
                            value={ layout }
                            options={ [ { value: '', label: __( "The recipe's own template", 'cooked' ) }, ...templates ] }
                            onChange={ ( value ) => setAttributes( { layout: value } ) }
                        />
                    </Flex>
                </PanelBody>
            </InspectorControls>
            { recipe && 'publish' !== recipe.status && (
                <Notice status="warning" isDismissible={ false }>
                    { __( 'This recipe is not published, so visitors cannot see it yet.', 'cooked' ) }
                </Notice>
            ) }
            <Disabled>
                <ServerSideRender
                    block="cooked/recipe"
                    attributes={ { id, layout } }
                    urlQueryArgs={ postId ? { post_id: postId } : {} }
                />
            </Disabled>
        </div>
    );
}
