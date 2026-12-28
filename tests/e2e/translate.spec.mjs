/**
 * Copy and translate, end to end: the Translate switch, the Languages panel (the service named before anything is
 * sent, the French draft, every block still valid in the editor), the same with the browser's own translator (a
 * stand-in: the test browser has none) and the bulk action.
 *
 * The service is the one of the PHPUnit tests (tests/phpunit/includes/class-sabir-fake-service.php): it puts "FR "
 * before each text and sends nothing anywhere. A must-use plugin written by the test connects it, only on the two
 * throwaway sites ("/sabir-e2e-tr-en/", "/sabir-e2e-tr-fr/") and for requests with the header X-Sabir-E2E. Sites and
 * must-use plugin are deleted by the test; Windrose Sabir's groups and modules are put back as they were.
 */
import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, rmdirSync, rmSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { test, expect } from '@playwright/test';
import { expectAccessible, HOST, WP_CLI_PATH, siteUploads, testData, either } from './helpers.mjs';

const BASE = `https://${ HOST }`;
const EN = '/sabir-e2e-tr-en/';
const FR = '/sabir-e2e-tr-fr/';
const OPTIONS = [ 'windrose_sabir_groups', 'windrose_sabir_modules' ];
const SERVICE = fileURLToPath( new URL( '../phpunit/includes/class-sabir-fake-service.php', import.meta.url ) );
const MODULES = '/wp-admin/network/admin.php?page=windrose-sabir-modules';

function wpAt( path, ...args ) {
	return execFileSync( 'wp', [ ...args, ...WP_CLI_PATH, `--url=${ BASE }${ path }` ], {
		encoding: 'utf8',
		stdio: [ 'ignore', 'pipe', 'pipe' ],
	} ).trim();
}

function tryWp( path, ...args ) {
	try {
		return wpAt( path, ...args );
	} catch {
		return null;
	}
}

const state = { before: {}, sabirMeta: [], en: 0, fr: 0, post: 0, second: 0, draft: 0, plugin: '', madeFolder: '' };

test.describe.configure( { mode: 'serial' } );

