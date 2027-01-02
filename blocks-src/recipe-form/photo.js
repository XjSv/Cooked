import { MediaUpload, MediaUploadCheck } from '@wordpress/block-editor';
import { Button, Flex } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';

export default function Photo( { id, onChange } ) {
    const image = useSelect(
        ( select ) => ( id ? select( coreStore ).getEntityRecord( 'postType', 'attachment', id, { context: 'view' } ) : undefined ),
        [ id ]
    );
    const { source_url: url } = image?.media_details?.sizes?.thumbnail ?? image ?? {};

    return (
        <Flex className="cooked-recipe-form__photo" justify="flex-start" gap={ 2 }>
            { url && <img src={ url } alt={ image.alt_text } /> }
            <MediaUploadCheck>
                <MediaUpload
                    allowedTypes={ [ 'image' ] }
                    value={ id }
                    onSelect={ ( { id: chosen } ) => onChange( chosen ) }
                    render={ ( { open } ) => (
                        <Button __next40pxDefaultSize variant="tertiary" onClick={ open }>
                            { id ? __( 'Change Image', 'cooked' ) : __( 'Add Image', 'cooked' ) }
                        </Button>
                    ) }
                />
            </MediaUploadCheck>
            { !! id && (
                <Button __next40pxDefaultSize variant="tertiary" isDestructive onClick={ () => onChange( 0 ) }>
                    { __( 'Remove image', 'cooked' ) }
                </Button>
            ) }
        </Flex>
    );
}
