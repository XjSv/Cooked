import { registerBlockType } from '@wordpress/blocks';

import './editor.scss';
import { all, choice, range, toggle } from './controls';
import parts from './parts';
import recipe from './recipe';
import buttons from './recipe-buttons';
import roundup from './roundup';
import shortcodes, { shortcode, termOptions } from './shortcodes';
import timer from './timer';

[ recipe, ...parts, buttons, ...shortcodes, roundup, timer ].forEach( ( { metadata, settings } ) => registerBlockType( metadata.name, { save: () => null, ...settings } ) );

// For Cooked Pro's blocks.
window.cookedBlocks = {
    ...window.cookedBlocks,
    controls: { all, choice, range, toggle, termOptions },
    registerShortcodeBlock: ( name, { settings, ...options } ) =>
        registerBlockType( name, { save: () => null, ...shortcode( { name }, options ).settings, ...settings } ),
};
