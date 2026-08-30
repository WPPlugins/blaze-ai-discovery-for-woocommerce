import { Card, CardBody, Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { CLOUD_FINE_PRINT, DisclosureLinks } from './CloudChecksModal';

/**
 * The persistent, quiet cloud-checks ask (and the "on" state with a Turn off
 * button). Same fine-print sentence as the first-run modal.
 *
 * @param {Object}   props
 * @param {Object}   props.consent  { granted, decided } from GET /cloud/consent.
 * @param {Function} props.onToggle Called with the new granted value.
 * @param {boolean}  props.busy     Disable the button while a request is in flight.
 */
export default function CloudConsentCard( { consent, onToggle, busy, style } ) {
	if ( ! consent ) {
		return null;
	}
	const granted = !! consent.granted;

	return (
		<Card style={ { marginBottom: 16, ...( style || {} ) } } id="blazeaid-cloud-consent">
			<CardBody style={ { display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 16, flexWrap: 'wrap' } }>
				<div style={ { minWidth: 0, flex: 1 } }>
					<strong>
						{ granted
							? __( 'Cloud checks: on', 'blaze-ai-discovery-for-woocommerce' )
							: __( 'Cloud checks: off', 'blaze-ai-discovery-for-woocommerce' ) }
					</strong>
					<p style={ { margin: '4px 0 0', color: '#555', fontSize: 13 } }>
						{ granted
							? __( 'Your store is checked from outside your network: AI crawler access, Core Web Vitals and your AI Visibility report.', 'blaze-ai-discovery-for-woocommerce' )
							: __( 'Test your store from outside your network and see your AI Visibility report.', 'blaze-ai-discovery-for-woocommerce' ) }
						{ ' ' }
						{ CLOUD_FINE_PRINT() }
					</p>
					<DisclosureLinks style={ { margin: '4px 0 0' } } />
				</div>
				<Button
					variant={ granted ? 'secondary' : 'primary' }
					onClick={ () => onToggle( ! granted ) }
					disabled={ busy }
					isBusy={ busy }
				>
					{ granted
						? __( 'Turn off', 'blaze-ai-discovery-for-woocommerce' )
						: __( 'Turn on cloud checks', 'blaze-ai-discovery-for-woocommerce' ) }
				</Button>
			</CardBody>
		</Card>
	);
}
