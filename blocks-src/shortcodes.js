import { InspectorControls } from '@wordpress/block-editor';
import { CheckboxControl, Disabled, Flex, PanelBody, Placeholder, SelectControl, TextControl } from '@wordpress/components';
import { useEntityRecords } from '@wordpress/core-data';
import { decodeEntities } from '@wordpress/html-entities';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';

import Browse from './browse/block.json';
import Categories from './categories/block.json';
import { all, choice, range, toggle, Width } from './controls';
import icon from './icon';
import usePreviewProps from './preview-props';
import RecipeCard from './recipe-card/block.json';
import { QUERY, toTree } from './recipe-form/categories';
import RecipeList from './recipe-list/block.json';
import RecipeSelect, { useRecipe } from './recipe/recipe-select';
import RecipesControl from './recipes-control';
import RelatedRecipes from './related-recipes/block.json';
import Search from './search/block.json';

// The blocks for shortcodes that do not show a recipe itself, but lead to recipes.

const { relatedBy = [] } = window.cookedBlocks ?? {};

const ShowImage = toggle( 'showImage', __( 'Show the photo', 'cooked' ) );
const ShowExcerpt = toggle( 'showExcerpt', __( 'Show the excerpt', 'cooked' ) );
const ShowAuthor = toggle( 'showAuthor', __( 'Show the author', 'cooked' ) );
const Columns = range( 'columns', __( 'Columns', 'cooked' ), 6 );

/**
 * The options of a SelectControl for terms, indented as their tree.
 *
 * @param {Object[]} terms Terms with an id, name and parent.
 * @return {Object[]} Options.
 */
export const termOptions = ( terms ) =>
    toTree( terms ).map( ( { id, name, depth } ) => ( {
        value: String( id ),
        label: '\u00a0'.repeat( depth * 3 ) + decodeEntities( name ),
    } ) );

/** A list of all recipe categories. */
const category =
    ( attribute, label, none ) =>
    ( { attributes, setAttributes } ) => {
        const { records } = useEntityRecords( 'taxonomy', 'cp_recipe_category', QUERY );

        return (
            <SelectControl
                __next40pxDefaultSize
                __nextHasNoMarginBottom
                label={ label }
                value={ String( attributes[ attribute ] ?? '' ) }
                options={ [ { value: '', label: none }, ...termOptions( records ?? [] ) ] }
                onChange={ ( value ) => setAttributes( { [ attribute ]: Number( value ) || undefined } ) }
            />
        );
    };

const InlineFilters = toggle( 'inlineFilters', __( 'Always show the filters open', 'cooked' ) );
const Filters = all(
    toggle( 'showFilters', __( 'Show the filters', 'cooked' ) ),
    ( props ) => props.attributes.showFilters && <InlineFilters { ...props } />
);
const ShowSorting = toggle( 'showSorting', __( 'Let visitors choose the order', 'cooked' ) );
const Compact = toggle( 'compact', __( 'Compact search box', 'cooked' ) );

const ShowSearch = toggle( 'showSearch', __( 'Show the search box', 'cooked' ) );
const PerPage = ( { attributes: { show }, setAttributes } ) => (
    <TextControl
        __next40pxDefaultSize
        __nextHasNoMarginBottom
        type="number"
        min="1"
        label={ __( 'Recipes per page', 'cooked' ) }
        help={ __( 'Leave this empty to use the number from the settings of Cooked.', 'cooked' ) }
        value={ show || '' }
        onChange={ ( value ) => setAttributes( { show: Math.max( 0, parseInt( value, 10 ) || 0 ) } ) }
    />
);
const BrowseOptions = all(
    category( 'category', __( 'Category', 'cooked' ), __( 'All categories', 'cooked' ) ),
    choice( 'sort', __( 'Order', 'cooked' ), [
        { value: '', label: __( 'As in the settings of Cooked', 'cooked' ) },
        { value: 'date_desc', label: __( 'Newest first', 'cooked' ) },
        { value: 'date_asc', label: __( 'Oldest first', 'cooked' ) },
        { value: 'title_asc', label: __( 'Alphabetical (A-Z)', 'cooked' ) },
        { value: 'title_desc', label: __( 'Alphabetical (Z-A)', 'cooked' ) },
    ] ),
    PerPage,
    Columns,
    ShowSearch,
    ( props ) =>
        props.attributes.showSearch && (
            <>
                <Filters { ...props } />
                { /* A chosen order is fixed. */ }
                { ! props.attributes.sort && <ShowSorting { ...props } /> }
                <Compact { ...props } />
            </>
        ),
    ShowExcerpt,
    toggle( 'showPagination', __( 'Show the page numbers', 'cooked' ) )
);

