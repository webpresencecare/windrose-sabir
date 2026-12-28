/**
 * Windrose Sabir in the block editor: the Languages panel (Copy). It lists the other sites of the
 * site's language group with the post's translation there, or a box to copy the post there as a linked draft, and
 * says beforehand what happens to its images (network items, sharing, file copies). With Windrose Anchors, the
 * person chooses network items (default) or copies of the files. With the Translate module a second button copies and
 * translates: in the browser (./browser), or by the AI service connected on the site, which the screen names. When both
 * can, the person chooses, and the choice is remembered.
 */
import { registerPlugin } from '@wordpress/plugins';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import {
	Button,
	CheckboxControl,
	ExternalLink,
	Notice,
	RadioControl,
	Spinner,
} from '@wordpress/components';
import { __, _n, _x, sprintf } from '@wordpress/i18n';
import { speak } from '@wordpress/a11y';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { store as preferencesStore } from '@wordpress/preferences';

import {
	createTranslator,
	findPair,
	hasTranslator,
	translateTexts,
} from './browser';
import './editor.scss';

const data = window.windroseSabirEditor || {};
const PATH = data.rest || '/windrose-sabir/v1/copy';

/**
 * What Copy will do with the media of the chosen sites, in sentences.
 *
 * @param {Object[]} targets Chosen sites.
 * @param {string}   images  network or copy.
 * @return {string[]} Sentences.
 */
function mediaSummary( targets, images ) {
	const total = { network: 0, share: 0, copy: 0, keep: 0 };
	targets.forEach( ( target ) => {
		const media = 'copy' === images ? target.mediaCopy : target.media;
		Object.keys( total ).forEach( ( key ) => {
			total[ key ] += media?.[ key ] ?? 0;
		} );
	} );
	const lines = [];
	if ( total.share ) {
		lines.push(
			sprintf(
				/* translators: %d: number of media items. */
				_n(
					'%d image or file will be shared with the network first.',
					'%d images or files will be shared with the network first.',
					total.share,
					'windrose-sabir'
				),
				total.share
			)
		);
	}
	if ( total.network ) {
		lines.push(
			sprintf(
				/* translators: %d: number of media items. */
				_n(
					'%d image or file will be used as a network item.',
					'%d images or files will be used as network items.',
					total.network,
					'windrose-sabir'
				),
				total.network
			)
		);
	}
	if ( total.copy ) {
		lines.push(
			sprintf(
				/* translators: %d: number of media items. */
				_n(
					'%d image or file will be copied into the other site’s media library.',
					'%d images or files will be copied into the other sites’ media libraries.',
					total.copy,
					'windrose-sabir'
				),
				total.copy
			)
		);
	}
	if ( total.keep ) {
		lines.push(
			sprintf(
				/* translators: %d: number of media items. */
				_n(
					'%d image or file cannot be copied: the content keeps its address.',
					'%d images or files cannot be copied: the content keeps their addresses.',
					total.keep,
					'windrose-sabir'
				),
				total.keep
			)
		);
	}
	return lines;
}

/**
 * The result of one copy.
 *
 * @param {Object}   props
 * @param {Object}   props.result  Result from the REST route.
 * @param {Object[]} props.targets Sites (for the language name).
 */
