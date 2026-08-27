import { useState, useEffect } from '@wordpress/element';
import { Card, CardHeader, CardBody, Button, Spinner } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';

const statusIcon = ( status ) => {
	switch ( status ) {
		case 'pass': return { icon: '\u2713', color: '#00a32a', bg: '#d4edda' };
		case 'warning': return { icon: '\u26A0', color: '#856404', bg: '#fff3cd' };
		case 'fail': return { icon: '\u2717', color: '#721c24', bg: '#f8d7da' };
		default: return { icon: '\u2139', color: '#004085', bg: '#cce5ff' };
	}
};

export default function Audit() {
	const [ audit, setAudit ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	const [ running, setRunning ] = useState( false );
	const [ consent, setConsent ] = useState( null );

	const loadConsent = () => {
		apiFetch( { path: '/blazeaid/v1/cloud/consent' } ).then( setConsent ).catch( () => setConsent( null ) );
	};

	const loadAudit = () => {
		setLoading( true );
		apiFetch( { path: '/blazeaid/v1/audit' } )
			.then( ( data ) => {
				setAudit( data );
				setLoading( false );
			} )
			.catch( () => setLoading( false ) );
	};

	useEffect( () => { loadAudit(); loadConsent(); }, [] );

	const runAudit = () => {
		setRunning( true );
		apiFetch( { path: '/blazeaid/v1/audit/run', method: 'POST' } )
			.then( ( data ) => {
				setAudit( data );
				setRunning( false );
			} )
			.catch( () => setRunning( false ) );
	};

	const setCloud = ( granted ) => {
		apiFetch( { path: '/blazeaid/v1/cloud/consent', method: 'POST', data: { granted } } )
			.then( ( s ) => { setConsent( s ); runAudit(); } );
	};

	if ( loading ) {
		return (
			<div style={ { padding: 40, textAlign: 'center' } }>
				<Spinner />
			</div>
		);
	}

	const results = audit?.results || [];
	const overall = audit?.overall_status || 'unknown';

	const consentCard = consent ? (
		<Card style={ { marginBottom: 16 } }>
			<CardBody style={ { display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 16 } }>
				<div>
					<strong>{ __( 'Cloud checks', 'blaze-ai-discovery-for-woocommerce' ) }</strong>
					<p style={ { margin: '4px 0 0', color: '#555', fontSize: 13 } }>
						{ consent.granted
							? __( 'On — your store URL is sent to Blaze Commerce to measure page speed.', 'blaze-ai-discovery-for-woocommerce' )
							: __( 'Off — the page speed check needs your store URL to be sent to Blaze Commerce. Nothing else leaves your site.', 'blaze-ai-discovery-for-woocommerce' ) }
					</p>
				</div>
				<Button variant={ consent.granted ? 'secondary' : 'primary' } onClick={ () => setCloud( ! consent.granted ) }>
					{ consent.granted ? __( 'Turn off', 'blaze-ai-discovery-for-woocommerce' ) : __( 'Enable cloud checks', 'blaze-ai-discovery-for-woocommerce' ) }
				</Button>
			</CardBody>
		</Card>
	) : null;

	return (
		<div style={ { maxWidth: 900, margin: '20px auto' } }>
			<div style={ { display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 20 } }>
				<h1>{ __( 'Store Readiness Audit', 'blaze-ai-discovery-for-woocommerce' ) }</h1>
				<Button variant="primary" onClick={ runAudit } disabled={ running }>
					{ running ? __( 'Running…', 'blaze-ai-discovery-for-woocommerce' ) : __( 'Re-run Audit', 'blaze-ai-discovery-for-woocommerce' ) }
				</Button>
			</div>

			{ audit?.run_at && (
				<p style={ { color: '#757575', marginBottom: 16 } }>
					{ __( 'Last run:', 'blaze-ai-discovery-for-woocommerce' ) } { audit.run_at }
				</p>
			) }

			{ ! consent?.granted && consentCard }

			<Card>
				<CardHeader>
					<h3 style={ { margin: 0 } }>
						{ __( 'Readiness Checklist', 'blaze-ai-discovery-for-woocommerce' ) }
						{ ' ' }
						<span style={ {
							padding: '2px 8px',
							borderRadius: 4,
							fontSize: 12,
							...( statusIcon( overall ) ),
						} }>
							{ overall.toUpperCase() }
						</span>
					</h3>
				</CardHeader>
				<CardBody>
					{ results.length > 0 ? (
						<div>
							{ results.map( ( check, i ) => {
								const s = statusIcon( check.status );
								return (
									<div key={ i } style={ {
										display: 'flex',
										alignItems: 'flex-start',
										gap: 12,
										padding: '12px 0',
										borderBottom: i < results.length - 1 ? '1px solid #eee' : 'none',
									} }>
										<span style={ {
											display: 'inline-flex',
											alignItems: 'center',
											justifyContent: 'center',
											width: 28,
											height: 28,
											borderRadius: '50%',
											background: s.bg,
											color: s.color,
											fontWeight: 'bold',
											fontSize: 14,
											flexShrink: 0,
										} }>
											{ s.icon }
										</span>
										<div>
											<strong>{ check.check }</strong>
											<p style={ { margin: '4px 0 0', color: '#555', fontSize: 13 } }>
												{ check.message }
												{ check.link && (
													<>
														{ ' ' }
														<a
															href={ check.link.url }
															target={ check.link.url.startsWith( 'http' ) && ! check.link.url.includes( '/wp-admin/' ) ? '_blank' : '_self' }
															rel="noopener noreferrer"
														>
															{ check.link.label }
														</a>
													</>
												) }
											</p>
										</div>
									</div>
								);
							} ) }
						</div>
					) : (
						<p style={ { color: '#757575' } }>
							{ __( 'No audit has been run yet. Click "Re-run Audit" to check your store.', 'blaze-ai-discovery-for-woocommerce' ) }
						</p>
					) }
				</CardBody>
			</Card>

			{ consent?.granted && consentCard }
		</div>
	);
}