const CardOptions = all(
    choice( 'style', __( 'Style', 'cooked' ), [
        { value: '', label: __( 'Default', 'cooked' ) },
        { value: 'centered', label: __( 'Centered', 'cooked' ) },
        { value: 'modern', label: __( 'Modern', 'cooked' ) },
        { value: 'modern-centered', label: __( 'Modern, centered', 'cooked' ) },
    ] ),
    Width,
    ShowImage,
    toggle( 'showTitle', __( 'Show the title', 'cooked' ) ),
    ShowExcerpt,
    ShowAuthor
);

const NewestRecipes = all(
    choice( 'orderby', __( 'Show', 'cooked' ), [
        { value: 'date', label: __( 'The newest recipes', 'cooked' ) },
        { value: 'modified', label: __( 'The recipes changed last', 'cooked' ) },
        { value: 'rand', label: __( 'Random recipes', 'cooked' ) },
    ] ),
    range( 'show', __( 'Number of recipes', 'cooked' ), 20 )
);
const ListOptions = all(
    ( { attributes: { recipes }, setAttributes } ) => (
        <RecipesControl
            label={ __( 'Recipes', 'cooked' ) }
            help={ __( 'Leave this empty to show the newest or random recipes.', 'cooked' ) }
            value={ recipes }
            onChange={ ( value ) => setAttributes( { recipes: value } ) }
        />
    ),
    ( props ) => ! props.attributes.recipes.length && <NewestRecipes { ...props } />,
    Width,
    ShowImage,
    ShowAuthor
);

const CategoriesOptions = all(
    choice( 'style', __( 'Show as', 'cooked' ), [
        { value: 'block', label: __( 'Cards', 'cooked' ) },
        { value: 'list', label: __( 'List', 'cooked' ) },
    ] ),
    category( 'childOf', __( 'Categories', 'cooked' ), __( 'All main categories', 'cooked' ) ),
    toggle( 'showEmpty', __( 'Show categories without recipes', 'cooked' ) )
);

const RelatedTitle = ( { attributes: { title = __( 'Related Recipes', 'cooked' ) }, setAttributes } ) => (
    <TextControl
        __next40pxDefaultSize
        __nextHasNoMarginBottom
        label={ __( 'Heading', 'cooked' ) }
        help={ __( 'Leave this empty for no heading.', 'cooked' ) }
        value={ title }
        onChange={ ( value ) => setAttributes( { title: value } ) }
    />
);
const RelatedBy = ( { attributes: { match }, setAttributes } ) => (
    <fieldset className="cooked-block-options">
        <legend>{ __( 'Related by', 'cooked' ) }</legend>
        { relatedBy.map( ( { value, label } ) => (
            <CheckboxControl
                key={ value }
                __nextHasNoMarginBottom
                label={ label }
                checked={ match.includes( value ) }
                onChange={ ( isChecked ) => setAttributes( { match: isChecked ? [ ...match, value ] : match.filter( ( other ) => other !== value ) } ) }
            />
        ) ) }
    </fieldset>
);
const RelatedOptions = all(
    RelatedTitle,
    range( 'limit', __( 'Number of recipes', 'cooked' ), 12 ),
    Columns,
    RelatedBy,
    ( { attributes: { include }, setAttributes } ) => (
        <RecipesControl
            label={ __( 'Always show', 'cooked' ) }
            help={ __( 'These come first. Related recipes fill the other places.', 'cooked' ) }
            value={ include }
            onChange={ ( value ) => setAttributes( { include: value } ) }
        />
    ),
    ShowImage,
    ShowExcerpt,
    ShowAuthor
);

