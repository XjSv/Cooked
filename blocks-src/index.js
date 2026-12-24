import { registerBlockType } from '@wordpress/blocks';

import './editor.scss';
import parts from './parts';
import recipe from './recipe';
import buttons from './recipe-buttons';
import shortcodes from './shortcodes';
import timer from './timer';

[ recipe, ...parts, buttons, ...shortcodes, timer ].forEach( ( { metadata, settings } ) => registerBlockType( metadata.name, { save: () => null, ...settings } ) );
