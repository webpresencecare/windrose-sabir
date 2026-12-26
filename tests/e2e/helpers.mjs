/**
 * Shared helpers for Windrose Sabir's Playwright tests, run on a WordPress multisite test network with WP-CLI.
 * Environment: WINDROSE_E2E_HOST (the network's host), WINDROSE_E2E_WP_PATH (WordPress's folder, for WP-CLI; without
 * it WP-CLI looks from the current folder) and WINDROSE_E2E_DATA (the data folder of the WordPress test library, for
 * the test image). The login is the Playwright configuration's own: a network administrator.
 */
import { execFileSync } from 'node:child_process';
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