function Result( { result, targets } ) {
	const target = targets.find( ( site ) => site.id === result.site );
	const language = target?.language ?? String( result.site );
	if ( ! result.ok ) {
		return (
			<Notice status="error" isDismissible={ false }>
				{ sprintf(
					/* translators: 1: language name, 2: error message. */
					_x(
						'%1$s: %2$s',
						'language name and error message',
						'windrose-sabir'
					),
					language,
					result.error
				) }
			</Notice>
		);
	}
	const notes = [
		...result.images.map( ( image ) =>
			sprintf(
				/* translators: 1: media title, 2: what happened to it. */
				_x(
					'%1$s: %2$s',
					'media title and what happened to it',
					'windrose-sabir'
				),
				image.title || __( '(no title)', 'windrose-sabir' ),
				image.text
			)
		),
		...result.notes,
	];
	const skipped = result.terms.filter( ( term ) =>
		[ 'skipped', 'denied' ].includes( term.how )
	);
	const created = result.terms.filter( ( term ) => 'created' === term.how );
	return (
		<Notice status="success" isDismissible={ false }>
			<p>
				{ result.translated
					? sprintf(
							/* translators: %s: language name. */
							__(
								'Copied to %s and translated, as a draft to review.',
								'windrose-sabir'
							),
							language
						)
					: sprintf(
							/* translators: %s: language name. */
							__( 'Copied to %s as a draft.', 'windrose-sabir' ),
							language
						) }{ ' ' }
				{ result.edit && (
					<ExternalLink href={ result.edit }>
						{ __( 'Edit the draft', 'windrose-sabir' ) }
					</ExternalLink>
				) }
			</p>
			{ created.length > 0 && (
				<p>
					{ sprintf(
						/* translators: %s: list of term names. */
						__(
							'New terms there, to translate: %s',
							'windrose-sabir'
						),
						created.map( ( term ) => term.name ).join( ', ' )
					) }
				</p>
			) }
			{ skipped.length > 0 && (
				<p>
					{ sprintf(
						/* translators: %s: list of term names. */
						__( 'Terms left out: %s', 'windrose-sabir' ),
						skipped.map( ( term ) => term.name ).join( ', ' )
					) }
				</p>
			) }
			{ notes.length > 0 && (
				<ul className="windrose-sabir-languages__notes">
					{ notes.map( ( note, index ) => (
						<li key={ index }>{ note }</li>
					) ) }
				</ul>
			) }
		</Notice>
	);
}

/**
 * Copy and translate: who translates, and the button.
 *
 * @param {Object}               props
 * @param {Object|null}          props.service  The service connected on the site ({ id, name }).
 * @param {string}               props.by       browser, service, or '' when neither can.
 * @param {(by: string) => void} props.setBy    Chooses.
 * @param {string[]}             props.missing  Languages the browser cannot translate to, among the chosen ones.
 * @param {boolean}              props.isBusy   Translating now.
 * @param {boolean}              props.disabled Whether the button waits.
 * @param {() => void}           props.onClick  Copies and translates.
 */
function Translate( {
	service,
	by,
	setBy,
	missing,
	isBusy,
	disabled,
	onClick,
} ) {
	if ( ! by ) {
		return (
			<p className="windrose-sabir-languages__translate">
				{ __(
					'To translate the copy too, open this page in Chrome or Edge on a computer. You can also ask your own AI app for the translation, if it is connected to this site.',
					'windrose-sabir'
				) }
			</p>
		);
	}
	const inBrowser = 'browser' === by;
	return (
		<div className="windrose-sabir-languages__translate">
			{ service && hasTranslator() && (
				<RadioControl
					label={ __( 'Translated by', 'windrose-sabir' ) }
					selected={ by }
					options={ [
						{
							label: __( 'This browser', 'windrose-sabir' ),
							description: __(
								'Free. Simpler translations.',
								'windrose-sabir'
							),
							value: 'browser',
						},
						{
							label: service.name,
							description: __(
								'Better translations. The service bills the owner of this site.',
								'windrose-sabir'
							),
							value: 'service',
						},
					] }
					onChange={ setBy }
					disabled={ isBusy }
				/>
			) }
			<p id="windrose-sabir-translate-hint">
				{ inBrowser
					? __(
							'Your browser translates the texts on your computer: free, and they are sent nowhere. Expect simpler translations, and correct each draft before you publish it.',
							'windrose-sabir'
						)
					: sprintf(
							/* translators: %s: name of the translation service. */
							__(
								'“Copy and translate” sends the texts of this post (title, excerpt, content, alternative texts and captions) to %s. Review each draft before you publish it.',
								'windrose-sabir'
							),
							service.name
						) }
			</p>
			{ inBrowser && missing.length > 0 && (
				<p>
					{ sprintf(
						/* translators: %s: list of language names. */
						__(
							'This browser cannot translate this post to: %s',
							'windrose-sabir'
						),
						missing.join( ', ' )
					) }
				</p>
			) }
			<Button
				__next40pxDefaultSize
				variant="secondary"
				isBusy={ isBusy }
				disabled={ disabled }
				accessibleWhenDisabled
				aria-describedby="windrose-sabir-translate-hint"
				onClick={ onClick }
			>
				{ __( 'Copy and translate', 'windrose-sabir' ) }
			</Button>
		</div>
	);
}

