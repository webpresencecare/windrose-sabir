/**
 * Copy, end to end: an article copied English to French as a linked draft with network items,
 * captions and credits; the language item correct in the French header. Also the bulk action, the Copy settings on
 * MSLS's settings page and the Site Health checks.
 *
 * Runs on two throwaway sites ("/sabir-e2e-en/", "/sabir-e2e-fr/"), created and deleted by the test with everything on
 * them, in a language group of their own; the English one is their media hub (Windrose Anchors). Windrose Sabir's
 * groups and Windrose Anchors' settings are put back as they were.
 */
import { execFileSync } from 'node:child_process';
import { test, expect } from '@playwright/test';
import { expectAccessible, HOST, WP_CLI_PATH, siteUploads, testData, either, eitherWith } from './helpers.mjs';

const BASE = `https://${ HOST }`;
const EN = '/sabir-e2e-en/';
const FR = '/sabir-e2e-fr/';
const IMAGE = testData( 'images/canola.jpg' );
const OPTIONS = [ 'windrose_sabir_groups', 'windrose_anchors_sites', 'windrose_anchors_hubs', 'windrose_anchors_site_hubs' ];

function wpAt( path, ...args ) {
	return execFileSync( 'wp', [ ...args, ...WP_CLI_PATH, `--url=${ BASE }${ path }` ], {
		encoding: 'utf8',
		stdio: [ 'ignore', 'pipe', 'pipe' ],
	} ).trim();
}

/**
 * Stops the test when a throwaway site's address does not lead to that site: WP-CLI falls back to the main site
 * for an unknown address, and the test would then write to the main site's options.
 */
function assertSite( path, id ) {
	const found = Number( wpAt( path, 'eval', 'echo get_current_blog_id();' ) );
	if ( found !== id ) {
		throw new Error( `${ path } leads to site ${ found }, not to the test site ${ id }: nothing written.` );
	}
}

function tryWp( path, ...args ) {
	try {
		return wpAt( path, ...args );
	} catch {
		return null;
	}
}

const state = { before: {}, sabirMeta: [], en: 0, fr: 0, image: 0, post: 0, second: 0, draft: 0, drafts: {} };

test.describe.configure( { mode: 'serial' } );