test.beforeAll( () => {
	for ( const option of OPTIONS ) {
		state.before[ option ] = tryWp( '/', 'site', 'option', 'get', option, '--format=json' );
	}
	state.sabirMeta = JSON.parse(
		wpAt( '/', 'eval', "global $wpdb; echo wp_json_encode( $wpdb->get_results( \"SELECT blog_id, meta_value FROM {$wpdb->blogmeta} WHERE meta_key = 'windrose_sabir_group'\", ARRAY_A ) );" )
	);
	state.en = Number( wpAt( '/', 'site', 'create', '--slug=sabir-e2e-tr-en', '--title=Sabir e2e translate', '--porcelain' ) );
	state.fr = Number( wpAt( '/', 'site', 'create', '--slug=sabir-e2e-tr-fr', '--title=Sabir e2e traduire', '--porcelain' ) );
	for ( const [ path, id ] of [ [ EN, state.en ], [ FR, state.fr ] ] ) {
		// WP-CLI falls back to the main site for an unknown address: nothing is written there.
		if ( Number( wpAt( path, 'eval', 'echo get_current_blog_id();' ) ) !== id ) {
			throw new Error( `${ path } does not lead to the test site ${ id }: nothing written.` );
		}
	}
	wpAt( FR, 'option', 'update', 'WPLANG', 'fr_FR' );
	wpAt( EN, 'option', 'update', 'msls', JSON.stringify( { description: 'English', output_current_blog: '1' } ), '--format=json' );
	wpAt( FR, 'option', 'update', 'msls', JSON.stringify( { description: 'Français', output_current_blog: '1' } ), '--format=json' );
	wpAt( '/', 'eval', `$r = Windrose\\Sabir\\Groups::save( 0, 'Sabir e2e translate', array( ${ state.en }, ${ state.fr } ), ${ state.en } ); if ( is_wp_error( $r ) ) { WP_CLI::error( $r->get_error_message() ); }` );
	wpAt( '/', 'eval', "Windrose\\Sabir\\Modules::save( array( 'copy' => true, 'translate' => true ) );" );

	const folder = wpAt( '/', 'eval', 'echo WPMU_PLUGIN_DIR;' );
	if ( ! existsSync( folder ) ) {
		mkdirSync( folder );
		state.madeFolder = folder;
	}
	state.plugin = `${ folder }/windrose-sabir-e2e-service.php`;
	writeFileSync(
		state.plugin,
		`<?php
// Written by Windrose Sabir's browser tests, which delete it when they end.
add_action( 'init', static function () {
	if ( in_array( get_blog_details()->path, array( '${ EN }', '${ FR }' ), true ) || isset( $_SERVER['HTTP_X_SABIR_E2E'] ) ) {
		require_once '${ SERVICE }';
		Sabir_Fake_Service::connect();
	}
}, 1 );
`
	);

	const image = Number( wpAt( EN, 'media', 'import', testData( 'images/canola.jpg' ), '--title=Canola field', '--alt=Yellow canola field', '--porcelain' ) );
	const src = wpAt( EN, 'eval', `echo wp_get_attachment_url( ${ image } );` );
	const content = [
		'<!-- wp:paragraph -->\n<p>Canola <strong>flowers</strong> in <a href="https://example.org/?a=1&amp;b=2">May</a>.</p>\n<!-- /wp:paragraph -->',
		'<!-- wp:heading -->\n<h2 class="wp-block-heading">Where</h2>\n<!-- /wp:heading -->',
		'<!-- wp:list -->\n<ul class="wp-block-list"><!-- wp:list-item -->\n<li>North<!-- wp:list -->\n<ul class="wp-block-list"><!-- wp:list-item -->\n<li>Coast</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list --></li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list -->',
		'<!-- wp:quote -->\n<blockquote class="wp-block-quote"><!-- wp:paragraph -->\n<p>So yellow</p>\n<!-- /wp:paragraph --><cite>A walker</cite></blockquote>\n<!-- /wp:quote -->',
		'<!-- wp:buttons -->\n<div class="wp-block-buttons"><!-- wp:button -->\n<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="https://example.org/">Read on</a></div>\n<!-- /wp:button --></div>\n<!-- /wp:buttons -->',
		'<!-- wp:table -->\n<figure class="wp-block-table"><table class="has-fixed-layout"><tbody><tr><td>Rose</td><td>Red</td></tr></tbody></table><figcaption class="wp-element-caption">Flowers</figcaption></figure>\n<!-- /wp:table -->',
		'<!-- wp:details -->\n<details class="wp-block-details"><summary>More</summary><!-- wp:paragraph -->\n<p>Hidden</p>\n<!-- /wp:paragraph --></details>\n<!-- /wp:details -->',
		`<!-- wp:image {"id":${ image },"sizeSlug":"full","linkDestination":"none"} -->\n<figure class="wp-block-image size-full"><img src="${ src }" alt="Yellow canola field" class="wp-image-${ image }"/><figcaption class="wp-element-caption">Canola in May</figcaption></figure>\n<!-- /wp:image -->`,
		`<!-- wp:cover {"url":"${ src }","id":${ image },"alt":"A meadow","dimRatio":50} -->\n<div class="wp-block-cover"><img class="wp-block-cover__image-background wp-image-${ image }" alt="A meadow" src="${ src }" data-object-fit="cover"/><span aria-hidden="true" class="wp-block-cover__background has-background-dim"></span><div class="wp-block-cover__inner-container"><!-- wp:paragraph -->\n<p>On the picture</p>\n<!-- /wp:paragraph --></div></div>\n<!-- /wp:cover -->`,
	].join( '\n\n' );
	state.post = Number( wpAt( EN, 'post', 'create', '--post_status=publish', '--post_title=Spring fields', '--post_excerpt=About fields', `--post_content=${ content }`, '--porcelain' ) );
	state.second = Number( wpAt( EN, 'post', 'create', '--post_status=publish', '--post_title=Summer fields', '--post_content=<!-- wp:paragraph --><p>Summer.</p><!-- /wp:paragraph -->', '--porcelain' ) );
} );

