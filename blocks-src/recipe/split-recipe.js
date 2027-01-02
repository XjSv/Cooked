import { __ } from '@wordpress/i18n';

import { MARKER } from '../recipe-form/bulk-add';

/** The words of comma-separated lists, longest first. English always works, also on a translated site. */
const words = ( ...lists ) =>
    [ ...new Set( lists.join().toLowerCase().split( ',' ).map( ( word ) => word.trim() ) ) ]
        .filter( Boolean )
        .sort( ( a, b ) => b.length - a.length );

/* translators: headings in the text of a recipe, separated by commas. Add the ones that are common in your language. */
const INGREDIENTS = words( 'ingredients', __( 'ingredients', 'cooked' ) );
const DIRECTIONS = words(
    'directions, instructions, method, preparation, steps',
    /* translators: headings in the text of a recipe, separated by commas. Add the ones that are common in your language. */
    __( 'directions, instructions, method, preparation, steps', 'cooked' )
);
const NOTES = words(
    'notes, note, recipe notes, tips',
    /* translators: headings in the text of a recipe, separated by commas. Add the ones that are common in your language. */
    __( 'notes, note, recipe notes, tips', 'cooked' )
);
// The form has no fields for these, so they go into the notes together with their heading.
const OTHER = words(
    'nutrition, nutrition facts, nutrition information, equipment',
    /* translators: headings in the text of a recipe, separated by commas. Add the ones that are common in your language. */
    __( 'nutrition, nutrition facts, nutrition information, equipment', 'cooked' )
);

/* translators: words that start a heading in a list of ingredients, such as "For the sauce". Separate them with commas. */
const HEADING_STARTS = words( 'for the', __( 'for the', 'cooked' ) );
/* translators: the word before the number of a step, such as "Step 1". */
const STEP_WORDS = words( 'step', __( 'step', 'cooked' ) );

const TIMES = {
    /* translators: labels in the text of a recipe, separated by commas. */
    prep_time: words( 'prep time, preparation time', __( 'prep time, preparation time', 'cooked' ) ),
    /* translators: labels in the text of a recipe, separated by commas. */
    cook_time: words( 'cook time, cooking time, baking time', __( 'cook time, cooking time, baking time', 'cooked' ) ),
    /* translators: labels in the text of a recipe, separated by commas. */
    rest_time: words( 'rest time, resting time', __( 'rest time, resting time', 'cooked' ) ),
    /* translators: labels in the text of a recipe, separated by commas. */
    total_time: words( 'total time', __( 'total time', 'cooked' ) ),
};
// Only above the ingredients and steps: "Rest: 10 minutes" can also be a step.
const SHORT_TIMES = {
    /* translators: labels in the text of a recipe, separated by commas. */
    prep_time: words( 'prep', __( 'prep', 'cooked' ) ),
    /* translators: labels in the text of a recipe, separated by commas. */
    cook_time: words( 'cook, bake', __( 'cook, bake', 'cooked' ) ),
    /* translators: labels in the text of a recipe, separated by commas. */
    rest_time: words( 'rest', __( 'rest', 'cooked' ) ),
    /* translators: labels in the text of a recipe, separated by commas. */
    total_time: words( 'total', __( 'total', 'cooked' ) ),
};
/* translators: labels before the number of servings in the text of a recipe, separated by commas. */
const SERVINGS = words( 'serves, servings, yield, yields, makes', __( 'serves, servings, yield, yields, makes', 'cooked' ) );
/* translators: words after the number of servings in the text of a recipe, separated by commas. */
const PORTIONS = words( 'servings, serving, portions, people', __( 'servings, serving, portions, people', 'cooked' ) );
/* translators: words and abbreviations for hours, separated by commas. */
const HOURS = words( 'hours, hour, hrs, hr, h', __( 'hours, hour, hrs, hr, h', 'cooked' ) );
/* translators: words and abbreviations for minutes, separated by commas. */
const MINUTES = words( 'minutes, minute, mins, min, m', __( 'minutes, minute, mins, min, m', 'cooked' ) );

const anyOf = ( list ) => list.map( ( word ) => word.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) ).join( '|' );

