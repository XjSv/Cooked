import { SelectControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import icon from '../icon';
import RecipeForm from '../recipe-form';
import metadata from './block.json';
import RecipeEdit from './edit';
import transforms from './transforms';

const { templates = [] } = window.cookedBlocks ?? {};

const Options = ( { attributes: { layout }, setAttributes } ) => (
    <SelectControl
        __next40pxDefaultSize
        __nextHasNoMarginBottom
        label={ __( 'Template', 'cooked' ) }
        value={ layout }
        options={ [ { value: '', label: __( "The recipe's own template", 'cooked' ) }, ...templates ] }
        onChange={ ( value ) => setAttributes( { layout: value } ) }
    />
);

export default {
    metadata,
    settings: {
        icon,
        transforms,
        edit: ( props ) => <RecipeEdit { ...props } title={ __( 'Recipe', 'cooked' ) } Form={ RecipeForm } Options={ Options } />,
    },
};
