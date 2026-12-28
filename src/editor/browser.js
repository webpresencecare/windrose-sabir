/**
 * Translating with the browser's own translator (the Translator API of Chrome and Edge on a computer). Free, no key;
 * the texts stay on the person's computer. The browser downloads a language the first time it is used.
 *
 * The translator knows plain text only and damages HTML, in some languages even addresses. So it never sees a tag:
 * a text is cut at its paragraphs, list items and line breaks, and in each piece every inline element is replaced by a
 * short numbered marker. The elements, untouched, are put back at the markers. When a marker does not come back, the
 * piece is tried with another form of marker, and at last each part between the tags is translated alone: plainer,
 * but links and formatting always stay.
 */

/** Elements that end a sentence: what stands on either side is translated apart. */
const BOUNDARIES =
	'address,article,aside,blockquote,br,caption,dd,details,div,dl,dt,figcaption,figure,h1,h2,h3,h4,h5,h6,hr,li,ol,p,pre,section,summary,table,tbody,td,tfoot,th,thead,tr,ul';

/** Elements that are kept as they are, with what is in them. */
const WHOLE =
	'audio,canvas,code,iframe,img,kbd,math,object,samp,script,style,svg,template,textarea,var,video,sup.fn,[translate="no"]';

/** Parts of a text that are kept as they are: shortcodes ([name], [/name], [name a="b"]), placeholders, addresses. */
const FIXED =
	/(\[\[?\/?[a-z][\w-]*(?:\s[^\[\]]*=[^\[\]]*)?\s*\/?\]\]?|%(?:\d+\$)?[sd]|\{[^{}]*\}|https?:\/\/[^\s<>"]+|[^\s<>@"]+@[^\s<>@"]+\.[a-z]+)/i;

/** Elements without an end tag. */
const VOID =
	/^(?:area|base|br|col|embed|hr|img|input|link|meta|source|track|wbr)$/i;

const LETTER = /\p{L}/u;

/** The two forms of markers, and how each may come back (spaces, capitals and the digits of the language differ). */
const FORMS = [
	{
		open: ( n ) => `{${ n }}`,
		close: ( n ) => `{/${ n }}`,
		alone: ( n ) => `{${ n }}`,
		read: /\{\s*(\/?)\s*(\p{Nd}+)\s*\}/gu,
		left: /[{}]/u,
	},
	{
		open: ( n ) => `<b${ n }>`,
		close: ( n ) => `</b${ n }>`,
		alone: ( n ) => `<b${ n }/>`,
		read: /<\s*(\/?)\s*b\s*(\p{Nd}+)\s*\/?\s*>/giu,
		left: /<\s*\/?\s*b\s*\p{Nd}/iu,
	},
];

/**
 * Whether this browser has a translator.
 *
 * @return {boolean} True in Chrome and Edge on a computer, on an https address.
 */
export const hasTranslator = () => 'Translator' in window;

/**
 * The names the browser may know a language by.
 *
 * @param {string} tag Language tag (fr-FR, zh-TW, nb-NO).
 * @return {string[]} Tags to try, the most exact first.
 */
function names( tag ) {
	const [ language, region ] = tag.split( '-' );
	if ( 'zh' === language ) {
		return [ 'TW', 'HK' ].includes( region ) ? [ 'zh-Hant' ] : [ 'zh' ];
	}
	return [ 'nb', 'nn' ].includes( language )
		? [ 'no', language ]
		: [ language ];
}

/**
 * What to ask the browser for, for a pair of languages.
 *
 * @param {string} source Language tag of the texts.
 * @param {string} target Language tag to translate to.
 * @return {Promise<Object|null>} Options for createTranslator(), or null when the browser cannot translate this pair.
 */
export async function findPair( source, target ) {
	for ( const sourceLanguage of names( source ) ) {
		for ( const targetLanguage of names( target ) ) {
			const pair = { sourceLanguage, targetLanguage };
			try {
				if (
					sourceLanguage !== targetLanguage &&
					'unavailable' !==
						( await window.Translator.availability( pair ) )
				) {
					return pair;
				}
			} catch {
				// A language this browser does not know.
			}
		}
	}
	return null;
}

/**
 * Starts a translator. The browser allows a download only in answer to a click: call it for every language at once,
 * before waiting for anything.
 *
 * @param {Object}                 pair       From findPair().
 * @param {(done: number) => void} onProgress Gets the part of the download that is done (0 to 1).
 * @return {Promise<Object>} The browser's translator.
 */
export function createTranslator( pair, onProgress ) {
	return window.Translator.create( {
		...pair,
		monitor: ( monitor ) =>
			monitor.addEventListener( 'downloadprogress', ( event ) =>
				onProgress( event.loaded )
			),
	} );
}

/**
 * Translates texts, one after the other.
 *
 * @param {Object}                              translator From createTranslator().
 * @param {Array<{ id: string, text: string }>} texts      Texts, plain or with HTML.
 * @return {Promise<Object>} Translations by ID.
 */
export async function translateTexts( translator, texts ) {
	const say = async ( text ) => {
		try {
			return await translator.translate( text );
		} catch {
			// The browser gives up now and then, and does it the second time.
			return translator.translate( text );
		}
	};
	const translations = {};
	for ( const { id, text } of texts ) {
		translations[ id ] = await translateText( say, text );
	}
	return translations;
}

/**
 * Translates one text.
 *
 * @param {(text: string) => Promise<string>} say  Translates plain text.
 * @param {string}                            text Text, plain or with HTML.
 * @return {Promise<string>} Its translation, with the same HTML.
 */
async function translateText( say, text ) {
	const [ start, middle, end ] = setApart( text );
	return start + ( await translateHtml( say, middle ) ) + end;
}

/**
 * Sets apart the tags at both ends of a text whose other half is not in it: classic content is cut at blank lines, so
 * a quote can begin in one text and end in the next. The browser would close or drop them.
 *
 * @param {string} text Text, plain or with HTML.
 * @return {string[]} Tags at the start, the text between, tags at the end.
 */
function setApart( text ) {
	const count = ( tag, close ) =>
		text.match(
			new RegExp( `<${ close ? '/' : '' }${ tag }(?=[\\s>/])`, 'gi' )
		)?.length ?? 0;
	// More of this kind than of the other, among those not set apart yet.
	const isAlone = ( [ , slash, tag ] ) =>
		slash
			? count( tag, true ) > count( tag, false )
			: count( tag, false ) > count( tag, true ) && ! VOID.test( tag );
	let start = '';
	let end = '';
	let found;
	while (
		( found = text.match( /^\s*<(\/?)([a-z][\w-]*)[^<>]*>\s*/i ) ) &&
		isAlone( found )
	) {
		start += found[ 0 ];
		text = text.slice( found[ 0 ].length );
	}
	while (
		( found = text.match( /\s*<(\/?)([a-z][\w-]*)[^<>]*>\s*$/i ) ) &&
		isAlone( found )
	) {
		end = found[ 0 ] + end;
		text = text.slice( 0, -found[ 0 ].length );
	}
	return [ start, text, end ];
}

/**
 * Translates HTML whose tags all have their other half, or plain text.
 *
 * @param {(text: string) => Promise<string>} say  Translates plain text.
 * @param {string}                            text Text, plain or with HTML.
 * @return {Promise<string>} Its translation, with the same HTML.
 */
async function translateHtml( say, text ) {
	const template = document.createElement( 'template' );
	// Never shown and never run: a template's content belongs to no page.
	template.innerHTML = text;
	// Plain text, such as an alternative text: a bare "&" in it stays one.
	if ( ! /<[a-z/!]|&(?:#\d+|#x[\da-f]+|\w+);/i.test( text ) ) {
		template.innerHTML = '';
		template.content.append( text );
		await translateInside( say, template.content );
		return template.content.textContent;
	}
	await translateInside( say, template.content );
	for ( const image of template.content.querySelectorAll( 'img[alt]' ) ) {
		if ( LETTER.test( image.alt ) ) {
			image.alt = ( await say( image.alt ) ).trim();
		}
	}
	return template.innerHTML;
}

/**
 * Translates what is inside a node: each run of text and inline elements between two boundaries.
 *
 * @param {(text: string) => Promise<string>} say    Translates plain text.
 * @param {Node}                              parent Node.
 */
async function translateInside( say, parent ) {
	const runs = [ [] ];
	// Each line apart: the lines of a verse, and WordPress shows those of classic content too.
	for ( const node of [ ...parent.childNodes ] ) {
		if (
			node.nodeType === window.Node.TEXT_NODE &&
			/\n/.test( node.data )
		) {
			node.replaceWith( ...node.data.split( /(\n)/ ).filter( Boolean ) );
		}
	}
	for ( const node of [ ...parent.childNodes ] ) {
		const isElement = node.nodeType === window.Node.ELEMENT_NODE;
		if ( '\n' === node.data ) {
			runs.push( [] );
		} else if (
			isElement &&
			( node.matches( BOUNDARIES ) ||
				( ( node.querySelector( BOUNDARIES ) ||
					/\n/.test( node.textContent ) ) &&
					! node.matches( WHOLE ) ) )
		) {
			await translateInside( say, node );
			runs.push( [] );
		} else {
			runs[ runs.length - 1 ].push( node );
		}
	}
	for ( const run of runs ) {
		if ( run.length ) {
			await translateRun( say, run );
		}
	}
}

/**
 * Translates one run in place.
 *
 * @param {(text: string) => Promise<string>} say Translates plain text.
 * @param {Node[]}                            run Neighbouring nodes.
 */
async function translateRun( say, run ) {
	const parts = [];
	const plain = [];
	for ( const form of FORMS ) {
		parts.length = 0;
		plain.length = 0;
		const marked = run
			.map( ( node ) => mark( node, form, parts, plain ) )
			.join( '' );
		if ( ! LETTER.test( plain.join( '' ) ) ) {
			return;
		}
		const text = marked.trim();
		// A text that holds what a marker looks like goes on to the next form.
		if ( form.left.test( plain.join( '' ) ) ) {
			continue;
		}
		const nodes = restore( await say( text ), form, parts );
		if ( nodes ) {
			const start = marked.slice( 0, marked.indexOf( text ) );
			const end = marked.slice( start.length + text.length );
			run[ 0 ].before( start, ...nodes, end );
			run.forEach( ( node ) => node.remove() );
			return;
		}
	}
	for ( const node of run ) {
		await translateAlone( say, node );
	}
}

/**
 * A node as text, its elements and fixed parts as markers.
 *
 * @param {Node}     node  Node.
 * @param {Object}   form  Form of the markers.
 * @param {Object[]} parts What each marker stands for; this adds to it.
 * @param {string[]} plain The text that is translated; this adds to it.
 * @return {string} Text.
 */
function mark( node, form, parts, plain ) {
	const alone = ( kept ) => {
		parts.push( { node: kept, alone: true } );
		return form.alone( parts.length );
	};
	if ( node.nodeType === window.Node.TEXT_NODE ) {
		return node.data
			.split( FIXED )
			.map( ( piece, index ) => {
				if ( index % 2 ) {
					return alone( document.createTextNode( piece ) );
				}
				plain.push( piece );
				return piece;
			} )
			.join( '' );
	}
	if (
		node.nodeType !== window.Node.ELEMENT_NODE ||
		node.matches( WHOLE ) ||
		! LETTER.test( node.textContent )
	) {
		return alone( node.cloneNode( true ) );
	}
	parts.push( { node: node.cloneNode( false ), alone: false } );
	const number = parts.length;
	const inside = [ ...node.childNodes ]
		.map( ( child ) => mark( child, form, parts, plain ) )
		.join( '' );
	return form.open( number ) + inside + form.close( number );
}

/**
 * Puts the elements back at their markers.
 *
 * @param {string}   text  Translation with markers.
 * @param {Object}   form  Form of the markers.
 * @param {Object[]} parts What each marker stands for.
 * @return {Node[]|null} The nodes, or null when a marker is lost, doubled or out of place.
 */
function restore( text, form, parts ) {
	const root = document.createDocumentFragment();
	const open = [ { node: root, number: 0 } ];
	const used = new Set();
	const add = ( piece ) => {
		if ( piece ) {
			open[ open.length - 1 ].node.append( piece );
		}
		return ! form.left.test( piece );
	};
	let end = 0;
	for ( const found of text.matchAll( form.read ) ) {
		if ( ! add( text.slice( end, found.index ) ) ) {
			return null;
		}
		end = found.index + found[ 0 ].length;
		const number = toNumber( found[ 2 ] );
		const part = parts[ number - 1 ];
		if ( ! part ) {
			return null;
		}
		if ( found[ 1 ] ) {
			const closed = open.pop();
			if (
				part.alone ||
				closed.number !== number ||
				// The words went elsewhere, the element stayed empty.
				! LETTER.test( closed.node.textContent )
			) {
				return null;
			}
			continue;
		}
		if ( used.has( number ) ) {
			return null;
		}
		used.add( number );
		const node = part.node.cloneNode( true );
		open[ open.length - 1 ].node.append( node );
		if ( ! part.alone ) {
			open.push( { node, number } );
		}
	}
	if (
		! add( text.slice( end ) ) ||
		open.length !== 1 ||
		used.size !== parts.length
	) {
		return null;
	}
	return [ ...root.childNodes ];
}

/**
 * A number in the digits of any language: Unicode keeps each set of ten together, zero first.
 *
 * @param {string} digits Digits.
 * @return {number} Number.
 */
function toNumber( digits ) {
	return Number(
		[ ...digits ]
			.map( ( digit ) => {
				let code = digit.codePointAt( 0 );
				let value = 0;
				while (
					value < 9 &&
					/\p{Nd}/u.test( String.fromCodePoint( code - 1 ) )
				) {
					code--;
					value++;
				}
				return value;
			} )
			.join( '' )
	);
}

/**
 * Translates each part between the tags alone.
 *
 * @param {(text: string) => Promise<string>} say  Translates plain text.
 * @param {Node}                              node Node, changed in place.
 */
async function translateAlone( say, node ) {
	if ( node.nodeType === window.Node.TEXT_NODE ) {
		const pieces = node.data.split( FIXED );
		for ( let index = 0; index < pieces.length; index += 2 ) {
			const text = pieces[ index ].trim();
			if ( LETTER.test( text ) ) {
				// A function: "$" has a meaning in a replacement text.
				const said = ( await say( text ) ).trim();
				pieces[ index ] = pieces[ index ].replace( text, () => said );
			}
		}
		node.data = pieces.join( '' );
	} else if (
		node.nodeType === window.Node.ELEMENT_NODE &&
		! node.matches( WHOLE )
	) {
		for ( const child of [ ...node.childNodes ] ) {
			await translateAlone( say, child );
		}
	}
}