const FRACTIONS = { '¼': 0.25, '½': 0.5, '¾': 0.75, '⅓': 1 / 3, '⅔': 2 / 3 };
// Some sites repeat the unit for screen readers: "10 minutes mins".
const DURATION = new RegExp(
    `(\\d+\\s+\\d+/\\d+|\\d+/\\d+|\\d+[.,]\\d+|\\d*\\s*[¼½¾⅓⅔]|\\d+)\\s*(?:(${ anyOf( HOURS ) })|(?:${ anyOf( MINUTES ) }))?(?:\\s+(?:${ anyOf( [ ...HOURS, ...MINUTES ] ) }))?(?!\\p{L})\\.?`,
    'gu'
);
const PORTION_COUNT = new RegExp( `^(\\d+)(?:\\s+(?:${ anyOf( PORTIONS ) }))?\\.?$`, 'u' );
const STEP_NUMBER = new RegExp( `^(?:(?:${ anyOf( STEP_WORDS ) })\\s*\\d+(?!\\d)\\s*[.):–-]?|\\d+[.):](?=\\s|$)|\\d+$)\\s*`, 'iu' );

const toNumber = ( text ) =>
    text
        .replace( ',', '.' )
        .replace( /[¼½¾⅓⅔]/, ( symbol ) => ` ${ FRACTIONS[ symbol ] }` )
        .trim()
        .split( /\s+/ )
        .reduce( ( sum, part ) => {
            const [ top, bottom = 1 ] = part.split( '/' );

            return sum + top / bottom;
        }, 0 );

/** Minutes, or undefined when the text is anything else than one duration. A range is not one. */
function toMinutes( text ) {
    let minutes = 0;
    const rest = text.replace( DURATION, ( match, number, hours ) => {
        minutes += toNumber( number ) * ( hours ? 60 : 1 );

        return '';
    } );

    return Number.isFinite( minutes ) && minutes > 0 && ! rest.replace( /\band\b|[\s,&]/g, '' ) ? String( Math.round( minutes ) ) : undefined;
}

/**
 * Reads a time or the servings.
 *
 * @param {string}  text    One line, or a label and its value.
 * @param {boolean} isIntro Whether it is above the ingredients and steps.
 * @return {Array|undefined} Name and value.
 */
function toDetail( text, isIntro ) {
    const line = text.toLowerCase().trim();
    const valueAfter = ( labels ) => {
        const label = labels.find( ( word ) => line.startsWith( word ) && ! /^\p{L}/u.test( line.slice( word.length ) ) );

        return label && line.slice( label.length ).replace( /^\s*[:–-]?\s*/, '' );
    };

    const servings = ( valueAfter( SERVINGS ) ?? ( /\p{L}/u.test( line ) ? line : '' ) ).match( PORTION_COUNT );
    if ( servings ) {
        return [ 'servings', servings[ 1 ] ];
    }

    for ( const labels of isIntro ? [ TIMES, SHORT_TIMES ] : [ TIMES ] ) {
        for ( const [ name, list ] of Object.entries( labels ) ) {
            const minutes = toMinutes( valueAfter( list ) ?? '' );
            if ( minutes ) {
                return [ name, minutes ];
            }
        }
    }
}

const isBareLabel = ( line ) =>
    [ ...Object.values( TIMES ), ...Object.values( SHORT_TIMES ), SERVINGS ].flat().includes( line.toLowerCase().replace( /\s*:$/, '' ) );

const sectionHeading = ( text ) => ( { section_heading_name: text.replace( /\s*:$/, '' ), section_heading_element: 'div' } );

/**
 * Splits the text of a recipe into its parts. Text that fits nowhere else goes to the excerpt when it
 * is above the ingredients, so that the user sees it.
 *
 * @param {string} text Text.
 * @return {Object} title, ingredients, directions and the other settings that were found. The ingredients are whole lines in "name".
 */
