/**
 * Windrose Sabir network admin, Modules: one switch per module, the language display of Multisite Language
 * Switcher's own switcher, and what the Language item block follows.
 */
import { Fragment, useEffect, useState } from '@wordpress/element';
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	RadioControl,
	SelectControl,
	Spinner,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';

import { useNotice } from './notice';
import { displays } from '../language-item/displays';

const data = window.windroseSabirNetwork || {};
const ROOT = data.root || '/windrose-sabir/v1';

const MODULES = [
	{
		id: 'copy',
		label: __( 'Copy', 'windrose-sabir' ),
		help: __(
			'Copy a post to another site of its language group as a linked draft: the Languages panel in the editor and bulk actions in the post lists.',
			'windrose-sabir'
		),
	},
	{
		id: 'translate',
		label: __( 'Translate', 'windrose-sabir' ),
		help: __(
			'“Copy and translate” next to Copy: the copy is a draft that is already translated, for a person to review. Needs the Copy module.',
			'windrose-sabir'
		),
	},
	{
		id: 'site_editor',
		label: __( 'Site Editor', 'windrose-sabir' ),
		help: __(
			'The Language item block for the Navigation, the language display below, and Site Health checks of the header. When switched off, language items already placed show nothing.',
			'windrose-sabir'
		),
	},
	{
		id: 'logbook',
		label: __( 'Logbook', 'windrose-sabir' ),
		help: __(
			'Export the languages and translations of the network (JSON and CSV), also with WP-CLI.',
			'windrose-sabir'
		),
	},
];

/**
 * The three ways to translate, what each costs and needs.
 *
 * @param {Object} props
 * @param {Object} props.state `translate` of the settings route: service (name, '' for none), connectors (address).
 */
function TranslateWays( { state } ) {
	return (
		<div className="windrose-sabir__ways">
			<p>
				{ __(
					'There are three ways to translate. Each person can use the one that suits them:',
					'windrose-sabir'
				) }
			</p>
			<ul>
				<li>
					<strong>
						{ __( 'In the browser: free.', 'windrose-sabir' ) }
					</strong>
					<p>
						{ __(
							'Nothing to set up, and the texts stay on the person’s computer. The translations are simpler: expect more to correct. Works in the editor, in Chrome or Edge on a computer. The browser downloads each language once.',
							'windrose-sabir'
						) }
					</p>
				</li>
				<li>
					<strong>
						{ __(
							'With an AI service connected in WordPress: paid.',
							'windrose-sabir'
						) }
					</strong>
					<p>
						{ __(
							'Better translations with one click, in the editor and for several posts at once in the post lists. It needs an API key, and the service bills its use, usually apart from a chat subscription. It receives the texts of a post only when someone asks for a translation.',
							'windrose-sabir'
						) }
					</p>
					<p>
						{ state.service
							? sprintf(
									/* translators: %s: name of the translation service. */
									__(
										'Connected on the main site: %s. Each site uses its own connection, unless the key is set for the whole network in wp-config.php.',
										'windrose-sabir'
									),
									state.service
								)
							: __(
									'No service that can write text is connected on the main site.',
									'windrose-sabir'
								) }
					</p>
					<p>
						<a href={ state.connectors }>
							{ __( 'Settings, Connectors', 'windrose-sabir' ) }
						</a>
					</p>
				</li>
				<li>
					<strong>
						{ __(
							'From your own AI app, such as Claude or ChatGPT: included in your plan there.',
							'windrose-sabir'
						) }
					</strong>
					<p>
						{ __(
							'Better translations too, without an API key. You ask for them in the app’s chat, not in WordPress, for example: “Translate the post Spring fields into French.” The app must be connected to the site the post is on, with an MCP plugin such as Easy MCP AI, Novamira or MCP Adapter. Allow it the Windrose Sabir abilities. The company behind the app receives the texts, and not every plan allows such a connection.',
							'windrose-sabir'
						) }
					</p>
				</li>
			</ul>
		</div>
	);
}