const SearchOptions = all( Filters, ShowSorting, Compact );

/** The recipe a block is for. */
const Recipe = ( { attributes: { id }, setAttributes } ) => (
    <RecipeSelect recipe={ useRecipe( id ) } label={ __( 'Recipe', 'cooked' ) } onChange={ ( value ) => setAttributes( { id: value } ) } />
);

/**
 * A block that shows the output of its shortcode.
 *
 * @param {Object}   metadata     Content of block.json.
 * @param {Object}   options
 * @param {string}   options.title        Block title.
 * @param {string}   options.blockIcon    Icon in the inserter.
 * @param {Function} options.Options      Options in the sidebar.
 * @param {string}   options.emptyText    Text for when there is nothing to show.
 * @param {string}   options.instructions Asks for a recipe, for a block that needs one.
 * @param {string}   options.description  Shown instead of a preview, for a block that only works on the page.
 * @return {Object} Block.
 */
export function shortcode( metadata, { title, blockIcon, Options, emptyText, instructions, description } ) {
    const Empty = () => <p>{ emptyText }</p>;

    const Edit = ( props ) => {
        const { name, attributes, setAttributes, context } = props;
        const needsRecipe = instructions && ! attributes.id;

        return (
            <div { ...usePreviewProps() }>
                { Options && (
                    <InspectorControls>
                        <PanelBody title={ title }>
                            <Flex direction="column" gap={ 4 }>
                                { instructions && <Recipe { ...props } /> }
                                <Options { ...props } />
                            </Flex>
                        </PanelBody>
                    </InspectorControls>
                ) }
                { description && <Placeholder icon={ icon } label={ title } instructions={ description } /> }
                { needsRecipe && (
                    <Placeholder icon={ icon } label={ title } instructions={ instructions }>
                        <RecipeSelect
                            label={ __( 'Choose a recipe', 'cooked' ) }
                            placeholder={ __( 'Search recipes', 'cooked' ) }
                            onChange={ ( id ) => setAttributes( { id } ) }
                        />
                    </Placeholder>
                ) }
                { ! description && ! needsRecipe && (
                    <Disabled>
                        <ServerSideRender
                            block={ name }
                            attributes={ attributes }
                            EmptyResponsePlaceholder={ Empty }
                            urlQueryArgs={ context.postId ? { post_id: context.postId } : {} }
                        />
                    </Disabled>
                ) }
            </div>
        );
    };

    return { metadata, settings: { icon: blockIcon, edit: Edit } };
}

export default [
    shortcode( RecipeCard, {
        title: __( 'Recipe Card', 'cooked' ),
        blockIcon: 'id',
        Options: CardOptions,
        emptyText: __( 'The card shows once this recipe is published.', 'cooked' ),
        instructions: __( 'Choose the recipe to link to.', 'cooked' ),
    } ),
    shortcode( RecipeList, {
        title: __( 'Recipe List', 'cooked' ),
        blockIcon: 'list-view',
        Options: ListOptions,
        emptyText: __( 'There are no published recipes to show.', 'cooked' ),
    } ),
    shortcode( Browse, {
        title: __( 'Browse Recipes', 'cooked' ),
        blockIcon: 'grid-view',
        Options: BrowseOptions,
        emptyText: __( 'Public recipes are disabled in the settings of Cooked.', 'cooked' ),
    } ),
    shortcode( Search, {
        title: __( 'Recipe Search', 'cooked' ),
        blockIcon: 'search',
        Options: SearchOptions,
    } ),
    shortcode( Categories, {
        title: __( 'Recipe Categories', 'cooked' ),
        blockIcon: 'category',
        Options: CategoriesOptions,
        emptyText: __( 'There are no categories to show.', 'cooked' ),
    } ),
    shortcode( RelatedRecipes, {
        title: __( 'Related Recipes', 'cooked' ),
        blockIcon: 'networking',
        Options: RelatedOptions,
        instructions: __( 'Choose the recipe to find related ones for. In a template for recipes, leave this empty.', 'cooked' ),
    } ),
];