test.beforeAll( () => {
	for ( const option of OPTIONS ) {
		state.before[ option ] = tryWp( '/', 'site', 'option', 'get', option, '--format=json' );
	}
	state.sabirMeta = JSON.parse(
		wpAt( '/', 'eval', "global $wpdb; echo wp_json_encode( $wpdb->get_results( \"SELECT blog_id, meta_value FROM {$wpdb->blogmeta} WHERE meta_key = 'windrose_sabir_group'\", ARRAY_A ) );" )
	);
	state.en = Number( wpAt( '/', 'site', 'create', '--slug=sabir-e2e-en', '--title=Sabir e2e English', '--porcelain' ) );
	state.fr = Number( wpAt( '/', 'site', 'create', '--slug=sabir-e2e-fr', '--title=Sabir e2e Français', '--porcelain' ) );
	assertSite( EN, state.en );
	assertSite( FR, state.fr );
	wpAt( FR, 'option', 'update', 'WPLANG', 'fr_FR' );
	wpAt( EN, 'option', 'update', 'msls', JSON.stringify( { description: 'English', output_current_blog: '1' } ), '--format=json' );
	wpAt( FR, 'option', 'update', 'msls', JSON.stringify( { description: 'Français', output_current_blog: '1' } ), '--format=json' );
	wpAt( '/', 'eval', `$r = Windrose\\Sabir\\Groups::save( 0, 'Sabir e2e copy', array( ${ state.en }, ${ state.fr } ), ${ state.en } ); if ( is_wp_error( $r ) ) { WP_CLI::error( $r->get_error_message() ); }` );
	// The English site is the French site's media hub, whether or not hubs follow language groups.
	const allowed = state.before.windrose_anchors_sites ? JSON.parse( state.before.windrose_anchors_sites ) : [];
	wpAt( '/', 'site', 'option', 'update', 'windrose_anchors_sites', JSON.stringify( [ ...allowed, state.fr ] ), '--format=json' );
	const hubs = state.before.windrose_anchors_hubs ? JSON.parse( state.before.windrose_anchors_hubs ) : [];
	wpAt( '/', 'site', 'option', 'update', 'windrose_anchors_hubs', JSON.stringify( [ ...hubs, state.en ] ), '--format=json' );
	const siteHubs = state.before.windrose_anchors_site_hubs ? JSON.parse( state.before.windrose_anchors_site_hubs ) : {};
	wpAt( '/', 'site', 'option', 'update', 'windrose_anchors_site_hubs', JSON.stringify( { ...siteHubs, [ state.fr ]: state.en } ), '--format=json' );

	// The article: image block with caption and credit, featured image; the image is not shared yet.
	state.image = Number( wpAt( EN, 'media', 'import', IMAGE, '--title=Canola field', '--alt=Yellow canola field', '--caption=Photo: Jane Doe', '--porcelain' ) );
	const src = wpAt( EN, 'eval', `echo wp_get_attachment_image_url( ${ state.image }, 'medium' );` );
	const content =
		'<!-- wp:paragraph -->\n<p>Canola flowers in May.</p>\n<!-- /wp:paragraph -->\n\n' +
		`<!-- wp:image {"id":${ state.image },"sizeSlug":"medium","linkDestination":"none"} -->\n` +
		`<figure class="wp-block-image size-medium"><img src="${ src }" alt="Yellow canola field" class="wp-image-${ state.image }"/><figcaption class="wp-element-caption">Canola in May. Photo: Jane Doe</figcaption></figure>\n` +
		'<!-- /wp:image -->';
	state.post = Number( wpAt( EN, 'post', 'create', '--post_status=publish', '--post_title=Spring fields', `--post_content=${ content }`, '--porcelain' ) );
	wpAt( EN, 'post', 'meta', 'update', String( state.post ), '_thumbnail_id', String( state.image ) );
	// Two drafts prepared in several languages, each with a new image attached to it (not shared, not published).
	for ( const key of [ 'network', 'copy' ] ) {
		const draft = Number( wpAt( EN, 'post', 'create', '--post_status=draft', `--post_title=Draft ${ key }`, '--porcelain' ) );
		const image = Number( wpAt( EN, 'media', 'import', IMAGE, `--post_id=${ draft }`, `--title=Draft image ${ key }`, '--porcelain' ) );
		const url = wpAt( EN, 'eval', `echo wp_get_attachment_image_url( ${ image }, 'medium' );` );
		wpAt(
			EN,
			'post',
			'update',
			String( draft ),
			`--post_content=<!-- wp:image {"id":${ image },"sizeSlug":"medium"} -->\n<figure class="wp-block-image size-medium"><img src="${ url }" alt="" class="wp-image-${ image }"/></figure>\n<!-- /wp:image -->`
		);
		state.drafts[ key ] = { post: draft, image };
	}
	state.second = Number( wpAt( EN, 'post', 'create', '--post_status=publish', '--post_title=Summer fields', '--post_content=<!-- wp:paragraph --><p>Summer.</p><!-- /wp:paragraph -->', '--porcelain' ) );

	// The French header's menu (core falls back to the most recent one) holds a language item.
	wpAt(
		FR,
		'post',
		'create',
		'--post_type=wp_navigation',
		'--post_status=publish',
		'--post_title=Menu',
		`--post_content=<!-- wp:navigation-link {"label":"Accueil","url":"${ BASE }${ FR }","kind":"custom"} /--><!-- wp:windrose/language-item /-->`
	);
} );