export default function ModulesScreen() {
	const [ settings, setSettings ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ notice, notify ] = useNotice();

	useEffect( () => {
		apiFetch( { path: `${ ROOT }/settings` } )
			.then( setSettings )
			.catch( ( error ) => notify( 'error', error.message ) );
	}, [ notify ] );

	const item = settings?.language_item || {};
	const setItem = ( change ) =>
		setSettings( {
			...settings,
			language_item: { ...item, ...change },
		} );

	const save = async () => {
		setBusy( true );
		try {
			setSettings(
				await apiFetch( {
					path: `${ ROOT }/settings`,
					method: 'POST',
					data: settings,
				} )
			);
			notify( 'success', __( 'Settings saved.', 'windrose-sabir' ) );
		} catch ( error ) {
			notify( 'error', error.message );
		}
		setBusy( false );
	};

	if ( ! settings ) {
		return (
			<>
				{ notice }
				<Spinner />
			</>
		);
	}

	return (
		<>
			{ notice }
			<Card className="windrose-sabir__card">
				<CardHeader>
					<h2 className="windrose-sabir__card-title">
						{ __( 'Modules', 'windrose-sabir' ) }
					</h2>
				</CardHeader>
				<CardBody>
					<p>
						{ __(
							'Language groups are always on. Each other module is switched on or off for the whole network.',
							'windrose-sabir'
						) }
					</p>
					{ MODULES.map( ( module ) => (
						<Fragment key={ module.id }>
							<ToggleControl
								__nextHasNoMarginBottom
								label={ module.label }
								help={ module.help }
								checked={ !! settings.modules[ module.id ] }
								onChange={ ( checked ) =>
									setSettings( {
										...settings,
										modules: {
											...settings.modules,
											[ module.id ]: checked,
										},
									} )
								}
							/>
							{ 'translate' === module.id && (
								<TranslateWays state={ settings.translate } />
							) }
						</Fragment>
					) ) }
				</CardBody>
			</Card>
			<Card className="windrose-sabir__card">
				<CardHeader>
					<h2 className="windrose-sabir__card-title">
						{ __( 'Language display', 'windrose-sabir' ) }
					</h2>
				</CardHeader>
				<CardBody>
					<RadioControl
						label={ __(
							'Languages in Multisite Language Switcher’s switcher and in the toolbar',
							'windrose-sabir'
						) }
						help={ __(
							'Applies to the switcher, widget and shortcode of Multisite Language Switcher, and to the language shown after site names in the toolbar, on every site, once the network has a language group, and with the Site Editor module on. Flags stand for countries, not languages: names are clearer for visitors. The Language item block has its own setting below.',
							'windrose-sabir'
						) }
						selected={ settings.display }
						options={ [
							{
								label: __(
									'Language names (no flags)',
									'windrose-sabir'
								),
								value: 'names',
							},
							{
								label: __(
									'Language codes (no flags)',
									'windrose-sabir'
								),
								value: 'codes',
							},
							{
								label: __(
									'As set on each site (flags allowed)',
									'windrose-sabir'
								),
								value: 'flags',
							},
						] }
						onChange={ ( display ) =>
							setSettings( { ...settings, display } )
						}
					/>
				</CardBody>
			</Card>
			<Card className="windrose-sabir__card">
				<CardHeader>
					<h2 className="windrose-sabir__card-title">
						{ __( 'Language item', 'windrose-sabir' ) }
					</h2>
				</CardHeader>
				<CardBody>
					<RadioControl
						label={ __(
							'The Language item block follows',
							'windrose-sabir'
						) }
						help={ __(
							'What every Language item block shows unless the block itself sets it (block settings, "Network setting").',
							'windrose-sabir'
						) }
						selected={ item.follows }
						options={ [
							{
								label: __(
									'Windrose Sabir settings (below, the same on every site)',
									'windrose-sabir'
								),
								value: 'sabir',
							},
							{
								label: __(
									'Multisite Language Switcher settings of each site',
									'windrose-sabir'
								),
								value: 'msls',
							},
						] }
						onChange={ ( follows ) => setItem( { follows } ) }
					/>
					{ 'msls' === item.follows ? (
						<p>
							{ __(
								'Each site’s Multisite Language Switcher settings apply: its description of each site as the label (or codes, when the language display above shows codes or the site shows flags only), “Show the current blog”, “Show only links with a translation”, and the text in “Text/HTML before or after each item” as the separator. Flags and the list’s own HTML are left out: they have no place in a menu.',
								'windrose-sabir'
							) }
						</p>
					) : (
						<>
							<SelectControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={ __( 'Show', 'windrose-sabir' ) }
								value={ item.display }
								options={ displays() }
								onChange={ ( display ) =>
									setItem( { display } )
								}
							/>
							<ToggleControl
								__nextHasNoMarginBottom
								label={ __(
									'Show the current language',
									'windrose-sabir'
								) }
								checked={ !! item.show_current }
								onChange={ ( checked ) =>
									setItem( { show_current: checked } )
								}
							/>
							<ToggleControl
								__nextHasNoMarginBottom
								label={ __(
									'Hide languages without a translation of the page',
									'windrose-sabir'
								) }
								help={ __(
									'Otherwise those languages link to their site’s home page.',
									'windrose-sabir'
								) }
								checked={ !! item.hide_missing }
								onChange={ ( checked ) =>
									setItem( { hide_missing: checked } )
								}
							/>
							<TextControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={ __(
									'Separator between languages',
									'windrose-sabir'
								) }
								help={ __(
									'A short text shown between the languages of a list, such as | or /. Leave empty for none.',
									'windrose-sabir'
								) }
								maxLength={ 8 }
								value={ item.separator || '' }
								onChange={ ( separator ) =>
									setItem( { separator } )
								}
							/>
							<SelectControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={ __( 'Order', 'windrose-sabir' ) }
								value={ item.order }
								options={ [
									{
										label: __(
											'The language group’s order, the same on every site',
											'windrose-sabir'
										),
										value: 'fixed',
									},
									{
										label: __(
											'The current language first',
											'windrose-sabir'
										),
										value: 'current_first',
									},
								] }
								onChange={ ( order ) => setItem( { order } ) }
							/>
						</>
					) }
				</CardBody>
			</Card>
			<Button
				__next40pxDefaultSize
				variant="primary"
				isBusy={ busy }
				disabled={ busy }
				accessibleWhenDisabled
				onClick={ save }
			>
				{ __( 'Save', 'windrose-sabir' ) }
			</Button>
		</>
	);
}
