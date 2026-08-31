import { useState, useEffect, useRef } from '@wordpress/element';
import { Card, CardHeader, CardBody, Button, Spinner } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import CloudConsentCard from '../components/CloudConsentCard';
import RestErrorNotice, { classifyRestError, restErrorMessage } from '../components/restErrors';
import { startPoll, stopReasonToErrorKind } from '../components/polling';

const statusIcon = ( status ) => {
	switch ( status ) {
		case 'pass': return { icon: '\u2713', color: '#00a32a', bg: '#d4edda' };
		case 'warning': return { icon: '\u26A0', color: '#856404', bg: '#fff3cd' };
		case 'fail': return { icon: '\u2717', color: '#721c24', bg: '#f8d7da' };
		case 'pending': return { icon: '\u2026', color: '#2271b1', bg: '#e7f0fa' };
		default: return { icon: '\u2139', color: '#004085', bg: '#cce5ff' };
	}
};

// Rows the forced inline run could not finish within its cloud budget; the
// queued background audit replaces them.
const hasPending = ( audit ) => ( audit?.results || [] ).some( ( r ) => r && r.status === 'pending' );

const verdictColors = ( verdict ) => {
	if ( verdict === 'allowed' ) {
		return { color: '#155724', bg: '#d4edda', border: '#8fd19e' };
	}
	if ( verdict && verdict.startsWith( 'blocked_' ) ) {
		return { color: '#721c24', bg: '#f8d7da', border: '#f1aeb5' };
	}
	if ( verdict === 'challenged' ) {
		return { color: '#856404', bg: '#fff3cd', border: '#ffe08a' };
	}
	return { color: '#50575e', bg: '#f0f0f1', border: '#c3c4c7' };
};

const verdictLabel = ( verdict ) => {
	switch ( verdict ) {
		case 'allowed': return __( 'allowed', 'blaze-ai-discovery-for-woocommerce' );
		case 'blocked_robots': return __( 'blocked by robots.txt', 'blaze-ai-discovery-for-woocommerce' );
		case 'blocked_edge': return __( 'blocked at the edge', 'blaze-ai-discovery-for-woocommerce' );
		case 'challenged': return __( 'challenged', 'blaze-ai-discovery-for-woocommerce' );
		default: return __( 'unknown', 'blaze-ai-discovery-for-woocommerce' );
	}
};

const confidenceLabel = ( confidence ) => {
	switch ( confidence ) {
		case 'high': return __( 'high confidence', 'blaze-ai-discovery-for-woocommerce' );
		case 'medium': return __( 'medium confidence', 'blaze-ai-discovery-for-woocommerce' );
		default: return __( 'low confidence', 'blaze-ai-discovery-for-woocommerce' );
	}
};

// Confidence dot: high = solid, medium = half-filled, low = hollow. CSS only.
const confidenceDotStyle = ( confidence, color ) => {
	const base = {
		display: 'inline-block',
		width: 8,
		height: 8,
		borderRadius: '50%',
		border: `1.5px solid ${ color }`,
		boxSizing: 'border-box',
		flexShrink: 0,
	};
	if ( confidence === 'high' ) {
		return { ...base, background: color };
	}
	if ( confidence === 'medium' ) {
		return { ...base, background: `linear-gradient(90deg, ${ color } 50%, transparent 50%)` };
	}
	return { ...base, background: 'transparent' };
};