export default function splitRecipe( text ) {
    const details = {};
    const intro = [];
    const ingredients = [];
    const directions = [];
    const notes = [];
    let section = 'intro';
    let continuesStep = false;

    const addDetails = ( found ) => {
        if ( ! found.length || found.some( ( detail ) => ! detail || ( details[ detail[ 0 ] ] ?? detail[ 1 ] ) !== detail[ 1 ] ) ) {
            return false;
        }
        Object.assign( details, Object.fromEntries( found ) );

        return true;
    };

    const rawLines = text.split( /\r\n|\r|\n/ ).map( ( line ) => line.replace( /\u00A0/g, ' ' ).trim() );
    for ( let index = 0; index < rawLines.length; index++ ) {
        const raw = rawLines[ index ];
        // Headings and bold text in Markdown.
        const isMarked = /^(#{1,6}\s|(\*\*|__).+\2:?$)/.test( raw ) && ! /[.!]\**$/.test( raw );
        const line = raw.replace( /^#{1,6}\s+/, '' ).replace( /\*\*|__/g, '' ).trim();
        if ( ! line ) {
            continuesStep = false;
            continue;
        }

        const isIntro = 'intro' === section;
        const parts = line.split( /[|•·]/ ).filter( ( part ) => part.trim() );
        if ( addDetails( parts.map( ( part ) => toDetail( part.replace( MARKER, '' ), isIntro ) ) ) ) {
            continue;
        }
        if ( isBareLabel( line ) ) {
            const next = rawLines.findIndex( ( other, position ) => position > index && other );
            if ( next > 0 && addDetails( [ toDetail( `${ line } ${ rawLines[ next ] }`, isIntro ) ] ) ) {
                index = next;
                continue;
            }
        }

        const [ , heading, extra ] = line.match( /^(.*?)\s*(?:\(([^)]*)\))?\s*:?$/ );
        const name = heading.toLowerCase().replace( /\s*:$/, '' );
        const target = Object.entries( { ingredients: INGREDIENTS, directions: DIRECTIONS, notes: NOTES, other: OTHER } ).find( ( [ , list ] ) =>
            list.includes( name )
        )?.[ 0 ];
        if ( target ) {
            section = 'other' === target ? 'notes' : target;
            continuesStep = false;
            if ( 'other' === target ) {
                notes.push( line );
            }
            addDetails( extra ? [ toDetail( extra, true ) ] : [] );
            continue;
        }

        if ( isIntro ) {
            intro.push( line );
        } else if ( 'notes' === section ) {
            notes.push( line );
        } else if ( 'ingredients' === section ) {
            const item = line.replace( /^(?:[-*]\s+)?(?:\[[ x]?\]|[▢☐☑□◻✓✔])\s*/i, '' ).replace( MARKER, '' ).trim();
            const isGroup = isMarked || item.endsWith( ':' ) || HEADING_STARTS.some( ( start ) => item.toLowerCase().startsWith( `${ start } ` ) );
            if ( item ) {
                ingredients.push( isGroup ? sectionHeading( item ) : { name: item } );
            }
        } else {
            const isNumbered = STEP_NUMBER.test( line );
            const step = line.replace( STEP_NUMBER, '' ).replace( isNumbered ? '' : MARKER, '' ).trim();
            const isGroup = step && ( isMarked || step.endsWith( ':' ) );
            if ( isGroup ) {
                directions.push( sectionHeading( step ) );
            } else if ( step && continuesStep && ! isNumbered && step === line ) {
                directions[ directions.length - 1 ].content += ` ${ step }`;
                continue;
            } else if ( step ) {
                directions.push( { image: '', content: step } );
            }
            continuesStep = isNumbered && !! step && ! isGroup;
        }
    }

    const { servings, ...times } = details;
    const sum = [ 'prep_time', 'cook_time', 'rest_time' ].reduce( ( total, part ) => total + Number( times[ part ] ?? 0 ), 0 );

    return {
        title: intro.shift() ?? '',
        ...( intro.length && { excerpt: intro.join( '\n' ) } ),
        ...( sum && { total_time: String( sum ) } ),
        ...times,
        ...( servings && { nutrition: { servings } } ),
        ...( notes.length && { notes: notes.join( '\n' ) } ),
        ingredients,
        directions,
    };
}
