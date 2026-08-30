import { useState } from '@wordpress/element';
import { Modal, Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * The one sentence every consent surface (modal fine print, dashboard and
 * Store Audit consent cards, the PHP admin notice) must repeat verbatim.
 */
export const CLOUD_FINE_PRINT = () => __(
	'Free, no account, no API key. Runs on our infrastructure. Sends your store URL, one product URL and a few category names (publicly available information) to api.blazecommerce.io — never customer or order data. One toggle to turn off.',
	'blaze-ai-discovery-for-woocommerce'
);

export const PRIVACY_URL = () => window.blazeaid?.privacyUrl || 'https://blazecommerce.io/privacy-policy/';
export const DISCLOSURE_URL = () =>
	window.blazeaid?.disclosureUrl || 'https://wordpress.org/plugins/blaze-ai-discovery-for-woocommerce/#faq';

const BULLETS = () => [
	{
		title: __( 'Crawler access from the open internet', 'blaze-ai-discovery-for-woocommerce' ),
		body: __(
			"We fetch your pages as GPTBot, OAI-SearchBot, ClaudeBot and PerplexityBot from outside your network — the only way to catch a Cloudflare or firewall block your own server can't see.",
			'blaze-ai-discovery-for-woocommerce'
		),
	},
	{
		title: __( 'Core Web Vitals from real shoppers', 'blaze-ai-discovery-for-woocommerce' ),
		body: __( "Google's field data for your store on mobile — LCP, INP, CLS — not a lab test.", 'blaze-ai-discovery-for-woocommerce' ),
	},
	{
		title: __( 'Your AI Visibility report', 'blaze-ai-discovery-for-woocommerce' ),
		body: __(
			'How often ChatGPT and Google AI mention your store, which pages they cite, and who gets named instead. Refreshed monthly.',
			'blaze-ai-discovery-for-woocommerce'
		),
	},
];

const DETAILS = () => [
	__(
		'Crawler access: your store URL, one public product URL, and the plugin, WordPress, WooCommerce and PHP version numbers. Returns what each AI crawler saw.',
		'blaze-ai-discovery-for-woocommerce'
	),
	__( "Core Web Vitals: your store URL. Returns Google's Chrome UX Report figures for your origin.", 'blaze-ai-discovery-for-woocommerce' ),
	__(
		'AI Visibility: your domain, store country, site locale and up to five product category names. Returns the monthly mentions report.',
		'blaze-ai-discovery-for-woocommerce'
	),
];

export function DisclosureLinks( { style } ) {
	return (
		<p style={ { margin: '8px 0 0', fontSize: 13, ...( style || {} ) } }>
			<a href={ PRIVACY_URL() } target="_blank" rel="noopener noreferrer">
				{ __( 'Privacy policy', 'blaze-ai-discovery-for-woocommerce' ) }
			</a>
			{ ' · ' }
			<a href={ DISCLOSURE_URL() } target="_blank" rel="noopener noreferrer">
				{ __( 'Full disclosure', 'blaze-ai-discovery-for-woocommerce' ) }
			</a>
		</p>
	);
}

/**
 * First-run cloud-checks offer. Shown once per plugin version while consent
 * is off; `onEnable` grants consent, `onDismiss` records "Not now".
 *
 * @param {Object}   props
 * @param {Function} props.onEnable  Grant consent (the primary button).
 * @param {Function} props.onDismiss Record "Not now" and close.
 * @param {boolean}  props.busy      Disable both buttons while the grant is in flight.
 */
export default function CloudChecksModal( { onEnable, onDismiss, busy } ) {
	const [ detailsOpen, setDetailsOpen ] = useState( false );

	return (
		<Modal
			title={ __( 'See what AI assistants actually see', 'blaze-ai-discovery-for-woocommerce' ) }
			onRequestClose={ () => ! busy && onDismiss() }
			shouldCloseOnClickOutside={ false }
			style={ { maxWidth: 560 } }
			className="blazeaid-cloud-checks-modal"
		>
			<p style={ { marginTop: 0 } }>
				{ __( 'Your store audit is already running. Turn on cloud checks and you also get:', 'blaze-ai-discovery-for-woocommerce' ) }
			</p>

			<ul style={ { margin: '0 0 16px', paddingLeft: 0, listStyle: 'none' } }>
				{ BULLETS().map( ( b ) => (
					<li key={ b.title } style={ { margin: '0 0 12px' } }>
						<strong>{ b.title }</strong>
						<p style={ { margin: '2px 0 0', color: '#50575e', fontSize: 13 } }>{ b.body }</p>
					</li>
				) ) }
			</ul>

			<p style={ { color: '#50575e', fontSize: 12, margin: '0 0 4px' } }>
				{ CLOUD_FINE_PRINT() }
				{ ' ' }
				<Button
					variant="link"
					onClick={ () => setDetailsOpen( ! detailsOpen ) }
					aria-expanded={ detailsOpen }
					style={ { fontSize: 12, textDecoration: 'underline' } }
				>
					{ __( 'Details', 'blaze-ai-discovery-for-woocommerce' ) }
				</Button>
			</p>

			{ detailsOpen && (
				<div style={ { background: '#f6f7f7', borderRadius: 4, padding: '10px 12px', margin: '8px 0 12px', fontSize: 12, color: '#3c434a' } }>
					<ul style={ { margin: 0, paddingLeft: 18 } }>
						{ DETAILS().map( ( line ) => (
							<li key={ line } style={ { margin: '0 0 6px' } }>{ line }</li>
						) ) }
					</ul>
					<p style={ { margin: '8px 0 0' } }>
						{ __( 'All of it is publicly available information; nothing about customers, orders or users ever leaves your site.', 'blaze-ai-discovery-for-woocommerce' ) }
					</p>
					<DisclosureLinks style={ { fontSize: 12 } } />
				</div>
			) }

			<div style={ { display: 'flex', gap: 8, justifyContent: 'flex-end', marginTop: 16 } }>
				<Button variant="tertiary" onClick={ onDismiss } disabled={ busy }>
					{ __( 'Not now', 'blaze-ai-discovery-for-woocommerce' ) }
				</Button>
				<Button variant="primary" onClick={ onEnable } isBusy={ busy } disabled={ busy }>
					{ __( 'Turn on cloud checks', 'blaze-ai-discovery-for-woocommerce' ) }
				</Button>
			</div>
		</Modal>
	);
}
