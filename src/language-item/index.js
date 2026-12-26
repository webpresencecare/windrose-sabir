/**
 * The language item block in the editor (the front end is rendered by PHP, Language_Item). The preview lists the
 * languages of the site's group without links, with the settings the block will use (its own, else the network
 * setting for this site); core's Navigation block accepts it as a child.
 */
import { registerBlockType } from '@wordpress/blocks';
import { addFilter } from '@wordpress/hooks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, SelectControl } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { language } from '@wordpress/icons';

import metadata from '../../blocks/language-item/block.json';
import { displays } from './displays';
import './editor.scss';

const NAME = metadata.name;

// Core's Navigation block takes the language item as a child (the server adds it to its allowed blocks too).
addFilter(
	'blocks.registerBlockType',
	'windrose-sabir/navigation-language-item',
	( settings, name ) => {
		if ( 'core/navigation' !== name ) {
			return settings;
		}
		const allowed = settings.allowedBlocks || [];
		return allowed.includes( NAME )
			? settings
			: { ...settings, allowedBlocks: [ ...allowed, NAME ] };
	}
);

const NETWORK = window.windroseSabirLanguageItem || {};
const DEFAULTS = {
	display: 'name',
	showCurrent: true,
	hideMissing: false,
	separator: '',
	order: 'fixed',
	...( NETWORK.defaults || {} ),
};

/**
 * The text of one language, as the block shows it.
 *
 * @param {Object} item    Language.
 * @param {string} display name, code, code_name or label.
 * @return {string} Text.
 */
function text( item, display ) {
	if ( 'code' === display ) {
		return item.code;
	}
	if ( 'code_name' === display ) {
		return `${ item.code } ${ item.name }`;
	}
	if ( 'label' === display ) {
		return item.label || item.name;
	}
	return item.name;
}

/**
 * A three-way choice for a boolean attribute: the network setting (unset), yes or no.
 *
 * @param {boolean|undefined} value Attribute.
 * @return {string} '', 'yes' or 'no'.
 */
function choice( value ) {
	if ( undefined === value ) {
		return '';
	}
	return value ? 'yes' : 'no';
}

/**
 * The attribute for a three-way choice.
 *
 * @param {string} value '', 'yes' or 'no'.
 * @return {boolean|undefined} Attribute.
 */
function fromChoice( value ) {
	if ( '' === value ) {
		return undefined;
	}
	return 'yes' === value;
}

/**
 * "Network setting (…)": the first option of each setting, naming what it gives on this site.
 *
 * @param {string} current What the setting gives here.
 * @return {string} Label.
 */
function networkLabel( current ) {
	return sprintf(
		/* translators: %s: what the network setting gives on this site, such as "Language codes". */
		__( 'Network setting (%s)', 'windrose-sabir' ),
		current
	);
}