test.afterAll( () => {
	if ( state.plugin ) {
		rmSync( state.plugin, { force: true } );
	}
	if ( state.madeFolder ) {
		rmdirSync( state.madeFolder );
	}
	for ( const id of [ state.fr, state.en ] ) {
		if ( id ) {
			tryWp( '/', 'site', 'delete', String( id ), '--yes' );
			execFileSync( 'rm', [ '-rf', siteUploads( id ) ] );
		}
	}
	for ( const option of OPTIONS ) {
		tryWp( '/', 'site', 'option', 'delete', option );
		if ( null !== state.before[ option ] ) {
			wpAt( '/', 'site', 'option', 'update', option, state.before[ option ], '--format=json' );
		}
	}
	wpAt( '/', 'eval', "delete_metadata( 'blog', 0, 'windrose_sabir_group', '', true );" );
	for ( const row of state.sabirMeta ) {
		wpAt( '/', 'eval', `update_site_meta( ${ Number( row.blog_id ) }, 'windrose_sabir_group', ${ Number( row.meta_value ) } );` );
	}
} );

/** Opens a post in the editor. */
async function openEditor( page, path, post ) {
	await page.goto( `${ path }wp-admin/post.php?post=${ post }&action=edit` );
	await page.waitForFunction( () => window.wp?.data?.select( 'core/editor' )?.getCurrentPostId() );
	await page.evaluate( () => {
		window.wp.data.dispatch( 'core/preferences' ).set( 'core/edit-post', 'welcomeGuide', false );
		window.wp.data.dispatch( 'core/edit-post' ).openGeneralSidebar( 'edit-post/document' );
	} );
}

/** Names of the blocks the open editor finds broken. */
async function invalidBlocks( page ) {
	await page.waitForFunction( () => window.wp.data.select( 'core/block-editor' ).getBlockCount() > 0 );
	return page.evaluate( () => {
		const all = ( blocks ) => blocks.flatMap( ( block ) => [ block, ...all( block.innerBlocks ) ] );
		return all( window.wp.data.select( 'core/block-editor' ).getBlocks() ).filter( ( block ) => ! block.isValid ).map( ( block ) => block.name );
	} );
}

/** The Languages panel of the open editor, opened. */
async function languagesPanel( page ) {
	const toggle = page.getByRole( 'button', { name: either( 'Languages', true ), exact: true } );
	await expect( toggle ).toBeVisible();
	if ( 'false' === ( await toggle.getAttribute( 'aria-expanded' ) ) ) {
		await toggle.click();
	}
	return page.locator( '.windrose-sabir-languages' );
}

/**
 * A stand-in for the browser's translator: "FR " before each text, spaces in the markers as a real one adds them. Like
 * the real one it starts only right after a click. Without `there`, the browser has none.
 */
async function browserTranslator( page, there = true ) {
	await page.addInitScript( ( has ) => {
		delete window.Translator;
		if ( ! has ) {
			return;
		}
		window.said = [];
		window.Translator = {
			availability: async ( { targetLanguage } ) => ( 'fr' === targetLanguage ? 'downloadable' : 'unavailable' ),
			create: async ( { monitor } ) => {
				if ( ! navigator.userActivation.isActive ) {
					throw new DOMException( 'Needs a click.', 'NotAllowedError' );
				}
				const target = new EventTarget();
				monitor( target );
				for ( const loaded of [ 0, 1 ] ) {
					target.dispatchEvent( Object.assign( new Event( 'downloadprogress' ), { loaded } ) );
				}
				return {
					translate: async ( text ) => {
						window.said.push( text );
						return `FR ${ text.replace( /\{(\/?)(\d+)\}/g, '{ $1$2 }' ) }`;
					},
					destroy: () => {},
				};
			},
		};
	}, there );
}

/** The translation links of a post on the English site. */
function links( post ) {
	return JSON.parse( tryWp( EN, 'option', 'get', `msls_${ post }`, '--format=json' ) ?? 'null' );
}