function LanguagesPanel() {
	const { postId, isDirty, isSaving, isNew } = useSelect( ( select ) => {
		const editor = select( editorStore );
		return {
			postId: editor.getCurrentPostId(),
			isDirty: editor.isEditedPostDirty(),
			// Not after autosaves: the summary plans every image for every site.
			isSaving: editor.isSavingPost() && ! editor.isAutosavingPost(),
			isNew: editor.isEditedPostNew(),
		};
	}, [] );
	const [ targets, setTargets ] = useState( null );
	const [ anchors, setAnchors ] = useState( false );
	// The language of this site (tag) and the service connected on it, or null when Translate is switched off.
	const [ translation, setTranslation ] = useState( null );
	// Per site ID: what to ask the browser's translator for, null when it cannot translate to that language.
	const [ pairs, setPairs ] = useState( {} );
	const [ download, setDownload ] = useState( 1 );
	const preferred = useSelect(
		( select ) =>
			select( preferencesStore ).get( 'windrose-sabir', 'translateBy' ),
		[]
	);
	const { set: setPreference } = useDispatch( preferencesStore );
	const [ images, setImages ] = useState( 'network' );
	const [ chosen, setChosen ] = useState( [] );
	// What runs: '', 'copy' or 'translate'.
	const [ busy, setBusy ] = useState( '' );
	const [ results, setResults ] = useState( [] );
	const [ error, setError ] = useState( '' );
	const wasSaving = useRef( false );

	const load = useCallback( async () => {
		if ( ! postId || isNew ) {
			setTargets( [] );
			return;
		}
		try {
			const response = await apiFetch( {
				path: `${ PATH }/${ postId }`,
			} );
			setTargets( response.targets );
			setAnchors( !! response.anchors );
			setTranslation( response.translate ?? null );
			setError( '' );
		} catch ( requestError ) {
			setTargets( [] );
			setError( requestError.message );
		}
	}, [ postId, isNew ] );

	useEffect( () => {
		load();
	}, [ load ] );

	// After each save, the media summary may have changed.
	useEffect( () => {
		if ( wasSaving.current && ! isSaving ) {
			load();
		}
		wasSaving.current = isSaving;
	}, [ isSaving, load ] );

	const source = translation?.tag;
	useEffect( () => {
		if ( ! source || ! targets || ! hasTranslator() ) {
			return;
		}
		let current = true;
		Promise.all(
			targets
				.filter( ( target ) => target.can )
				.map( async ( target ) => [
					target.id,
					await findPair( source, target.tag ),
				] )
		).then(
			( found ) => current && setPairs( Object.fromEntries( found ) )
		);
		return () => {
			current = false;
		};
	}, [ source, targets ] );

	const service = translation?.service ?? null;
	let by = '';
	if ( hasTranslator() && ( ! service || 'service' !== preferred ) ) {
		by = 'browser';
	} else if ( service ) {
		by = 'service';
	}

	/**
	 * Translates the texts for one site in the browser.
	 *
	 * @param {number}          site       Site ID.
	 * @param {Promise<Object>} translator The browser's translator.
	 * @return {Promise<Object>} Translations by text ID.
	 */
	const translateHere = async ( site, translator ) => {
		let ready;
		try {
			ready = await translator;
		} catch {
			throw new Error(
				__(
					'Your browser could not start its translator. Check that the browser is up to date and that the computer has enough free space, then try again.',
					'windrose-sabir'
				)
			);
		}
		try {
			const { texts } = await apiFetch( {
				path: addQueryArgs( `${ PATH }/${ postId }/texts`, {
					site,
					images,
				} ),
			} );
			return await translateTexts( ready, texts );
		} finally {
			ready.destroy?.();
		}
	};

	/**
	 * Copies the post to the chosen sites.
	 *
	 * @param {string} translate browser or service: who translates the copies; '' for plain copies.
	 */
	const copy = async ( translate = '' ) => {
		setBusy( translate ? 'translate' : 'copy' );
		setResults( [] );
		setError( '' );
		const all = [];
		// All at once and first of all: the browser allows downloads only right after the click.
		const translators = {};
		if ( 'browser' === translate ) {
			setDownload( 1 );
			chosen.forEach( ( id ) => {
				translators[ id ] = createTranslator(
					pairs[ id ],
					setDownload
				);
				// Its failure is told when its turn comes.
				translators[ id ].catch( () => {} );
			} );
		}
		try {
			// One request per language when translating: each takes a while.
			const runs = translate
				? chosen.map( ( id ) => [ id ] )
				: [ chosen ];
			for ( const sites of runs ) {
				let translations;
				if ( 'browser' === translate ) {
					try {
						translations = await translateHere(
							sites[ 0 ],
							translators[ sites[ 0 ] ]
						);
					} catch ( failure ) {
						// This language only: the others go on.
						all.push( {
							ok: false,
							site: sites[ 0 ],
							error: failure.message,
						} );
						setResults( [ ...all ] );
						continue;
					}
				}
				const response = await apiFetch( {
					path: `${ PATH }/${ postId }`,
					method: 'POST',
					data: {
						sites,
						images,
						...( 'service' === translate && {
							translate: service.id,
						} ),
						...( translations && { translations } ),
					},
				} );
				all.push( ...response.results );
				setResults( [ ...all ] );
				setTargets( response.targets );
				setTranslation( response.translate ?? null );
				setChosen( ( ids ) =>
					ids.filter( ( id ) => ! sites.includes( id ) )
				);
			}
			const done = all.filter( ( r ) => r.ok ).length;
			speak(
				sprintf(
					/* translators: %d: number of drafts. */
					_n(
						'%d draft created.',
						'%d drafts created.',
						done,
						'windrose-sabir'
					),
					done
				),
				done === all.length ? 'polite' : 'assertive'
			);
		} catch ( requestError ) {
			setError( requestError.message );
			speak( requestError.message, 'assertive' );
		}
		setBusy( '' );
	};

	const chosenTargets = ( targets ?? [] ).filter( ( target ) =>
		chosen.includes( target.id )
	);
	const mustSave = isNew || isDirty;
	const hasMedia = chosenTargets.some( ( target ) =>
		Object.values( target.media || {} ).some( ( count ) => count > 0 )
	);

	return (
		<PluginDocumentSettingPanel
			name="windrose-sabir-languages"
			title={ __( 'Languages', 'windrose-sabir' ) }
			className="windrose-sabir-languages"
		>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ targets === null && <Spinner /> }
			{ targets !== null && ! targets.length && ! error && (
				<p>
					{ isNew
						? __(
								'Save the post to copy it to other languages.',
								'windrose-sabir'
							)
						: __(
								'No other site in this site’s language group.',
								'windrose-sabir'
							) }
				</p>
			) }
			{ targets?.map( ( target ) =>
				target.translation ? (
					<p
						key={ target.id }
						className="windrose-sabir-languages__row"
					>
						<strong>{ target.language }</strong>
						{ ': ' }
						{ target.translation.edit ? (
							<a href={ target.translation.edit }>
								{ target.translation.title ||
									__( '(no title)', 'windrose-sabir' ) }
							</a>
						) : (
							// No status: a draft or private post the current user may not read on that site.
							( target.translation.status &&
								target.translation.title ) ||
							( ! target.translation.status &&
								__(
									'A translation you may not read.',
									'windrose-sabir'
								) )
						) }{ ' ' }
						{ target.translation.status && (
							<span className="windrose-sabir-languages__status">
								{ sprintf(
									/* translators: %s: post status (Draft). */
									__( '(%s)', 'windrose-sabir' ),
									target.translation.status
								) }
							</span>
						) }
					</p>
				) : (
					<CheckboxControl
						__nextHasNoMarginBottom
						key={ target.id }
						label={ sprintf(
							/* translators: %s: language name (Français). */
							__( 'Copy to %s', 'windrose-sabir' ),
							target.language
						) }
						help={ target.can ? target.name : target.reason }
						checked={ chosen.includes( target.id ) }
						disabled={ ! target.can || !! busy }
						onChange={ ( checked ) =>
							setChosen(
								checked
									? [ ...chosen, target.id ]
									: chosen.filter(
											( id ) => id !== target.id
										)
							)
						}
					/>
				)
			) }
			{ anchors && hasMedia && (
				<RadioControl
					label={ __( 'Images', 'windrose-sabir' ) }
					selected={ images }
					options={ [
						{
							label: __(
								'Use network items (one file for every language)',
								'windrose-sabir'
							),
							value: 'network',
						},
						{
							label: __(
								'Copy the files to each site',
								'windrose-sabir'
							),
							value: 'copy',
						},
					] }
					onChange={ setImages }
					disabled={ !! busy }
				/>
			) }
			{ chosenTargets.length > 0 &&
				mediaSummary( chosenTargets, images ).map( ( line ) => (
					<p key={ line } className="windrose-sabir-languages__media">
						{ line }
					</p>
				) ) }
			{ targets?.some( ( target ) => ! target.translation ) && (
				<>
					{ mustSave && ! isNew && (
						<p className="windrose-sabir-languages__hint">
							{ __(
								'Save your changes first: Copy uses the saved version.',
								'windrose-sabir'
							) }
						</p>
					) }
					<Button
						__next40pxDefaultSize
						variant="secondary"
						isBusy={ 'copy' === busy }
						disabled={ !! busy || mustSave || ! chosen.length }
						accessibleWhenDisabled
						onClick={ () => copy() }
					>
						{ __( 'Copy as drafts', 'windrose-sabir' ) }
					</Button>
					{ translation && (
						<Translate
							service={ service }
							by={ by }
							setBy={ ( value ) =>
								setPreference(
									'windrose-sabir',
									'translateBy',
									value
								)
							}
							missing={ chosenTargets
								.filter(
									( target ) => null === pairs[ target.id ]
								)
								.map( ( target ) => target.language ) }
							isBusy={ 'translate' === busy }
							disabled={
								!! busy ||
								mustSave ||
								! chosen.length ||
								// The browser has not answered yet for every language.
								( 'browser' === by &&
									chosen.some( ( id ) => ! pairs[ id ] ) )
							}
							onClick={ () => copy( by ) }
						/>
					) }
				</>
			) }
			<div aria-live="polite">
				{ 'translate' === busy && (
					<p>
						{ download < 1
							? __(
									'Your browser is downloading the language. It does this only once.',
									'windrose-sabir'
								)
							: __(
									'Translating. This can take a minute or two for a long post.',
									'windrose-sabir'
								) }
					</p>
				) }
				{ results.map( ( result ) => (
					<Result
						key={ result.site }
						result={ result }
						targets={ targets ?? [] }
					/>
				) ) }
			</div>
		</PluginDocumentSettingPanel>
	);
}

registerPlugin( 'windrose-sabir-languages', { render: LanguagesPanel } );