test.afterAll( () => {
	// Deleting the sites removes their content and uploads; the French network items go with their site.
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

/** Opens a post in the editor with the settings sidebar and the Languages panel open. */
async function openLanguagesPanel( page, path, post ) {
	await page.goto( `${ path }wp-admin/post.php?post=${ post }&action=edit` );
	await page.waitForFunction( () => window.wp?.data?.select( 'core/editor' )?.getCurrentPostId() );
	await page.evaluate( () => {
		window.wp.data.dispatch( 'core/preferences' ).set( 'core/edit-post', 'welcomeGuide', false );
		window.wp.data.dispatch( 'core/edit-post' ).openGeneralSidebar( 'edit-post/document' );
	} );
	const toggle = page.getByRole( 'button', { name: either( 'Languages', true ), exact: true } );
	await expect( toggle ).toBeVisible();
	if ( 'false' === ( await toggle.getAttribute( 'aria-expanded' ) ) ) {
		await toggle.click();
	}
	return page.locator( '.windrose-sabir-languages' );
}

test( 'Languages panel: copy the article to French as a linked draft', async ( { page } ) => {
	const panel = await openLanguagesPanel( page, EN, state.post );
	const box = panel.getByRole( 'checkbox', { name: 'Copy to Français' } );
	await expect( box ).toBeVisible();
	await box.check();
	await expect( panel ).toContainText( '1 image or file will be shared with the network first.' );
	await expectAccessible( page, '.windrose-sabir-languages' );

	const copied = page.waitForResponse( ( r ) => r.url().includes( `windrose-sabir/v1/copy/${ state.post }` ) && r.request().method() === 'POST' );
	await panel.getByRole( 'button', { name: either( 'Copy as drafts' ) } ).click();
	const result = ( await ( await copied ).json() ).results[ 0 ];
	expect( result.ok ).toBe( true );
	state.draft = result.post;

	await expect( panel ).toContainText( 'Copied to Français as a draft.' );
	await expect( panel ).toContainText( 'Shared with the network' );
	await expect( panel.getByRole( 'link', { name: /Edit the draft/ } ) ).toHaveAttribute( 'href', new RegExp( `${ FR }wp-admin/post\\.php\\?post=${ state.draft }` ) );
	// The panel now lists the translation instead of the box.
	await expect( panel.getByRole( 'link', { name: 'Spring fields' } ) ).toBeVisible();
	await expect( panel.getByRole( 'checkbox', { name: 'Copy to Français' } ) ).toHaveCount( 0 );
	await expectAccessible( page, '.windrose-sabir-languages' );
} );

for ( const [ key, label, expected ] of [
	[ 'network', 'Use network items (one file for every language)', '1 image or file will be shared with the network first.' ],
	[ 'copy', 'Copy the files to each site', '1 image or file will be copied into the other site’s media library.' ],
] ) {
	test( `a draft prepared in several languages: images choice "${ key }"`, async ( { page } ) => {
		const { post, image } = state.drafts[ key ];
		const panel = await openLanguagesPanel( page, EN, post );
		await panel.getByRole( 'checkbox', { name: 'Copy to Français' } ).check();
		const choice = panel.getByRole( 'radiogroup', { name: 'Images' } );
		await expect( choice ).toBeVisible();
		await choice.getByRole( 'radio', { name: label } ).check();
		await expect( panel ).toContainText( expected );
		await expectAccessible( page, '.windrose-sabir-languages' );

		const copied = page.waitForResponse( ( r ) => r.url().includes( `windrose-sabir/v1/copy/${ post }` ) && r.request().method() === 'POST' );
		await panel.getByRole( 'button', { name: either( 'Copy as drafts' ) } ).click();
		const result = ( await ( await copied ).json() ).results[ 0 ];
		expect( result.ok, result.error ).toBe( true );
		const content = JSON.parse( wpAt( FR, 'post', 'get', String( result.post ), '--format=json' ) ).post_content;
		const item = Number( content.match( /"id":(\d+)/ )[ 1 ] );
		const hub = tryWp( FR, 'post', 'meta', 'get', String( item ), '_windrose_anchors_hub' );
		if ( 'network' === key ) {
			expect( Number( hub ) ).toBe( image );
			expect( result.images[ 0 ].how ).toBe( 'share' );
		} else {
			expect( hub ).toBeFalsy();
			expect( result.images[ 0 ].reason ).toBe( 'chosen' );
			expect( wpAt( FR, 'post', 'meta', 'get', String( item ), '_windrose_sabir_source' ) ).toBe( `${ state.en }:${ image }` );
		}
		// The English draft is still a draft: nothing was published.
		expect( wpAt( EN, 'post', 'get', String( post ), '--field=post_status' ) ).toBe( 'draft' );
	} );
}

test( 'the French draft: network items, caption and credit, linked both ways', async ( { request } ) => {
	const draft = JSON.parse( wpAt( FR, 'post', 'get', String( state.draft ), '--format=json' ) );
	expect( draft.post_status ).toBe( 'draft' );
	expect( draft.post_title ).toBe( 'Spring fields' );
	const item = Number( wpAt( FR, 'post', 'meta', 'get', String( state.draft ), '_thumbnail_id' ) );
	expect( Number( wpAt( FR, 'post', 'meta', 'get', String( item ), '_windrose_anchors_hub' ) ) ).toBe( state.image );
	expect( draft.post_content ).toContain( `"id":${ item }` );
	expect( draft.post_content ).toContain( `wp-image-${ item }` );
	expect( draft.post_content ).toContain( 'Canola in May. Photo: Jane Doe' );
	expect( wpAt( FR, 'eval', `echo get_post_meta( ${ item }, '_wp_attachment_image_alt', true );` ) ).toBe( 'Yellow canola field' );
	expect( wpAt( EN, 'post', 'meta', 'get', String( state.image ), '_windrose_anchors_shared' ) ).toBe( '1' );
	expect( JSON.parse( wpAt( EN, 'option', 'get', `msls_${ state.post }`, '--format=json' ) ) ).toEqual( { fr_FR: state.draft } );
	expect( JSON.parse( wpAt( FR, 'option', 'get', `msls_${ state.draft }`, '--format=json' ) ) ).toEqual( { en_US: state.post } );

	// Published, the French post shows the hub's file (answering) with the French caption block.
	wpAt( FR, 'post', 'update', String( state.draft ), '--post_status=publish' );
	const url = wpAt( FR, 'eval', `echo get_permalink( ${ state.draft } );` );
	const html = await ( await request.get( url ) ).text();
	const src = html.match( new RegExp( `<img[^>]+class="wp-image-${ item }"[^>]*>` ) )?.[ 0 ].match( /src="([^"]+)"/ )?.[ 1 ];
	expect( src ).toContain( `/uploads/sites/${ state.en }/` );
	expect( ( await request.get( src ) ).status() ).toBe( 200 );
	expect( html ).toContain( 'Canola in May. Photo: Jane Doe' );
} );

test( 'the language item is correct in the French header', async ( { page, request } ) => {
	const enUrl = wpAt( EN, 'eval', `echo get_permalink( ${ state.post } );` );
	const frUrl = wpAt( FR, 'eval', `echo get_permalink( ${ state.draft } );` );
	await page.goto( frUrl );
	// The other languages are links; the current one is plain text.
	const items = await page.locator( 'header li.wp-block-navigation-item.windrose-language-item__item' ).evaluateAll( ( lis ) =>
		lis.map( ( li ) => {
			const item = li.querySelector( '.wp-block-navigation-item__content' );
			return {
				tag: item.tagName.toLowerCase(),
				href: item.getAttribute( 'href' ),
				hreflang: item.getAttribute( 'hreflang' ),
				lang: item.getAttribute( 'lang' ),
				current: item.getAttribute( 'aria-current' ),
				name: item.querySelector( '[translate="no"]' )?.textContent,
			};
		} )
	);
	// Ipsum's header holds the menu twice (the navigation and its mobile overlay): the same items each time.
	const distinct = [ ...new Map( items.map( ( item ) => [ JSON.stringify( item ), item ] ) ).values() ];
	expect( distinct ).toEqual( [
		{ tag: 'a', href: enUrl, hreflang: 'en', lang: 'en', current: null, name: 'English' },
		{ tag: 'span', href: null, hreflang: null, lang: 'fr', current: 'true', name: 'Français' },
	] );
	expect( ( await request.get( enUrl ) ).status() ).toBe( 200 );
	// MSLS's hreflang in the head names both languages.
	const hreflang = await page.locator( 'head link[rel="alternate"][hreflang]' ).evaluateAll( ( links ) => links.map( ( link ) => link.getAttribute( 'hreflang' ) ) );
	expect( hreflang ).toContain( 'en' );
	expect( hreflang ).toContain( 'fr' );
} );

test( 'the language item follows the network setting, and its dropdown form', async ( { page } ) => {
	assertSite( FR, state.fr );
	const frUrl = wpAt( FR, 'eval', `echo get_permalink( ${ state.draft } );` );
	const option = tryWp( '/', 'site', 'option', 'get', 'windrose_sabir_language_item', '--format=json' );
	const msls = wpAt( FR, 'option', 'get', 'msls', '--format=json' );
	const menu = wpAt( FR, 'post', 'list', '--post_type=wp_navigation', '--field=ID', '--posts_per_page=1' );
	const content = wpAt( FR, 'post', 'get', menu, '--field=post_content' );
	const items = page.locator( 'header li.windrose-language-item__item:visible' );
	try {
		// Windrose Sabir's settings: codes, the current language first, a separator.
		wpAt( '/', 'site', 'option', 'update', 'windrose_sabir_language_item', JSON.stringify( { display: 'code', separator: '|', order: 'current_first' } ), '--format=json' );
		await page.goto( frUrl );
		await expect( items ).toHaveCount( 2 );
		await expect( items.nth( 0 ).locator( '[aria-current="true"]' ) ).toHaveAttribute( 'lang', 'fr' );
		await expect( items.nth( 0 ).locator( '[translate="no"]' ) ).toHaveText( 'FR' );
		await expect( items.nth( 1 ).locator( '.windrose-language-item__separator' ) ).toHaveText( '|' );
		await expect( items.nth( 1 ).locator( 'a' ) ).toHaveAttribute( 'hreflang', 'en' );

		// Each site's MSLS settings: the French site does not show the current blog.
		wpAt( '/', 'site', 'option', 'update', 'windrose_sabir_language_item', JSON.stringify( { follows: 'msls' } ), '--format=json' );
		wpAt( FR, 'option', 'update', 'msls', JSON.stringify( { description: 'Français', output_current_blog: '' } ), '--format=json' );
		await page.goto( frUrl );
		await expect( items ).toHaveCount( 1 );
		await expect( items.locator( 'a' ) ).toHaveText( 'English' );

		// The dropdown: the current language opens the others, by keyboard too.
		wpAt( '/', 'site', 'option', 'update', 'windrose_sabir_language_item', JSON.stringify( { display: 'code' } ), '--format=json' );
		wpAt( FR, 'post', 'update', menu, `--post_content=${ content.replace( '<!-- wp:windrose/language-item /-->', '<!-- wp:windrose/language-item {"layout":"dropdown"} /-->' ) }` );
		await page.goto( frUrl );
		const details = page.locator( 'header details.windrose-language-item__details:visible' ).first();
		const summary = details.locator( 'summary' );
		await expect( summary ).toHaveAttribute( 'aria-label', eitherWith( 'Language: %s', 'FR (Français)' ) );
		const english = details.locator( 'a[hreflang="en"]' );
		await expect( english ).toBeHidden();
		await summary.focus();
		await page.keyboard.press( 'Enter' );
		await expect( english ).toBeVisible();
		await expectAccessible( page, 'header' );
		await english.click();
		await expect( page ).toHaveURL( wpAt( EN, 'eval', `echo get_permalink( ${ state.post } );` ) );

		// In the mobile menu too: Ipsum's overlay holds a Navigation whose submenus are always open, so is the dropdown.
		await page.setViewportSize( { width: 390, height: 844 } );
		await page.goto( frUrl );
		await page.locator( 'header button.wp-block-navigation__responsive-container-open:visible' ).first().click();
		const overlay = page.locator( '.wp-block-navigation__responsive-container.is-menu-open details.windrose-language-item__details:visible' ).first();
		await expect( overlay.locator( 'a[hreflang="en"]' ) ).toBeVisible();
		await overlay.locator( 'summary' ).click();
		await expect( overlay.locator( 'a[hreflang="en"]' ) ).toBeHidden();
		await expectAccessible( page, '.wp-block-navigation__responsive-container.is-menu-open' );
	} finally {
		tryWp( '/', 'site', 'option', 'delete', 'windrose_sabir_language_item' );
		if ( null !== option ) {
			wpAt( '/', 'site', 'option', 'update', 'windrose_sabir_language_item', option, '--format=json' );
		}
		wpAt( FR, 'option', 'update', 'msls', msls, '--format=json' );
		wpAt( FR, 'post', 'update', menu, `--post_content=${ content }` );
	}
} );

test( 'the language item block in the editor and Site Health on the French site', async ( { page } ) => {
	await page.goto( `${ FR }wp-admin/site-health.php` );
	// Good results are in the "Passed tests" list (the French admin translates the button, not our text).
	await expect( page.locator( '.site-health-view-passed' ) ).toBeVisible( { timeout: 30000 } );
	await expect( page.locator( '#health-check-issues-good' ).getByText( either( 'The header has a language item' ) ) ).toBeAttached( { timeout: 30000 } );
	await page.locator( '.site-health-view-passed' ).click();
	await expect( page.locator( '#health-check-issues-good' ).getByText( either( 'The header has a language item' ) ) ).toBeVisible();
	await expect( page.locator( '#health-check-issues-good' ).getByText( either( 'Translation links fit the language group' ) ) ).toBeVisible();

	// The block offers its settings and previews the group's languages.
	await page.goto( `${ FR }wp-admin/post-new.php` );
	await page.waitForFunction( () => window.wp?.data?.select( 'core/editor' )?.getCurrentPostId() );
	const id = await page.evaluate( () => {
		window.wp.data.dispatch( 'core/preferences' ).set( 'core/edit-post', 'welcomeGuide', false );
		const block = window.wp.blocks.createBlock( 'windrose/language-item' );
		window.wp.data.dispatch( 'core/block-editor' ).insertBlocks( block );
		window.wp.data.dispatch( 'core/block-editor' ).selectBlock( block.clientId );
		window.wp.data.dispatch( 'core/edit-post' ).openGeneralSidebar( 'edit-post/block' );
		return window.wp.data.select( 'core/editor' ).getCurrentPostId();
	} );
	const canvas = page.frameLocator( 'iframe[name="editor-canvas"]' );
	await expect( canvas.locator( '.windrose-language-item-editor' ) ).toContainText( 'English' );
	await expect( canvas.locator( '.windrose-language-item-editor' ) ).toContainText( 'Français' );
	await page.getByRole( 'combobox', { name: /^(Show|Afficher)$/ } ).selectOption( 'code' );
	await expect( canvas.locator( '.windrose-language-item-editor' ) ).toContainText( 'EN' );
	// Unset settings name what the network setting gives here; the dropdown previews the current language.
	await expect( page.getByRole( 'combobox', { name: either( 'Current language' ) } ).locator( 'option' ).first() ).toHaveText( /\(.+\)/ );
	await page.getByRole( 'combobox', { name: either( 'Form' ) } ).selectOption( 'dropdown' );
	await expect( canvas.locator( '.windrose-language-item-editor .windrose-language-item__toggle' ) ).toContainText( 'FR' );
	await expectAccessible( page, '.block-editor-block-inspector' );
	tryWp( FR, 'post', 'delete', String( id ), '--force' );
} );

test( 'bulk action and the Copy settings on the MSLS settings page', async ( { page } ) => {
	await page.goto( `${ EN }wp-admin/edit.php` );
	await page.getByRole( 'checkbox', { name: 'Select Summer fields' } ).check();
	await page.locator( '#bulk-action-selector-top' ).selectOption( `windrose_sabir_copy_${ state.fr }` );
	await page.locator( '#doaction' ).click();
	await expect( page.locator( '.notice-success' ) ).toContainText( '1 post copied to Sabir e2e Français' );
	await expectAccessible( page, '.notice-success' );
	const links = JSON.parse( wpAt( EN, 'option', 'get', `msls_${ state.second }`, '--format=json' ) );
	expect( Object.keys( links ) ).toEqual( [ 'fr_FR' ] );

	await page.goto( `${ FR }wp-admin/options-general.php?page=MslsAdmin` );
	const section = page.getByRole( 'heading', { name: either( 'Copy (Windrose Sabir)' ) } );
	await expect( section ).toBeVisible();
	await page.getByRole( 'radio', { name: either( 'Leave them out' ) } ).check();
	await page.locator( 'input[name="Submit"]' ).click();
	await expect( page.getByRole( 'radio', { name: either( 'Leave them out' ) } ) ).toBeChecked();
	expect( JSON.parse( wpAt( FR, 'option', 'get', 'windrose_sabir_site', '--format=json' ) ).terms ).toBe( 'skip' );
	await expectAccessible( page, '#wpbody-content' );
} );
