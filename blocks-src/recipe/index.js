import { registerBlockType } from '@wordpress/blocks';

import icon from '../icon';
import metadata from './block.json';
import Edit from './edit';
import './editor.scss';
import transforms from './transforms';

registerBlockType( metadata.name, {
    icon,
    transforms,
    edit: Edit,
    save: () => null,
} );