test( 'the switch: explains the three ways, names the service', async ( { page } ) => {
	wpAt( '/', 'eval', "Windrose\\Sabir\\Modules::save( array( 'translate' => false ) );" );
	await page.setExtraHTTPHeaders( { 'X-Sabir-E2E': '1' } );
	await page.goto( MODULES );
	const box = page.getByRole( 'checkbox', { name: either( 'Translate', true ), exact: true } );
	await expect( box ).not.toBeChecked();
	await expect( page.getByText( /Testlator/ ) ).toBeVisible();
	await expect( page.locator( '.windrose-sabir a[href$="/wp-admin/options-connectors.php"]' ) ).toBeVisible();
	for ( const way of [ 'In the browser: free.', 'With an AI service connected in WordPress: paid.', 'From your own AI app, such as Claude or ChatGPT: included in your plan there.' ] ) {
		await expect( page.locator( '.windrose-sabir__ways' ).getByText( either( way ) ) ).toBeVisible();
	}
	await box.check();
	await expectAccessible( page, '.windrose-sabir' );
	await page.getByRole( 'button', { name: either( 'Save' ) } ).click();
	await expect( page.locator( '.windrose-sabir__notice' ) ).toContainText( either( 'Settings saved.' ) );
	expect( JSON.parse( wpAt( '/', 'site', 'option', 'get', 'windrose_sabir_modules', '--format=json' ) ).translate ).toBe( true );
} );

test( 'Languages panel: copy and translate to French', async ( { page } ) => {
	await browserTranslator( page, false );
	const sent = [];
	page.on( 'request', ( request ) => 'POST' === request.method() && /windrose-sabir\/v1\/copy/.test( request.url() ) && sent.push( request.postDataJSON() ) );
	await openEditor( page, EN, state.post );
	const panel = await languagesPanel( page );
	await expect( panel.getByText( /Testlator/ ) ).toBeVisible();
	const button = panel.getByRole( 'button', { name: either( 'Copy and translate', true ), exact: true } );
	await expect( button ).toHaveAttribute( 'aria-disabled', 'true' );
	await panel.getByRole( 'checkbox', { name: 'Copy to Français' } ).check();
	await expectAccessible( page, '.windrose-sabir-languages' );
	expect( sent ).toEqual( [] );

	const copied = page.waitForResponse( ( r ) => /windrose-sabir\/v1\/copy/.test( r.url() ) && 'POST' === r.request().method() );
	await button.click();
	const result = ( await ( await copied ).json() ).results[ 0 ];
	expect( result.ok, result.error ).toBe( true );
	expect( sent ).toEqual( [ { sites: [ state.fr ], images: 'network', translate: 'sabir-test' } ] );
	state.draft = result.post;
	await expect( panel ).toContainText( 'Copied to Français and translated, as a draft to review.' );
	await expect( panel.getByRole( 'link', { name: 'FR Spring fields' } ) ).toBeVisible();
	await expectAccessible( page, '.windrose-sabir-languages' );
	expect( links( state.post ) ).toEqual( { fr_FR: state.draft } );

	// Opened again, the post keeps its link when it is saved.
	await openEditor( page, EN, state.post );
	await expect( ( await languagesPanel( page ) ).getByRole( 'link', { name: 'FR Spring fields' } ) ).toBeVisible();
	await page.evaluate( async () => {
		window.wp.data.dispatch( 'core/editor' ).editPost( { excerpt: 'Changed' } );
		await window.wp.data.dispatch( 'core/editor' ).savePost();
	} );
	await page.waitForFunction( () => ! window.wp.data.select( 'core/edit-post' ).isSavingMetaBoxes() );
	expect( links( state.post ) ).toEqual( { fr_FR: state.draft } );
} );

test( 'the French draft: every text translated, every block valid', async ( { page } ) => {
	const draft = JSON.parse( wpAt( FR, 'post', 'get', String( state.draft ), '--format=json' ) );
	expect( [ draft.post_status, draft.post_title, draft.post_excerpt ] ).toEqual( [ 'draft', 'FR Spring fields', 'FR About fields' ] );
	expect( draft.post_content ).toContain( '<p>FR Canola <strong>flowers</strong> in <a href="https://example.org/?a=1&amp;b=2">May</a>.</p>' );
	for ( const text of [ 'Where', 'North', 'Coast', 'So yellow', 'A walker', 'Read on', 'Rose', 'Red', 'Flowers', 'More', 'Hidden', 'Canola in May', 'On the picture' ] ) {
		expect( draft.post_content ).toContain( `>FR ${ text }<` );
	}
	expect( draft.post_content ).toContain( 'alt="FR Yellow canola field"' );
	expect( draft.post_content ).toContain( '"alt":"FR A meadow"' );

	await openEditor( page, FR, state.draft );
	expect( await invalidBlocks( page ) ).toEqual( [] );
} );

