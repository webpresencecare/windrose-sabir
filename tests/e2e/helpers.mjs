/**
 * Shared helpers for Windrose Sabir's Playwright tests, run on a WordPress multisite test network with WP-CLI.
 * Environment: WINDROSE_E2E_HOST (the network's host), WINDROSE_E2E_WP_PATH (WordPress's folder, for WP-CLI; without
 * it WP-CLI looks from the current folder) and WINDROSE_E2E_DATA (the data folder of the WordPress test library, for
 * the test image). The login is the Playwright configuration's own: a network administrator.
 */
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import AxeBuilder from '@axe-core/playwright';
import { expect } from '@playwright/test';

export const HOST = process.env.WINDROSE_E2E_HOST ?? 'localhost';

const WP_PATH = process.env.WINDROSE_E2E_WP_PATH ?? '';

/** WP-CLI's `--path`: WordPress's folder when WINDROSE_E2E_WP_PATH names it; without it WP-CLI looks from the current folder. */
export const WP_CLI_PATH = WP_PATH ? [ `--path=${ WP_PATH }` ] : [];

let wpFolder = WP_PATH;

/** The uploads folder of a site (not the main site), in WordPress's folder: WINDROSE_E2E_WP_PATH, else the one WP-CLI finds. */
export function siteUploads( id ) {
	if ( ! wpFolder ) {
		wpFolder = execFileSync( 'wp', [ 'eval', 'echo ABSPATH;', `--url=https://${ HOST }` ], {
			encoding: 'utf8',
			stdio: [ 'ignore', 'pipe', 'pipe' ],
		} ).trim();
	}
	if ( ! wpFolder ) {
		throw new Error( 'WordPress\'s folder is not known: set WINDROSE_E2E_WP_PATH.' );
	}
	return `${ wpFolder.replace( /\/+$/, '' ) }/wp-content/uploads/sites/${ id }`;
}

/** A file of the WordPress test library's data folder (`tests/phpunit/data` of wordpress-develop), which WINDROSE_E2E_DATA names. */
export function testData( file ) {
	const folder = process.env.WINDROSE_E2E_DATA ?? '';
	if ( ! folder ) {
		throw new Error( 'Set WINDROSE_E2E_DATA to the data folder of the WordPress test library (tests/phpunit/data of wordpress-develop).' );
	}
	return `${ folder.replace( /\/+$/, '' ) }/${ file }`;
}

/** WCAG 2.2 AA checks (axe) on part of the page, once animations (a dialog fading in) have ended. */
export async function expectAccessible( page, selector ) {
	await page.waitForFunction( () => document.getAnimations().every( ( animation ) => 'running' !== animation.playState ) );
	const results = await new AxeBuilder( { page } )
		.include( selector )
		.withTags( [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ] )
		.analyze();
	const violations = results.violations;
	expect( violations.map( ( v ) => `${ v.id }: ${ v.nodes.map( ( n ) => n.target ).join( ', ' ) }` ) ).toEqual( [] );
}

/**
 * The plugin's French translation, text by text (languages/windrose-sabir-fr_FR.po; texts with a context or a plural are left
 * out): some pages of these tests are on a French site, where the plugin's own texts show in French.
 */
const FRENCH = ( () => {
	const texts = new Map();
	let file = '';
	try {
		file = readFileSync( new URL( '../../languages/windrose-sabir-fr_FR.po', import.meta.url ), 'utf8' );
	} catch {
		return texts;
	}
	for ( const entry of file.split( /\n\s*\n/ ) ) {
		if ( /^msgctxt /m.test( entry ) ) {
			continue;
		}
		const part = ( name ) => {
			const found = entry.match( new RegExp( `^${ name } ((?:".*"\\n?)+)`, 'm' ) );
			return found ? found[ 1 ].split( '\n' ).filter( Boolean ).map( ( line ) => JSON.parse( line ) ).join( '' ) : '';
		};
		const english = part( 'msgid' );
		const french = part( 'msgstr(?:\\[0\\])?' );
		if ( english && french && english !== french ) {
			texts.set( english, french );
		}
	}
	return texts;
} )();

/**
 * A text of the plugin as a page may show it: in English, or in French on a French site.
 *
 * @param {string}  text  The English text, as in the source.
 * @param {boolean} exact Whole text (true), or part of it without regard to capitals (as Playwright reads a string).
 * @return {string|RegExp} The text itself when it has no other French form.
 */
export function either( text, exact = false ) {
	const french = FRENCH.get( text );
	if ( ! french ) {
		return text;
	}
	const both = [ text, french ].map( ( one ) => one.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) ).join( '|' );
	return exact ? new RegExp( `^(?:${ both })$` ) : new RegExp( both, 'i' );
}

/**
 * A text of the plugin with a value in the place of its %s, as a page may show it: in English or in French. The whole
 * text must match.
 *
 * @param {string} text  The English text with one %s, as in the source.
 * @param {string} value What stands in the place of %s.
 * @return {RegExp} Matches either form.
 */
export function eitherWith( text, value ) {
	const forms = [ text, FRENCH.get( text ) ?? text ].map( ( one ) =>
		one
			.split( '%s' )
			.map( ( part ) => part.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) )
			.join( value.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) )
	);
	return new RegExp( `^(?:${ forms.join( '|' ) })$` );
}