function CrawlerAccessDetails( { check, consentGranted } ) {
	const crawlers = check.crawlers || [];
	const fixLinks = check.fix_links || [];
	const probe = check.probe || {};

	let probeNotice = null;
	if ( probe.ran === false ) {
		if ( probe.notice === 'consent_off' ) {
			probeNotice = ! consentGranted ? (
				<a href="#blazeaid-cloud-consent">
					{ __( 'Enable cloud checks to test from outside your network.', 'blaze-ai-discovery-for-woocommerce' ) }
				</a>
			) : (
				__( 'Enable cloud checks to test from outside your network.', 'blaze-ai-discovery-for-woocommerce' )
			);
		} else {
			probeNotice = sprintf(
				/* translators: %s: reason code, e.g. rate_limited */
				__( 'Outside-in probe unavailable (%s); results are based on robots.txt and your server log only.', 'blaze-ai-discovery-for-woocommerce' ),
				probe.notice || 'unavailable'
			);
		}
	}

	return (
		<div style={ { marginTop: 8 } }>
			<div style={ { display: 'flex', flexWrap: 'wrap', gap: 6 } }>
				{ crawlers.map( ( c ) => {
					const colors = verdictColors( c.verdict );
					const title = [
						`${ c.name }: ${ verdictLabel( c.verdict ) } (${ confidenceLabel( c.confidence ) })`,
						c.evidence && c.evidence.length ? c.evidence[ 0 ] : null,
					].filter( Boolean ).join( ' — ' );
					return (
						<span
							key={ c.name }
							title={ title }
							style={ {
								display: 'inline-flex',
								alignItems: 'center',
								gap: 6,
								padding: '2px 8px',
								borderRadius: 12,
								fontSize: 12,
								lineHeight: '18px',
								color: colors.color,
								background: colors.bg,
								border: `1px solid ${ colors.border }`,
								cursor: 'default',
							} }
						>
							<span style={ confidenceDotStyle( c.confidence, colors.color ) } aria-hidden="true" />
							{ c.name }
						</span>
					);
				} ) }
			</div>

			{ probeNotice && (
				<p style={ { margin: '8px 0 0', color: '#555', fontSize: 13 } }>{ probeNotice }</p>
			) }

			{ fixLinks.length > 0 && (
				<ul style={ { margin: '8px 0 0', paddingLeft: 18, fontSize: 13 } }>
					{ fixLinks.map( ( link ) => (
						<li key={ link.layer }>
							<a href={ link.url } target="_blank" rel="noopener noreferrer">{ link.label }</a>
						</li>
					) ) }
				</ul>
			) }

			{ crawlers.length > 0 && (
				<details style={ { marginTop: 8, fontSize: 13 } }>
					<summary style={ { cursor: 'pointer', color: '#2271b1' } }>
						{ __( 'Evidence', 'blaze-ai-discovery-for-woocommerce' ) }
					</summary>
					<dl style={ { margin: '8px 0 0' } }>
						{ crawlers.map( ( c ) => (
							<div key={ c.name } style={ { marginBottom: 6 } }>
								<dt style={ { fontWeight: 600 } }>
									{ c.name }
									{ ' — ' }
									{ verdictLabel( c.verdict ) }
									{ ', ' }
									{ confidenceLabel( c.confidence ) }
								</dt>
								{ ( c.evidence || [] ).map( ( line, i ) => (
									<dd key={ i } style={ { margin: '2px 0 0 12px', color: '#555' } }>{ line }</dd>
								) ) }
							</div>
						) ) }
					</dl>
				</details>
			) }
		</div>
	);
}

const ratingColors = ( rating ) => {
	if ( rating === 'good' ) {
		return { color: '#155724', bg: '#d4edda', border: '#8fd19e' };
	}
	if ( rating === 'poor' ) {
		return { color: '#721c24', bg: '#f8d7da', border: '#f1aeb5' };
	}
	return { color: '#856404', bg: '#fff3cd', border: '#ffe08a' };
};

const ratingLabel = ( rating ) => {
	switch ( rating ) {
		case 'good': return __( 'good', 'blaze-ai-discovery-for-woocommerce' );
		case 'poor': return __( 'poor', 'blaze-ai-discovery-for-woocommerce' );
		default: return __( 'needs improvement', 'blaze-ai-discovery-for-woocommerce' );
	}
};

// One chip per Core Web Vitals metric (p75 of real Chrome users on mobile).
function CoreWebVitalsChips( { cwv } ) {
	const metrics = Object.values( cwv?.metrics || {} ).filter( ( m ) => m && m.label );
	if ( ! metrics.length ) {
		return null;
	}
	return (
		<div style={ { display: 'flex', flexWrap: 'wrap', gap: 6, marginTop: 8 } }>
			{ metrics.map( ( m ) => {
				const colors = ratingColors( m.rating );
				return (
					<span
						key={ m.label }
						title={ `${ m.label }: ${ ratingLabel( m.rating ) }` }
						style={ {
							display: 'inline-flex',
							alignItems: 'center',
							gap: 4,
							padding: '2px 8px',
							borderRadius: 12,
							fontSize: 12,
							lineHeight: '18px',
							color: colors.color,
							background: colors.bg,
							border: `1px solid ${ colors.border }`,
							cursor: 'default',
						} }
					>
						<strong>{ m.label }</strong>
						{ m.display }
					</span>
				);
			} ) }
		</div>
	);
}