test( 'in the browser: free, sent to no service, every block valid', async ( { page } ) => {
	await browserTranslator( page );
	const post = Number( wpAt( EN, 'post', 'create', '--post_status=publish', '--post_title=Spring & more', `--post_content=${ wpAt( EN, 'post', 'get', String( state.post ), '--field=post_content' ) }`, '--porcelain' ) );
	await openEditor( page, EN, post );
	const panel = await languagesPanel( page );
	const ways = panel.getByRole( 'radiogroup', { name: 'Translated by' } );
	await expect( ways.getByRole( 'radio', { name: 'This browser' } ) ).toBeChecked();
	await ways.getByRole( 'radio', { name: 'Testlator' } ).check();
	await expect( panel.getByText( /to Testlator\./ ) ).toBeVisible();
	await ways.getByRole( 'radio', { name: 'This browser' } ).check();
	await expect( panel.getByText( /they are sent nowhere/ ) ).toBeVisible();
	await panel.getByRole( 'checkbox', { name: 'Copy to Français' } ).check();
	await expectAccessible( page, '.windrose-sabir-languages' );

	const copied = page.waitForResponse( ( r ) => /windrose-sabir\/v1\/copy/.test( r.url() ) && 'POST' === r.request().method() );
	await panel.getByRole( 'button', { name: 'Copy and translate', exact: true } ).click();
	const response = await copied;
	expect( response.request().postDataJSON().translate ).toBeUndefined();
	const result = ( await response.json() ).results[ 0 ];
	expect( result.ok, result.error ).toBe( true );
	expect( result.notes ).toEqual( [] );
	await expect( panel ).toContainText( 'Copied to Français and translated, as a draft to review.' );
	const said = await page.evaluate( () => window.said );
	expect( said ).toContain( 'Canola {1}flowers{/1} in {2}May{/2}.' );
	expect( said.filter( ( text ) => /[<>]|example\.org/.test( text ) ) ).toEqual( [] );

	const draft = JSON.parse( wpAt( FR, 'post', 'get', String( result.post ), '--format=json' ) );
	expect( draft.post_title ).toMatch( /^FR Spring (&|&amp;) more$/ );
	expect( draft.post_content ).toContain( '<p>FR Canola <strong>flowers</strong> in <a href="https://example.org/?a=1&amp;b=2">May</a>.</p>' );
	for ( const text of [ 'Where', 'North', 'Coast', 'So yellow', 'A walker', 'Read on', 'Rose', 'Red', 'Flowers', 'More', 'Hidden', 'Canola in May', 'On the picture' ] ) {
		expect( draft.post_content ).toContain( `>FR ${ text }<` );
	}
	expect( draft.post_content ).toContain( 'alt="FR Yellow canola field"' );
	await openEditor( page, FR, result.post );
	expect( await invalidBlocks( page ) ).toEqual( [] );
} );

