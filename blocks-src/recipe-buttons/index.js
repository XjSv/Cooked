import { InspectorControls, store as blockEditorStore } from '@wordpress/block-editor';
import { Disabled, Flex, Notice, PanelBody } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';

import { text, toggle } from '../controls';
import usePreviewProps from '../preview-props';
import { firstRecipeInPost } from '../recipe-edits';
import RecipeSelect, { useRecipe } from '../recipe/recipe-select';
import metadata from './block.json';

const JUMP = __( 'Jump to Recipe', 'cooked' );
const PRINT = __( 'Print', 'cooked' );

const ShowJump = toggle( 'showJump', __( 'Show the Jump to Recipe button', 'cooked' ) );
const JumpText = text( 'jumpText', __( 'Text of the Jump to Recipe button', 'cooked' ), { placeholder: JUMP } );
const ShowPrint = toggle( 'showPrint', __( 'Show the Print button', 'cooked' ) );
const PrintText = text( 'printText', __( 'Text of the Print button', 'cooked' ), { placeholder: PRINT } );

// The same HTML as the shortcodes, which only know the recipes in the post as it was last saved.
const Button = ( { className, icon, children } ) => (
    <span className={ className }>
        <a href="#recipe">
            <i className={ `cooked-icon cooked-icon-${ icon }` } aria-hidden="true" />
            <span className="cooked-action-label">{ children }</span>
        </a>
    </span>
);

function Edit( props ) {
    const { attributes, setAttributes } = props;
    const { id, showJump, showPrint, jumpText, printText } = attributes;
    const recipe = useRecipe( id );
    const hasRecipe = useSelect( ( select ) => !! ( id || firstRecipeInPost( select( blockEditorStore ) ) ), [ id ] );

    return (
        <div { ...usePreviewProps() }>
            <InspectorControls>
                <PanelBody title={ __( 'Buttons', 'cooked' ) }>
                    <Flex direction="column" gap={ 4 }>
                        <ShowJump { ...props } />
                        { showJump && <JumpText { ...props } /> }
                        <ShowPrint { ...props } />
                        { showPrint && <PrintText { ...props } /> }
                        <RecipeSelect
                            recipe={ recipe }
                            label={ __( 'Recipe', 'cooked' ) }
                            help={ __(
                                'Leave this empty to use the first recipe in the post. Jump to Recipe only shows when the recipe is in the post.',
                                'cooked'
                            ) }
                            onChange={ ( value ) => setAttributes( { id: value } ) }
                        />
                    </Flex>
                </PanelBody>
            </InspectorControls>
            { ! hasRecipe && (
                <Notice status="info" isDismissible={ false }>
                    { __( 'Visitors see these buttons once the post has a recipe.', 'cooked' ) }
                </Notice>
            ) }
            { showJump || showPrint ? (
                <Disabled>
                    { showJump && (
                        <Button className="cooked-jump-to-recipe" icon="angle-down">
                            { jumpText.trim() || JUMP }
                        </Button>
                    ) }{ ' ' }
                    { showPrint && (
                        <Button className="cooked-print" icon="print">
                            { printText.trim() || PRINT }
                        </Button>
                    ) }
                </Disabled>
            ) : (
                <p>{ __( 'Both buttons are turned off.', 'cooked' ) }</p>
            ) }
        </div>
    );
}

export default {
    metadata,
    settings: { icon: 'button', edit: Edit },
};
