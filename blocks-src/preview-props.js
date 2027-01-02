import { useBlockProps } from '@wordpress/block-editor';
import { useMergeRefs, useRefEffect } from '@wordpress/compose';

const { darkMode = 'off' } = window.cookedBlocks ?? {};

/**
 * The props for the element of a block with a preview.
 *
 * @param {Object=} elementRef Ref for the element.
 * @return {Object} Props.
 */
export default function usePreviewProps( elementRef ) {
    // The Dark Mode styles look for this attribute on <html>, as on the front end.
    const ref = useRefEffect( ( element ) => {
        if ( 'off' !== darkMode ) {
            element.ownerDocument.documentElement.dataset.cookedDarkMode = darkMode;
        }
    }, [] );

    return useBlockProps( { ref: useMergeRefs( [ ref, elementRef ] ) } );
}
