import { useBlockProps } from '@wordpress/block-editor';
import { Placeholder } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import icon from '../icon';

export default function Edit() {
    return (
        <div { ...useBlockProps() }>
            <Placeholder
                icon={ icon }
                label={ __( 'Recipe', 'cooked' ) }
                instructions={ __( 'No recipe chosen yet.', 'cooked' ) }
            />
        </div>
    );
}