function Edit( { attributes, setAttributes, context } ) {
	const { layout } = attributes;
	const display = attributes.display ?? DEFAULTS.display;
	const showCurrent = attributes.showCurrent ?? DEFAULTS.showCurrent;
	const dropdown = 'dropdown' === layout;
	const inNavigation = context?.maxNestingLevel !== undefined;
	let items = ( window.windroseSabirLanguages || [] ).filter(
		( item ) => dropdown || showCurrent || ! item.current
	);
	if ( 'current_first' === DEFAULTS.order ) {
		items = [ ...items ].sort(
			( a, b ) => Number( b.current ) - Number( a.current )
		);
	}
	const blockProps = useBlockProps( {
		className: inNavigation
			? 'wp-block-navigation-item windrose-language-item-editor'
			: 'windrose-language-item windrose-language-item-editor',
	} );
	const options = displays();
	const yesNo = ( value, yes, no ) => ( value ? yes : no );

	const controls = (
		<InspectorControls>
			<PanelBody title={ __( 'Settings', 'windrose-sabir' ) }>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Form', 'windrose-sabir' ) }
					value={ layout }
					options={ [
						{
							label: __( 'List', 'windrose-sabir' ),
							value: 'list',
						},
						{
							label: __(
								'Dropdown (the current language opens the others)',
								'windrose-sabir'
							),
							value: 'dropdown',
						},
					] }
					onChange={ ( value ) => setAttributes( { layout: value } ) }
				/>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Show', 'windrose-sabir' ) }
					value={ attributes.display ?? '' }
					options={ [
						{
							label: networkLabel(
								options.find(
									( option ) =>
										option.value === DEFAULTS.display
								)?.label ?? DEFAULTS.display
							),
							value: '',
						},
						...options,
					] }
					onChange={ ( value ) =>
						setAttributes( { display: value || undefined } )
					}
				/>
				{ ! dropdown && (
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Current language', 'windrose-sabir' ) }
						value={ choice( attributes.showCurrent ) }
						options={ [
							{
								label: networkLabel(
									yesNo(
										DEFAULTS.showCurrent,
										__( 'shown', 'windrose-sabir' ),
										__( 'hidden', 'windrose-sabir' )
									)
								),
								value: '',
							},
							{
								label: __( 'Show it', 'windrose-sabir' ),
								value: 'yes',
							},
							{
								label: __( 'Hide it', 'windrose-sabir' ),
								value: 'no',
							},
						] }
						onChange={ ( value ) =>
							setAttributes( {
								showCurrent: fromChoice( value ),
							} )
						}
					/>
				) }
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __(
						'Languages without a translation of the page',
						'windrose-sabir'
					) }
					value={ choice( attributes.hideMissing ) }
					options={ [
						{
							label: networkLabel(
								yesNo(
									DEFAULTS.hideMissing,
									__( 'hidden', 'windrose-sabir' ),
									__(
										'linked to their home page',
										'windrose-sabir'
									)
								)
							),
							value: '',
						},
						{
							label: __(
								'Link to their site’s home page',
								'windrose-sabir'
							),
							value: 'no',
						},
						{
							label: __( 'Hide them', 'windrose-sabir' ),
							value: 'yes',
						},
					] }
					onChange={ ( value ) =>
						setAttributes( { hideMissing: fromChoice( value ) } )
					}
					help={
						'msls' === NETWORK.follows
							? __(
									'The network setting follows this site’s Multisite Language Switcher settings (Network Admin, Windrose Sabir, Modules).',
									'windrose-sabir'
								)
							: __(
									'The network setting is in Network Admin, Windrose Sabir, Modules, with the separator and the order.',
									'windrose-sabir'
								)
					}
				/>
			</PanelBody>
		</InspectorControls>
	);

	const empty = __(
		'Language item: this site is in no language group, so it shows nothing.',
		'windrose-sabir'
	);

	if ( dropdown && items.length ) {
		const current = items.find( ( item ) => item.current );
		const Wrapper = inNavigation ? 'li' : 'div';
		return (
			<>
				{ controls }
				<Wrapper { ...blockProps }>
					<span
						className={
							inNavigation
								? 'wp-block-navigation-item__content windrose-language-item__toggle'
								: 'windrose-language-item__toggle'
						}
						lang={ current?.tag }
					>
						{ current
							? text( current, display )
							: __( 'Languages', 'windrose-sabir' ) }
						<span
							className="windrose-language-item__icon"
							aria-hidden="true"
						>
							{ ' ▾' }
						</span>
					</span>
				</Wrapper>
			</>
		);
	}

	if ( inNavigation ) {
		return (
			<>
				{ controls }
				<li { ...blockProps }>
					{ items.length
						? items.map( ( item, index ) => (
								<span key={ item.locale }>
									{ index > 0 && DEFAULTS.separator && (
										<span
											className="windrose-language-item__separator"
											aria-hidden="true"
										>
											{ DEFAULTS.separator }
										</span>
									) }
									<span
										className="wp-block-navigation-item__content"
										lang={ item.tag }
										aria-current={
											item.current ? 'true' : undefined
										}
									>
										{ text( item, display ) }
									</span>
								</span>
							) )
						: empty }
				</li>
			</>
		);
	}
	return (
		<>
			{ controls }
			<ul { ...blockProps }>
				{ items.length ? (
					items.map( ( item, index ) => (
						<li
							key={ item.locale }
							className="windrose-language-item__item"
							lang={ item.tag }
						>
							{ index > 0 && DEFAULTS.separator && (
								<span
									className="windrose-language-item__separator"
									aria-hidden="true"
								>
									{ DEFAULTS.separator }
								</span>
							) }
							{ text( item, display ) }
						</li>
					) )
				) : (
					<li>{ empty }</li>
				) }
			</ul>
		</>
	);
}

registerBlockType( metadata, {
	icon: language,
	edit: Edit,
	save: () => null,
} );
