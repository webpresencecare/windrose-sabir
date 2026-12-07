/**
 * The texts the language item can show for each language: the block's settings and the network setting (Network
 * Admin, Windrose Sabir, Modules) offer the same list.
 */
import { __ } from '@wordpress/i18n';

/**
 * The display options, translated when called.
 *
 * @return {Array<{label: string, value: string}>} Options.
 */
export function displays() {
	return [
		{
			label: __(
				'Language names, in their own language',
				'windrose-sabir'
			),
			value: 'name',
		},
		{ label: __( 'Language codes', 'windrose-sabir' ), value: 'code' },
		{
			label: __( 'Language codes and names', 'windrose-sabir' ),
			value: 'code_name',
		},
		{
			label: __(
				'Labels from Multisite Language Switcher',
				'windrose-sabir'
			),
			value: 'label',
		},
	];
}
