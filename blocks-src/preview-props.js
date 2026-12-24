import { useBlockProps } from '@wordpress/block-editor';
import { useRefEffect } from '@wordpress/compose';

const { darkMode = 'off' } = window.cookedBlocks ?? {};

/**
 * The props for the element of a block with a preview.
 *
 * @return {Object} Props.
 */
export default function usePreviewProps() {
    // The Dark Mode styles look for this attribute on <html>, as on the front end.
    const ref = useRefEffect( ( element ) => {
        if ( 'off' !== darkMode ) {
            element.ownerDocument.documentElement.dataset.cookedDarkMode = darkMode;
        }
    }, [] );

    return useBlockProps( { ref } );
}
