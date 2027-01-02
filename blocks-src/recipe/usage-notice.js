import apiFetch from '@wordpress/api-fetch';
import { ExternalLink, Notice } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __, _n, sprintf } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';

/**
 * Says where else the recipe is used, and offers to copy it.
 *
 * @param {Object}        props
 * @param {number}        props.id            Recipe ID.
 * @param {number}        props.postId        Post in the editor.
 * @param {boolean}       props.isCreatedHere Whether the recipe was created in this post.
 * @param {Function|null} props.onCopy        Copies the recipe, null when the user may not create recipes.
 * @param {boolean}       props.isBusy        Whether it is being copied.
 */
export default function UsageNotice( { id, postId, isCreatedHere, onCopy, isBusy } ) {
    const [ { total, posts }, setUsage ] = useState( { total: 0, posts: [] } );

    useEffect( () => {
        let isCurrent = true;
        setUsage( { total: 0, posts: [] } );
        apiFetch( { path: addQueryArgs( `/cooked/v2/post-recipes/${ id }/posts`, { exclude: postId } ) } )
            .then( ( usage ) => isCurrent && setUsage( usage ) )
            // The general text stays.
            .catch( () => {} );

        return () => {
            isCurrent = false;
        };
    }, [ id, postId ] );

    if ( isCreatedHere && ! total ) {
        return null;
    }

    const more = total - posts.length;

    return (
        <Notice
            status="info"
            isDismissible={ false }
            actions={ onCopy ? [ { label: __( 'Make a copy', 'cooked' ), onClick: onCopy, disabled: isBusy } ] : [] }
        >
            { __( 'Your changes show everywhere this recipe is used, not only in this post.', 'cooked' ) }
            { total > 0 && (
                <ul className="cooked-recipe-usage">
                    { posts.map( ( { id: post, title, link } ) => (
                        <li key={ post }>
                            <ExternalLink href={ link }>{ decodeEntities( title ) || __( '(no title)', 'cooked' ) }</ExternalLink>
                        </li>
                    ) ) }
                    { more > 0 && (
                        <li>
                            {
                                /* translators: %d: number of posts */
                                sprintf( _n( '%d more post', '%d more posts', more, 'cooked' ), more )
                            }
                        </li>
                    ) }
                </ul>
            ) }
        </Notice>
    );
}
