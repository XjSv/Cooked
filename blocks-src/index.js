import { registerBlockType } from '@wordpress/blocks';

import './editor.scss';
import parts from './parts';
import recipe from './recipe';
import timer from './timer';

[ recipe, ...parts, timer ].forEach( ( { metadata, settings } ) => registerBlockType( metadata.name, { save: () => null, ...settings } ) );
