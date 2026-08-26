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

	const loadAudit = () => {
		setLoading( true );
		apiFetch( { path: '/blazeaid/v1/audit' } )
			.then( ( data ) => {
				setAudit( data );
				setLoading( false );
			} )
			.catch( () => setLoading( false ) );
	};

	useEffect( loadAudit, [] );

	const runAudit = () => {
		setRunning( true );
		apiFetch( { path: '/blazeaid/v1/audit/run', method: 'POST' } )
			.then( ( data ) => {
				setAudit( data );
				setRunning( false );
			} )
			.catch( () => setRunning( false ) );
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
		</div>
	);
}
