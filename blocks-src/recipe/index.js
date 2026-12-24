import { registerBlockType } from '@wordpress/blocks';

import icon from '../icon';
import metadata from './block.json';
import Edit from './edit';

registerBlockType( metadata.name, {
    icon,
    edit: Edit,
    save: () => null,
} );