export default function Audit() {
	const [ audit, setAudit ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	const [ running, setRunning ] = useState( false );
	const [ runNotice, setRunNotice ] = useState( null );
	const [ consent, setConsent ] = useState( null );
	// 401/403, non-JSON or no response from the REST API: shown as such
	// rather than as "no audit yet".
	const [ restError, setRestError ] = useState( null );
	const pollStop = useRef( null );

	const noteRestError = ( errOrKind ) => {
		const kind = typeof errOrKind === 'string' ? errOrKind : classifyRestError( errOrKind );
		if ( restErrorMessage( kind ) ) {
			setRestError( kind );
		}
		return kind;
	};

	const stopPolling = () => {
		if ( pollStop.current ) {
			pollStop.current();
			pollStop.current = null;
		}
	};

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
			.catch( ( err ) => {
				// 404 = no audit has run yet; anything else is worth a notice.
				noteRestError( err );
				setLoading( false );
			} );
	};

	useEffect( () => {
		loadAudit();
		loadConsent();
		return stopPolling;
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps

	// POST /audit/run answers 202 { queued: true } when the run is handed to
	// Action Scheduler; poll GET /audit every 3 s for 90 s, then every 30 s
	// (20 min cap) until run_at moves past the previous audit and no row is
	// still pending. A 200 (no scheduler, or a forced run) carries the results.
	const POLL_INTERVAL_MS = 3000;
	const POLL_SLOW_AFTER_MS = 90000;
	const POLL_SLOW_INTERVAL_MS = 30000;

	const pollForNewAudit = ( previousRunAt ) => {
		stopPolling();
		pollStop.current = startPoll( {
			request: () => apiFetch( { path: '/blazeaid/v1/audit' } ),
			onData: ( data ) => {
				if ( data && data.run_at && data.run_at !== previousRunAt ) {
					setAudit( data );
				}
			},
			isDone: ( data ) => !! ( data && data.run_at && data.run_at !== previousRunAt && ! hasPending( data ) ),
			intervalMs: POLL_INTERVAL_MS,
			slowAfterMs: POLL_SLOW_AFTER_MS,
			slowIntervalMs: POLL_SLOW_INTERVAL_MS,
			onSlow: () => setRunNotice( __( 'Still running — this page keeps checking for up to 20 minutes.', 'blaze-ai-discovery-for-woocommerce' ) ),
			onStop: ( reason ) => {
				pollStop.current = null;
				setRunning( false );
				const kind = stopReasonToErrorKind( reason );
				if ( kind ) {
					noteRestError( kind );
					setRunNotice( null );
				} else if ( reason === 'timeout' ) {
					setRunNotice( __( 'Still running — check back shortly.', 'blaze-ai-discovery-for-woocommerce' ) );
				} else {
					setRunNotice( null );
				}
			},
		} );
	};

	const runAudit = () => {
		setRunning( true );
		setRunNotice( null );
		const previousRunAt = audit?.run_at || null;
		apiFetch( { path: '/blazeaid/v1/audit/run', method: 'POST' } )
			.then( ( data ) => {
				if ( data && data.queued ) {
					pollForNewAudit( previousRunAt );
					return;
				}
				setAudit( data );
				setRunning( false );
				if ( hasPending( data ) ) {
					// Cloud rows did not fit the request budget; the queued
					// background audit fills them in.
					setRunNotice( __( 'Cloud checks are still running in the background — the rows marked pending will update.', 'blaze-ai-discovery-for-woocommerce' ) );
					pollForNewAudit( data.run_at || previousRunAt );
				}
			} )
			.catch( ( err ) => {
				setRunning( false );
				const kind = noteRestError( err );
				if ( ! restErrorMessage( kind ) ) {
					setRunNotice( __( 'Could not start the audit. Please try again.', 'blaze-ai-discovery-for-woocommerce' ) );
				}
			} );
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

	const consentCard = <CloudConsentCard consent={ consent } onToggle={ setCloud } busy={ running } style={ { marginTop: 16 } } />;

	return (
		<div style={ { maxWidth: 900, margin: '20px auto' } }>
			<div style={ { display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 20 } }>
				<h1>{ __( 'Store Readiness Audit', 'blaze-ai-discovery-for-woocommerce' ) }</h1>
				<Button variant="primary" onClick={ runAudit } disabled={ running }>
					{ running ? __( 'Running…', 'blaze-ai-discovery-for-woocommerce' ) : __( 'Re-run Audit', 'blaze-ai-discovery-for-woocommerce' ) }
				</Button>
			</div>

			{ restError && <RestErrorNotice kind={ restError } /> }

			{ audit?.run_at && (
				<p style={ { color: '#757575', marginBottom: 16 } }>
					{ __( 'Last run:', 'blaze-ai-discovery-for-woocommerce' ) } { audit.run_at }
				</p>
			) }

			{ ( running || runNotice ) && (
				<div style={ { display: 'grid', gap: 12, marginBottom: 16 } }>
					{ running && (
						<p style={ { color: '#757575', margin: 0 } }>
							{ __( 'Running… this can take up to a minute while the store is checked from outside your network.', 'blaze-ai-discovery-for-woocommerce' ) }
						</p>
					) }
					{ runNotice && (
						<p style={ { color: '#856404', margin: 0 } }>{ runNotice }</p>
					) }
				</div>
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
										<div style={ { minWidth: 0, flex: 1 } }>
											<strong>{ check.check }</strong>
											<p style={ { margin: '4px 0 0', color: '#555', fontSize: 13 } }>
												{ check.message }
												{ check.link && ! Array.isArray( check.crawlers ) && (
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
											{ Array.isArray( check.crawlers ) && (
												<CrawlerAccessDetails check={ check } consentGranted={ !! consent?.granted } />
											) }
											{ check.cwv && <CoreWebVitalsChips cwv={ check.cwv } /> }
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