test( 'in the browser: half quotes, verses, remarks, and a language that fails', async ( { page } ) => {
	await browserTranslator( page );
	const content = '<blockquote>Hello there\n\nthe world</blockquote>\n\nThe river [which floods] is [gallery ids="1,2"] wide.\n\n<!-- wp:verse -->\n<pre class="wp-block-verse">Roses <em>are red\nViolets</em> are blue</pre>\n<!-- /wp:verse -->';
	const post = Number( wpAt( EN, 'post', 'create', '--post_status=publish', '--post_title=Halves', `--post_content=${ content }`, '--porcelain' ) );
	let fail = true;
	await page.route( /windrose-sabir(\/|%2F)v1(\/|%2F)copy(\/|%2F)\d+(\/|%2F)texts/, ( route ) =>
		fail ? route.fulfill( { status: 409, json: { code: 'x', message: 'Not this one.' } } ) : route.continue()
	);
	await openEditor( page, EN, post );
	const panel = await languagesPanel( page );
	await panel.getByRole( 'radio', { name: 'This browser' } ).check();
	await panel.getByRole( 'checkbox', { name: 'Copy to Français' } ).check();
	const button = panel.getByRole( 'button', { name: 'Copy and translate', exact: true } );
	await button.click();
	await expect( panel ).toContainText( 'Français: Not this one.' );
	fail = false;
	await button.click();
	await expect( panel ).toContainText( 'Copied to Français and translated, as a draft to review.' );
	const made = wpAt( FR, 'post', 'get', String( links( post ).fr_FR ), '--field=post_content' );
	expect( made ).toContain( '<blockquote>FR Hello there\n\nFR the world</blockquote>' );
	expect( made ).toContain( 'FR The river [which floods] is [gallery ids="1,2"] wide.' );
	expect( made ).toContain( 'FR Roses <em>FR are red\nFR Violets</em>FR  are blue'.replace( 'FR  are', ' FR are' ) );
	expect( await page.evaluate( () => window.said ) ).toContain( 'The river [which floods] is {1} wide.' );
} );

test( 'without a translator or a service: says what to do', async ( { page } ) => {
	const post = Number( wpAt( EN, 'post', 'create', '--post_status=publish', '--post_title=Rain', '--porcelain' ) );
	await page.route( /windrose-sabir(\/|%2F)v1(\/|%2F)copy/, async ( route ) => {
		const response = await route.fetch();
		const body = await response.json();
		await route.fulfill( { response, json: { ...body, translate: { ...body.translate, service: null } } } );
	} );
	await browserTranslator( page, false );
	await openEditor( page, EN, post );
	const panel = await languagesPanel( page );
	await expect( panel.getByText( /open this page in Chrome or Edge/ ) ).toBeVisible();
	await expect( panel.getByRole( 'button', { name: 'Copy as drafts' } ) ).toBeVisible();
	await expect( panel.getByRole( 'button', { name: 'Copy and translate', exact: true } ) ).toHaveCount( 0 );
} );

test( 'bulk action: copy and translate from the post list', async ( { page } ) => {
	await page.goto( `${ EN }wp-admin/edit.php` );
	const action = page.locator( '#bulk-action-selector-top' );
	await expect( action.locator( 'option', { hasText: 'Testlator' } ) ).toHaveText( 'Copy to Français as drafts, translated by Testlator' );
	await page.locator( `#cb-select-${ state.second }` ).check();
	await action.selectOption( `windrose_sabir_translate_${ state.fr }_sabir-test` );
	await page.locator( '#doaction' ).click();
	await expect( page.locator( '.notice-success' ) ).toContainText( 'and translated, as a draft to review.' );
	const draft = links( state.second ).fr_FR;
	expect( JSON.parse( wpAt( FR, 'post', 'get', String( draft ), '--format=json' ) ).post_content ).toContain( '<p>FR Summer.</p>' );
} );

test( 'switched off: nothing is offered', async ( { page } ) => {
	wpAt( '/', 'eval', "Windrose\\Sabir\\Modules::save( array( 'translate' => false ) );" );
	const post = Number( wpAt( EN, 'post', 'create', '--post_status=publish', '--post_title=Autumn', '--porcelain' ) );
	await openEditor( page, EN, post );
	const panel = await languagesPanel( page );
	await expect( panel.getByRole( 'checkbox', { name: 'Copy to Français' } ) ).toBeVisible();
	await expect( panel.getByRole( 'button', { name: either( 'Copy as drafts' ) } ) ).toBeVisible();
	await expect( panel.getByRole( 'button', { name: either( 'Copy and translate', true ), exact: true } ) ).toHaveCount( 0 );
	await page.goto( `${ EN }wp-admin/edit.php` );
	await expect( page.locator( '#bulk-action-selector-top option', { hasText: 'Testlator' } ) ).toHaveCount( 0 );
	await page.goto( MODULES );
	const box = page.getByRole( 'checkbox', { name: either( 'Translate', true ), exact: true } );
	// It needs no connected service: the browser and AI apps can translate too.
	await expect( box ).toBeEnabled();
} );
