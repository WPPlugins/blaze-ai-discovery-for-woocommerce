import { useState, useEffect, useRef } from '@wordpress/element';
import { Card, CardHeader, CardBody, Spinner, SelectControl, Button, Notice } from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import CloudChecksModal from '../components/CloudChecksModal';
import CloudConsentCard from '../components/CloudConsentCard';
import JobsHealthNotice, { fetchJobsHealth } from '../components/JobsHealthNotice';
import RestErrorNotice, { classifyRestError, restErrorMessage } from '../components/restErrors';
import { startPoll, stopReasonToErrorKind } from '../components/polling';

// First-run polling: GET /audit every 5 s for 3 min, then every 30 s up to
// 20 min (a queue that only moves on visits can take that long).
const AUDIT_POLL_MS = 5000;
const AUDIT_POLL_LIMIT_MS = 180000;
const AUDIT_SLOW_POLL_MS = 30000;
const AUDIT_POLL_MAX_MS = 20 * 60 * 1000;
// Ask GET /jobs/health once the first-run card has been showing this long.
const JOBS_HEALTH_CHECK_MS = 60000;

const pluginVersion = () => window.blazeaid?.version || '';

const issueCount = ( audit ) =>
	( audit?.results || [] ).filter( ( r ) => r.status === 'fail' || r.status === 'warning' ).length;

const recordOnboarding = ( event ) =>
	apiFetch( { path: '/blazeaid/v1/onboarding', method: 'POST', data: { event } } );

// The crawler-access audit row, if the latest audit has one.
const crawlerAccessResult = ( audit ) =>
	( audit?.results || [] ).find( ( r ) => Array.isArray( r.crawlers ) ) || null;

const probeRan = ( audit ) => crawlerAccessResult( audit )?.probe?.ran === true;

// Rows the forced inline run could not finish within its cloud budget; the
// queued background audit replaces them (F-011).
const pendingRows = ( audit ) => ( audit?.results || [] ).filter( ( r ) => r && r.status === 'pending' );
const auditHasPending = ( audit ) => pendingRows( audit ).length > 0;

const blockedRetrievalCrawlers = ( result ) =>
	( result?.crawlers || [] ).filter(
		( c ) => c.class === 'retrieval' && typeof c.verdict === 'string' && c.verdict.startsWith( 'blocked_' )
	);

// Higher wins when choosing which blocked crawler's layer the alert links to.
const VERDICT_SEVERITY = { blocked_edge: 3, blocked_robots: 2, challenged: 1 };

// The fix link for the most severe blocked crawler's layer; the first link
// only when no entry matches that layer.
const fixLinkFor = ( result, blocked ) => {
	const links = result?.fix_links || [];
	const worst = blocked.reduce(
		( top, c ) => ( ! top || ( VERDICT_SEVERITY[ c.verdict ] || 0 ) > ( VERDICT_SEVERITY[ top.verdict ] || 0 ) ? c : top ),
		null
	);
	const match = worst && worst.layer ? links.find( ( l ) => l.layer === worst.layer ) : null;
	return match || links[ 0 ] || null;
};

function CrawlerBlockedAlert( { result } ) {
	const blocked = blockedRetrievalCrawlers( result );
	if ( ! blocked.length ) {
		return null;
	}
	const fix = fixLinkFor( result, blocked );
	const names = blocked.map( ( c ) => c.name ).join( ', ' );
	const sentence = blocked.length === 1
		? sprintf(
			/* translators: %s: crawler name */
			__( '%s is blocked, so the AI assistant behind it cannot read your product pages when a shopper asks about them.', 'blaze-ai-discovery-for-woocommerce' ),
			names
		)
		: sprintf(
			/* translators: %s: comma-separated list of crawler names */
			__( '%s are blocked, so the AI assistants behind them cannot read your product pages when a shopper asks about them.', 'blaze-ai-discovery-for-woocommerce' ),
			names
		);

	return (
		<Card style={ { marginBottom: 16, borderLeft: '4px solid #d63638' } }>
			<CardBody style={ { display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 16, flexWrap: 'wrap' } }>
				<div style={ { minWidth: 0, flex: 1 } }>
					<p style={ { margin: 0, fontWeight: 600, fontSize: 15 } }>
						{ __( "AI shopping assistants can't reach your store", 'blaze-ai-discovery-for-woocommerce' ) }
					</p>
					<p style={ { margin: '4px 0 0', color: '#555', fontSize: 13 } }>{ sentence }</p>
				</div>
				<div style={ { display: 'flex', alignItems: 'center', gap: 12, flexShrink: 0 } }>
					{ fix && (
						<Button variant="primary" href={ fix.url } target="_blank" rel="noopener noreferrer">
							{ fix.label }
						</Button>
					) }
					<a href="admin.php?page=blazeaid-audit">{ __( 'View audit', 'blaze-ai-discovery-for-woocommerce' ) }</a>
				</div>
			</CardBody>
		</Card>
	);
}

function FirstRunCard( { slow, running, error, onRunNow } ) {
	return (
		<Card style={ { marginBottom: 16 } }>
			<CardBody style={ { display: 'flex', alignItems: 'center', gap: 16, flexWrap: 'wrap' } }>
				{ ( ! slow || running ) && <Spinner style={ { margin: 0 } } /> }
				<div style={ { minWidth: 0, flex: 1 } }>
					<p style={ { margin: 0, fontWeight: 600, fontSize: 15 } }>
						{ slow
							? __( 'Still queued — your site\'s background jobs haven\'t run it yet.', 'blaze-ai-discovery-for-woocommerce' )
							: __( 'Your first store audit is running — results in about a minute.', 'blaze-ai-discovery-for-woocommerce' ) }
					</p>
					{ slow && (
						<p style={ { margin: '4px 0 0', color: '#555', fontSize: 13 } }>
							{ error
								? __( 'The audit could not run on this request. Try again, or check the notice above.', 'blaze-ai-discovery-for-woocommerce' )
								: __( 'You can run it on this page load instead — it takes up to a minute.', 'blaze-ai-discovery-for-woocommerce' ) }
						</p>
					) }
				</div>
				{ slow && (
					<Button variant="primary" onClick={ onRunNow } isBusy={ running } disabled={ running }>
						{ __( 'Run audit now', 'blaze-ai-discovery-for-woocommerce' ) }
					</Button>
				) }
			</CardBody>
		</Card>
	);
}

function ProbeProgressCard( { done } ) {
	return (
		<Card style={ { marginBottom: 16, borderLeft: done ? '4px solid #00a32a' : '4px solid #2271b1' } }>
			<CardBody style={ { display: 'flex', alignItems: 'center', gap: 16, flexWrap: 'wrap' } }>
				{ ! done && <Spinner style={ { margin: 0 } } /> }
				<div style={ { minWidth: 0, flex: 1 } }>
					<p style={ { margin: 0, fontWeight: 600, fontSize: 15 } }>
						{ done
							? __( 'Cloud checks are on — your store was checked from outside your network.', 'blaze-ai-discovery-for-woocommerce' )
							: __( 'Checking your store from outside your network…', 'blaze-ai-discovery-for-woocommerce' ) }
					</p>
				</div>
				<a href="admin.php?page=blazeaid-audit">{ __( 'See crawler results', 'blaze-ai-discovery-for-woocommerce' ) }</a>
			</CardBody>
		</Card>
	);
}

// The first stat block of the `mentions` section of a ready visibility payload.
const mentionsStat = ( visibility ) => {
	if ( ! visibility || visibility.state !== 'ready' ) {
		return null;
	}
	const section = ( visibility.payload?.sections || [] ).find( ( s ) => s && s.id === 'mentions' );
	return ( section?.blocks || [] ).find( ( b ) => b && b.type === 'stat' ) || null;
};

// The service sends a "No AI mentions of <domain> were recorded …" notice
// (and zero-valued stats) when it found nothing; the plugin's own error
// payloads carry a `code`. Neither is a real zero.
// Display names for the platform keys the tracker records.
const PLATFORM_LABELS = {
	chatgpt: 'ChatGPT',
	openai: 'ChatGPT',
	perplexity: 'Perplexity',
	copilot: 'Microsoft Copilot',
	bing: 'Microsoft Copilot',
	gemini: 'Google Gemini',
	google_ai: 'Google AI Mode',
	claude: 'Claude',
	grok: 'Grok',
	mistral: 'Mistral',
	meta: 'Meta AI',
};
const platformLabel = ( key ) => PLATFORM_LABELS[ String( key ).toLowerCase() ] || String( key ).replace( /_/g, ' ' ).replace( /\b\w/g, ( c ) => c.toUpperCase() );

const NO_DATA_RE = /^no ai mentions/i;
const hasNoDataNotice = ( visibility ) =>
	( visibility?.payload?.notices || [] ).some(
		( n ) => n && ( n.code || NO_DATA_RE.test( typeof n.text === 'string' ? n.text : '' ) )
	);

const mentionsCount = ( visibility ) => {
	const stat = mentionsStat( visibility );
	if ( ! stat || typeof stat.value !== 'number' || ! Number.isFinite( stat.value ) || hasNoDataNotice( visibility ) ) {
		return null;
	}
	return stat.value;
};

// The install date localised by AdminModule (UTC MySQL datetime), or null
// until it has been recorded.
const installedAtDate = () => {
	const raw = window.blazeaid?.installedAt;
	if ( typeof raw !== 'string' || ! raw ) {
		return null;
	}
	const date = new Date( raw.replace( ' ', 'T' ) + 'Z' );
	return Number.isNaN( date.getTime() ) ? null : date;
};

const formatDate = ( date, withYear ) =>
	new Intl.DateTimeFormat( undefined, { day: 'numeric', month: 'short', ...( withYear ? { year: 'numeric' } : {} ) } ).format( date );

const daysSince = ( date ) => Math.max( 0, Math.floor( ( Date.now() - date.getTime() ) / 86400000 ) );

function Bubble( { bg, color, fontSize, children } ) {
	return (
		<div style={ {
			fontSize,
			fontWeight: 'bold',
			width: 56,
			height: 56,
			borderRadius: '50%',
			display: 'flex',
			alignItems: 'center',
			justifyContent: 'center',
			background: bg,
			color,
			flexShrink: 0,
		} }>
			{ children }
		</div>
	);
}

function SummaryCard( { icon, title, body, href, linkLabel } ) {
	return (
		<Card>
			<CardBody style={ { padding: 20, display: 'flex', alignItems: 'center', gap: 16 } }>
				{ icon }
				<div style={ { minWidth: 0 } }>
					<p style={ { margin: 0, fontWeight: 600 } }>{ title }</p>
					<p style={ { margin: '4px 0 0', color: '#757575', fontSize: 13 } }>{ body }</p>
					<p style={ { margin: '4px 0 0', fontSize: 13 } }>
						<a href={ href }>{ linkLabel }</a>
					</p>
				</div>
			</CardBody>
		</Card>
	);
}

function AuditCard( { audit } ) {
	const results = Array.isArray( audit?.results ) ? audit.results : null;
	let icon;
	let body;
	if ( results ) {
		const fails = results.filter( ( c ) => c && c.status === 'fail' ).length;
		const warnings = results.filter( ( c ) => c && c.status === 'warning' ).length;
		const issues = fails + warnings;
		const pending = results.filter( ( c ) => c && c.status === 'pending' ).length;
		const bg = fails > 0 ? '#f8d7da' : warnings > 0 ? '#fff3cd' : '#d4edda';
		const color = fails > 0 ? '#721c24' : warnings > 0 ? '#856404' : '#155724';
		icon = <Bubble bg={ bg } color={ color } fontSize={ 24 }>{ fails > 0 ? '✗' : warnings > 0 ? '⚠' : '✓' }</Bubble>;
		body = issues > 0
			? sprintf(
				/* translators: 1: number of failed or warning audit rows, 2: total number of audit rows */
				_n( '%1$d issue across %2$d checks', '%1$d issues across %2$d checks', issues, 'blaze-ai-discovery-for-woocommerce' ),
				issues,
				results.length
			)
			: sprintf(
				/* translators: %d: total number of audit rows */
				__( 'All %d checks passed', 'blaze-ai-discovery-for-woocommerce' ),
				results.length
			);
		if ( pending > 0 ) {
			body += ' · ' + sprintf(
				/* translators: %d: number of audit rows whose cloud check is still running */
				_n( '%d cloud check still running', '%d cloud checks still running', pending, 'blaze-ai-discovery-for-woocommerce' ),
				pending
			);
		}
	} else {
		icon = <Bubble bg="#f0f0f0" color="#757575" fontSize={ 24 }>?</Bubble>;
		body = __( 'No audit result yet', 'blaze-ai-discovery-for-woocommerce' );
	}
	return (
		<SummaryCard
			icon={ icon }
			title={ __( 'Store audit', 'blaze-ai-discovery-for-woocommerce' ) }
			body={ body }
			href="admin.php?page=blazeaid-audit"
			linkLabel={ __( 'Open Store Audit', 'blaze-ai-discovery-for-woocommerce' ) }
		/>
	);
}

function ReadinessCard( { storeScore } ) {
	const scored = typeof storeScore?.average === 'number' && Number.isFinite( storeScore.average );
	const average = scored ? storeScore.average : 0;
	let bg = '#f0f0f0';
	let color = '#757575';
	if ( scored ) {
		bg = average >= 70 ? '#d4edda' : average >= 40 ? '#fff3cd' : '#f8d7da';
		color = average >= 70 ? '#155724' : average >= 40 ? '#856404' : '#721c24';
	}
	return (
		<SummaryCard
			icon={ <Bubble bg={ bg } color={ color } fontSize={ 32 }>{ scored ? Math.round( average ) : '—' }</Bubble> }
			title={ __( 'Product AI readiness', 'blaze-ai-discovery-for-woocommerce' ) }
			body={ storeScore
				? sprintf(
					/* translators: 1: number of scored products, 2: total number of products */
					__( '%1$s / %2$s products scored', 'blaze-ai-discovery-for-woocommerce' ),
					storeScore.scored_products ?? 0,
					storeScore.total_products ?? 0
				)
				: __( 'Not yet scored', 'blaze-ai-discovery-for-woocommerce' ) }
			href="admin.php?page=blazeaid-products"
			linkLabel={ __( 'See products', 'blaze-ai-discovery-for-woocommerce' ) }
		/>
	);
}

function VisibilityCard( { visibility, consentGranted } ) {
	const count = mentionsCount( visibility );
	const hasCount = count !== null;
	const periodLabel = visibility?.payload?.period?.label;
	let body;
	if ( hasCount ) {
		body = periodLabel
			? sprintf(
				/* translators: %s: reporting window from the service, e.g. "30 days to 28 Aug 2026" */
				__( 'mentions, %s', 'blaze-ai-discovery-for-woocommerce' ),
				periodLabel
			)
			: __( 'mentions', 'blaze-ai-discovery-for-woocommerce' );
	} else if ( ! consentGranted ) {
		body = (
			<a href="#blazeaid-cloud-consent">
				{ __( 'Turn on cloud checks', 'blaze-ai-discovery-for-woocommerce' ) }
			</a>
		);
	} else if ( visibility?.state === 'pending' ) {
		body = __( 'fetching your first report…', 'blaze-ai-discovery-for-woocommerce' );
	} else {
		body = __( 'no data yet', 'blaze-ai-discovery-for-woocommerce' );
	}
	return (
		<SummaryCard
			icon={
				<Bubble bg={ hasCount ? '#e7f0fa' : '#f0f0f0' } color={ hasCount ? '#2271b1' : '#757575' } fontSize={ 22 }>
					{ hasCount ? new Intl.NumberFormat().format( count ) : '—' }
				</Bubble>
			}
			title={ __( 'AI Visibility', 'blaze-ai-discovery-for-woocommerce' ) }
			body={ body }
			href="admin.php?page=blazeaid-visibility"
			linkLabel={ __( 'Open AI Visibility', 'blaze-ai-discovery-for-woocommerce' ) }
		/>
	);
}

function Metric( { value, label } ) {
	return (
		<div>
			<h2 style={ { fontSize: 36, margin: '0 0 4px' } }>{ value }</h2>
			<p style={ { color: '#757575', margin: 0, fontSize: 14 } }>{ label }</p>
		</div>
	);
}

export default function Dashboard() {
	const [ summary, setSummary ] = useState( null );
	const [ products, setProducts ] = useState( [] );
	const [ trend, setTrend ] = useState( [] );
	const [ audit, setAudit ] = useState( null );
	const [ storeScore, setStoreScore ] = useState( null );
	const [ visibility, setVisibility ] = useState( null );
	const [ days, setDays ] = useState( '30' );
	const [ loading, setLoading ] = useState( true );

	// Onboarding: consent + state are localised by AdminModule so the modal
	// decision needs no extra request; both are refreshed from REST responses.
	const [ consent, setConsent ] = useState( window.blazeaid?.consent || null );
	const [ onboarding, setOnboarding ] = useState( window.blazeaid?.onboarding || {} );
	const [ modalOpen, setModalOpen ] = useState( false );
	const [ modalBusy, setModalBusy ] = useState( false );
	const [ consentBusy, setConsentBusy ] = useState( false );
	const [ firstRunSlow, setFirstRunSlow ] = useState( false );
	const [ runningNow, setRunningNow ] = useState( false );
	const [ runNowError, setRunNowError ] = useState( false );
	const [ jobsHealth, setJobsHealth ] = useState( null );
	const [ probeState, setProbeState ] = useState( null ); // null | 'waiting' | 'done'
	const [ reminderOpen, setReminderOpen ] = useState( false );
	// A REST failure that is not "nothing yet": 401/403 (session expired or a
	// security plugin), non-JSON, or no response. Shown instead of the
	// "background jobs haven't run" copy, which used to swallow all of them.
	const [ restError, setRestError ] = useState( null );

	// One live audit poll at a time; stop() cancels the previous one (and all on unmount).
	const pollStop = useRef( null );
	const firstRunStarted = useRef( false );
	const modalOffered = useRef( false );
	const reminderRecorded = useRef( false );
	const dismissedWithAudit = useRef( false );
	const stopAuditPoll = () => {
		if ( pollStop.current ) {
			pollStop.current();
			pollStop.current = null;
		}
	};
	useEffect( () => stopAuditPoll, [] );

	const noteRestError = ( errOrKind ) => {
		const kind = typeof errOrKind === 'string' ? errOrKind : classifyRestError( errOrKind );
		if ( restErrorMessage( kind ) ) {
			setRestError( kind );
		}
		return kind;
	};

	// Polls GET /audit until done(data) is true: every 5 s for 3 min, then
	// (after calling onSlow once) every 30 s until 20 min have passed. Stops
	// early on a 401/403 or three unexpected responses and says so.
	const pollAudit = ( done, onSlow ) => {
		stopAuditPoll();
		pollStop.current = startPoll( {
			request: () => apiFetch( { path: '/blazeaid/v1/audit' } ),
			onData: ( data ) => {
				if ( data && data.run_at ) {
					setAudit( data );
				}
			},
			isDone: ( data ) => !! ( data && data.run_at && done( data ) ),
			intervalMs: AUDIT_POLL_MS,
			slowAfterMs: AUDIT_POLL_LIMIT_MS,
			slowIntervalMs: AUDIT_SLOW_POLL_MS,
			onSlow,
			maxMs: AUDIT_POLL_MAX_MS,
			onStop: ( reason ) => {
				pollStop.current = null;
				const kind = stopReasonToErrorKind( reason );
				if ( kind ) {
					noteRestError( kind );
				}
			},
		} );
	};

	const refreshJobsHealth = () => fetchJobsHealth().then( ( h ) => {
		if ( h ) {
			setJobsHealth( h );
		}
		return h;
	} );

	useEffect( () => {
		setLoading( true );
		Promise.all( [
			apiFetch( { path: `/blazeaid/v1/attribution/summary?days=${ days }` } ),
			apiFetch( { path: `/blazeaid/v1/attribution/products?days=${ days }` } ),
			apiFetch( { path: `/blazeaid/v1/attribution/trend?days=${ days }` } ),
			apiFetch( { path: '/blazeaid/v1/audit' } ).catch( () => null ),
			apiFetch( { path: '/blazeaid/v1/scores/summary' } ).catch( () => null ),
			apiFetch( { path: '/blazeaid/v1/visibility' } ).catch( () => null ),
			fetchJobsHealth(),
		] ).then( ( [ s, p, t, a, sc, v, h ] ) => {
			setSummary( s );
			setProducts( p );
			setTrend( t );
			setAudit( a );
			setStoreScore( sc );
			setVisibility( v );
			if ( h ) {
				setJobsHealth( h );
			}
			setLoading( false );
		} ).catch( ( err ) => {
			noteRestError( err );
			setLoading( false );
		} );
	}, [ days ] ); // eslint-disable-line react-hooks/exhaustive-deps

	// Cloud results arrive in the background: while the visibility report is
	// pending, consent is on but the crawler probe has not run yet, or the
	// forced inline audit left rows pending, poll until they land (5 s for
	// 3 min, then 30 s, 20 min cap) instead of waiting for a reload. The
	// effect depends on the pending *booleans*, not the audit object, so a
	// poll that stores a fresh audit does not restart the clock (adm-F12).
	const consentOn = consent ? !! consent.granted : false;
	const crawlerRow = crawlerAccessResult( audit );
	const probePending = !! ( consentOn && crawlerRow && crawlerRow.probe && crawlerRow.probe.ran === false && crawlerRow.probe.notice === 'consent_off' );
	const rowsPending = auditHasPending( audit );
	const visibilityPending = visibility?.state === 'pending' || ( consentOn && visibility?.state === 'consent_off' );
	useEffect( () => {
		if ( loading || ( ! probePending && ! visibilityPending && ! rowsPending ) ) {
			return undefined;
		}
		const wantVisibility = visibilityPending;
		const wantAudit = probePending || rowsPending;
		const stillPending = ( [ v, a ] ) => {
			const stillVisibility = wantVisibility ? !! ( v && v.state === 'pending' ) : false;
			const row = wantAudit ? crawlerAccessResult( a ) : null;
			const stillProbe = wantAudit ? !! ( row && row.probe && row.probe.ran === false ) : false;
			const stillRows = wantAudit ? auditHasPending( a ) : false;
			return stillVisibility || stillProbe || stillRows;
		};
		return startPoll( {
			request: () => Promise.all( [
				wantVisibility ? apiFetch( { path: '/blazeaid/v1/visibility' } ) : Promise.resolve( undefined ),
				wantAudit ? apiFetch( { path: '/blazeaid/v1/audit' } ) : Promise.resolve( undefined ),
			] ),
			onData: ( [ v, a ] ) => {
				if ( v ) {
					setVisibility( v );
				}
				if ( a && a.run_at ) {
					setAudit( a );
				}
			},
			isDone: ( pair ) => ! stillPending( pair ),
			intervalMs: AUDIT_POLL_MS,
			slowAfterMs: AUDIT_POLL_LIMIT_MS,
			slowIntervalMs: AUDIT_SLOW_POLL_MS,
			maxMs: AUDIT_POLL_MAX_MS,
			onStop: ( reason ) => {
				const kind = stopReasonToErrorKind( reason );
				if ( kind ) {
					noteRestError( kind );
				}
			},
		} );
	}, [ loading, visibilityPending, probePending, rowsPending ] ); // eslint-disable-line react-hooks/exhaustive-deps

	// First run: no audit yet, so the activation audit is still queued. Poll
	// until one lands; after 3 min say it is still queued and offer to run it
	// on the request thread (polling continues, slower, up to 20 min).
	useEffect( () => {
		if ( loading || audit || restError || firstRunStarted.current ) {
			return;
		}
		firstRunStarted.current = true;
		pollAudit( ( d ) => !! d.run_at, () => {
			setFirstRunSlow( true );
			refreshJobsHealth();
		} );
	}, [ loading, audit, restError ] ); // eslint-disable-line react-hooks/exhaustive-deps

	// While the first-run card is up, ask once (at 60 s) whether the queue is
	// moving, so the background-jobs notice appears without a reload.
	useEffect( () => {
		if ( loading || audit || restError ) {
			return undefined;
		}
		const timer = setTimeout( refreshJobsHealth, JOBS_HEALTH_CHECK_MS );
		return () => clearTimeout( timer );
	}, [ loading, audit, restError ] ); // eslint-disable-line react-hooks/exhaustive-deps

	// The cloud-checks offer: once per plugin version while consent is off.
	useEffect( () => {
		if ( loading || ! consent || consent.granted ) {
			return;
		}
		// Offer at most once per page view, even if `loading` flips again
		// (date-range changes) before the onboarding POST has updated state.
		if ( ! modalOffered.current && onboarding.modal_shown_version !== pluginVersion() ) {
			modalOffered.current = true;
			setModalOpen( true );
		}
	}, [ loading ] ); // eslint-disable-line react-hooks/exhaustive-deps

	// One-time reminder once the first audit result exists after "Not now".
	// Not in the same page view as the dismissal when an audit already existed.
	useEffect( () => {
		if ( loading || modalOpen || ! audit || ! consent || consent.granted ) {
			return;
		}
		if ( ! onboarding.dismissed_at || onboarding.reminder_shown || reminderRecorded.current || dismissedWithAudit.current ) {
			return;
		}
		reminderRecorded.current = true;
		setReminderOpen( true );
		recordOnboarding( 'reminder_shown' ).then( setOnboarding ).catch( () => {} );
	}, [ loading, modalOpen, audit, consent, onboarding ] );

	// Run the audit on this request (force) and show the result at once.
	// A run that fails (timeout, 5xx) restarts the first-run poll: the
	// queued copy may still land, or the owner can click again. A 401/403
	// or a non-JSON answer is reported as such instead.
	const runAuditNow = () => {
		setRunningNow( true );
		setRunNowError( false );
		stopAuditPoll(); // the result arrives here.
		const failed = ( err ) => {
			setRunNowError( true );
			const kind = err ? noteRestError( err ) : null;
			if ( kind === 'auth' || kind === 'html' ) {
				return false;
			}
			setFirstRunSlow( true );
			if ( ! audit ) {
				pollAudit( ( d ) => !! d.run_at, () => setFirstRunSlow( true ) );
			}
			return false;
		};
		return apiFetch( { path: '/blazeaid/v1/audit/run', method: 'POST', data: { force: true } } )
			.then( ( data ) => {
				if ( data && data.results ) {
					setAudit( data );
					refreshJobsHealth();
					return true;
				}
				return failed( null );
			} )
			.catch( failed )
			.finally( () => setRunningNow( false ) );
	};

	// After the queue was processed on demand: pick up whatever it produced.
	const afterJobsRan = () => {
		Promise.all( [
			apiFetch( { path: '/blazeaid/v1/audit' } ).catch( () => null ),
			apiFetch( { path: '/blazeaid/v1/scores/summary' } ).catch( () => null ),
			apiFetch( { path: '/blazeaid/v1/visibility' } ).catch( () => null ),
			fetchJobsHealth(),
		] ).then( ( [ a, sc, v, h ] ) => {
			if ( a && a.run_at ) {
				setAudit( a );
			}
			if ( sc ) {
				setStoreScore( sc );
			}
			if ( v ) {
				setVisibility( v );
			}
			if ( h ) {
				setJobsHealth( h );
			}
		} );
	};

	// Grant consent, then run an audit so the outside-in probe has a result to show.
	const grantConsent = () => {
		setConsentBusy( true );
		return apiFetch( { path: '/blazeaid/v1/cloud/consent', method: 'POST', data: { granted: true } } )
			.then( ( s ) => {
				setConsent( s );
				setReminderOpen( false );
				setProbeState( 'waiting' );
				return apiFetch( { path: '/blazeaid/v1/audit/run', method: 'POST' } ).catch( () => null );
			} )
			.then( ( data ) => {
				if ( data && data.results ) {
					setAudit( data );
					setProbeState( 'done' );
					return;
				}
				pollAudit( ( d ) => {
					if ( probeRan( d ) ) {
						setProbeState( 'done' );
						return true;
					}
					return false;
				}, () => setProbeState( 'done' ) );
			} )
			.finally( () => setConsentBusy( false ) );
	};

	const revokeConsent = () => {
		setConsentBusy( true );
		return apiFetch( { path: '/blazeaid/v1/cloud/consent', method: 'POST', data: { granted: false } } )
			.then( ( s ) => {
				setConsent( s );
				setProbeState( null );
			} )
			.catch( () => {} )
			.finally( () => setConsentBusy( false ) );
	};

	const onModalEnable = () => {
		setModalBusy( true );
		grantConsent()
			.then( () => recordOnboarding( 'modal_shown' ) )
			.then( setOnboarding )
			.catch( () => {} )
			.finally( () => {
				setModalBusy( false );
				setModalOpen( false );
			} );
	};

	const onModalDismiss = () => {
		dismissedWithAudit.current = !! audit;
		setModalOpen( false );
		recordOnboarding( 'dismissed' ).then( setOnboarding ).catch( () => {} );
	};

	if ( loading ) {
		return (
			<div style={ { padding: '40px', textAlign: 'center' } }>
				<Spinner />
				<p>{ __( 'Loading AI traffic data…', 'blaze-ai-discovery-for-woocommerce' ) }</p>
			</div>
		);
	}

	const installedAt = installedAtDate();
	const dayCount = parseInt( days, 10 ) || 30;
	const trackedDays = installedAt ? daysSince( installedAt ) : null;
	const periodLabel = installedAt && dayCount > trackedDays
		? sprintf(
			/* translators: 1: number of days in the selected period, 2: install date, e.g. "30 Aug" */
			__( 'Last %1$d days (tracking since %2$s)', 'blaze-ai-discovery-for-woocommerce' ),
			dayCount,
			formatDate( installedAt, false )
		)
		: sprintf(
			/* translators: %d: number of days in the selected period */
			__( 'Last %d days', 'blaze-ai-discovery-for-woocommerce' ),
			dayCount
		);
	const trackingSince = installedAt
		? sprintf(
			/* translators: %s: date tracking started, e.g. "30 Aug 2026" */
			__( 'Tracking since %s — the plugin cannot see visits from before it was installed.', 'blaze-ai-discovery-for-woocommerce' ),
			formatDate( installedAt, true )
		)
		: __( 'The plugin cannot see visits from before it was installed.', 'blaze-ai-discovery-for-woocommerce' );

	const totalVisits = typeof summary?.total_visits === 'number' ? summary.total_visits : 0;
	const platforms = Array.isArray( summary?.platforms ) ? summary.platforms.filter( ( p ) => p && p.platform ) : [];
	const topProducts = Array.isArray( products ) ? products.filter( ( p ) => p && p.product_id ) : [];
	const breakdownCount = ( platforms.length ? 1 : 0 ) + ( topProducts.length ? 1 : 0 );

	return (
		<div className="blazeaid-dashboard" style={ { maxWidth: 1200, margin: '20px auto' } }>
			<h1 style={ { marginBottom: 20 } }>{ __( 'AI Discovery Dashboard', 'blaze-ai-discovery-for-woocommerce' ) }</h1>

			{ modalOpen && (
				<CloudChecksModal onEnable={ onModalEnable } onDismiss={ onModalDismiss } busy={ modalBusy } />
			) }

			{ reminderOpen && (
				<div style={ { display: 'grid', gap: 12, marginBottom: 16 } }>
					<Notice status="info" onRemove={ () => setReminderOpen( false ) } className="blazeaid-onboarding-reminder">
						<div style={ { display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap' } }>
							<span style={ { flex: 1, minWidth: 0 } }>
								{ sprintf(
									/* translators: %d: number of failed or warning audit rows */
									_n(
										'Your local audit found %d issue. Turn on cloud checks to test your store from outside your network and see your AI Visibility report.',
										'Your local audit found %d issues. Turn on cloud checks to test your store from outside your network and see your AI Visibility report.',
										issueCount( audit ),
										'blaze-ai-discovery-for-woocommerce'
									),
									issueCount( audit )
								) }
							</span>
							<Button variant="primary" onClick={ grantConsent } isBusy={ consentBusy } disabled={ consentBusy }>
								{ __( 'Turn on cloud checks', 'blaze-ai-discovery-for-woocommerce' ) }
							</Button>
						</div>
					</Notice>
				</div>
			) }

			{ restError && <RestErrorNotice kind={ restError } /> }

			<JobsHealthNotice health={ jobsHealth } audit={ audit } onRunNow={ afterJobsRan } onRunAudit={ runAuditNow } />

			{ ! audit && ! restError && (
				<FirstRunCard slow={ firstRunSlow } running={ runningNow } error={ runNowError } onRunNow={ runAuditNow } />
			) }

			{ probeState && <ProbeProgressCard done={ probeState === 'done' } /> }

			<CrawlerBlockedAlert result={ crawlerAccessResult( audit ) } />

			{ /* Row 1: store audit, product AI readiness, AI Visibility */ }
			<div style={ { display: 'grid', gridTemplateColumns: 'repeat(3, 1fr)', gap: 16, marginBottom: 16 } }>
				<AuditCard audit={ audit } />
				<ReadinessCard storeScore={ storeScore } />
				<VisibilityCard
					visibility={ visibility }
					consentGranted={ consent ? !! consent.granted : visibility?.state !== 'consent_off' }
				/>
			</div>

			{ /* Quiet, persistent cloud-checks ask (same sentence as the modal). */ }
			{ consent && ! consent.granted && ! modalOpen && (
				<CloudConsentCard
					consent={ consent }
					onToggle={ ( granted ) => ( granted ? grantConsent() : revokeConsent() ) }
					busy={ consentBusy }
				/>
			) }

			{ /* Row 2: AI traffic */ }
			<Card style={ { marginBottom: 16 } }>
				<CardHeader style={ { flexWrap: 'wrap', gap: 12 } }>
					<div style={ { minWidth: 0, flex: 1 } }>
						<h3 style={ { margin: 0 } }>{ __( 'AI traffic', 'blaze-ai-discovery-for-woocommerce' ) }</h3>
						<p style={ { margin: '4px 0 0', color: '#757575', fontSize: 13, fontWeight: 'normal' } }>{ trackingSince }</p>
					</div>
					<SelectControl
						value={ days }
						options={ [
							{ label: __( 'Last 7 days', 'blaze-ai-discovery-for-woocommerce' ), value: '7' },
							{ label: __( 'Last 30 days', 'blaze-ai-discovery-for-woocommerce' ), value: '30' },
							{ label: __( 'Last 90 days', 'blaze-ai-discovery-for-woocommerce' ), value: '90' },
						] }
						onChange={ setDays }
						__nextHasNoMarginBottom
					/>
				</CardHeader>
				<CardBody>
					{ totalVisits === 0 ? (
						<p style={ { color: '#757575', margin: 0 } }>
							{ __( 'No AI-referred visits recorded yet. Visits from ChatGPT, Perplexity, Copilot, Gemini and Claude will appear here.', 'blaze-ai-discovery-for-woocommerce' ) }
						</p>
					) : (
						<>
							<p style={ { color: '#757575', margin: '0 0 12px', fontSize: 13 } }>{ periodLabel }</p>
							<div style={ { display: 'grid', gridTemplateColumns: 'repeat(3, 1fr)', gap: 16 } }>
								<Metric
									value={ new Intl.NumberFormat().format( totalVisits ) }
									label={ __( 'AI-referred visitors', 'blaze-ai-discovery-for-woocommerce' ) }
								/>
								<Metric
									value={ new Intl.NumberFormat().format( summary?.orders?.count ?? 0 ) }
									label={ __( 'AI-attributed orders', 'blaze-ai-discovery-for-woocommerce' ) }
								/>
								<Metric
									value={ new Intl.NumberFormat( undefined, { style: 'currency', currency: window.blazeaid?.currency || 'USD' } )
										.format( summary?.orders?.revenue ?? 0 ) }
									label={ __( 'AI-attributed revenue', 'blaze-ai-discovery-for-woocommerce' ) }
								/>
							</div>
						</>
					) }
					<p style={ { color: '#757575', fontSize: 13, margin: '16px 0 0' } }>
						{ __(
							'Industry benchmarks show ~70% of AI traffic arrives without identifiable headers. Your actual AI traffic is likely higher than what we can detect. We track referrer headers, UTM parameters, and URL text fragments to capture as much as possible.',
							'blaze-ai-discovery-for-woocommerce'
						) }
					</p>
				</CardBody>
			</Card>

			{ /* Row 3: breakdowns, only when there is something to break down */ }
			{ breakdownCount > 0 && (
				<div style={ { display: 'grid', gridTemplateColumns: breakdownCount === 2 ? '1fr 1fr' : '1fr', gap: 16 } }>
					{ platforms.length > 0 && (
						<Card>
							<CardHeader>
								<h3 style={ { margin: 0 } }>{ __( 'Visits by platform', 'blaze-ai-discovery-for-woocommerce' ) }</h3>
							</CardHeader>
							<CardBody>
								<table style={ { width: '100%', borderCollapse: 'collapse' } }>
									<thead>
										<tr>
											<th style={ { textAlign: 'left', padding: '8px 0', borderBottom: '1px solid #ddd' } }>
												{ __( 'Platform', 'blaze-ai-discovery-for-woocommerce' ) }
											</th>
											<th style={ { textAlign: 'right', padding: '8px 0', borderBottom: '1px solid #ddd' } }>
												{ __( 'Visits', 'blaze-ai-discovery-for-woocommerce' ) }
											</th>
										</tr>
									</thead>
									<tbody>
										{ platforms.map( ( p ) => (
											<tr key={ p.platform }>
												<td style={ { padding: '8px 0', textTransform: 'capitalize' } }>
													{ platformLabel( p.platform ) }
												</td>
												<td style={ { textAlign: 'right', padding: '8px 0' } }>
													{ p.count }
												</td>
											</tr>
										) ) }
									</tbody>
								</table>
							</CardBody>
						</Card>
					) }

					{ topProducts.length > 0 && (
						<Card>
							<CardHeader>
								<h3 style={ { margin: 0 } }>{ __( 'Top products', 'blaze-ai-discovery-for-woocommerce' ) }</h3>
							</CardHeader>
							<CardBody>
								<table style={ { width: '100%', borderCollapse: 'collapse' } }>
									<thead>
										<tr>
											<th style={ { textAlign: 'left', padding: '8px 0', borderBottom: '1px solid #ddd' } }>
												{ __( 'Product', 'blaze-ai-discovery-for-woocommerce' ) }
											</th>
											<th style={ { textAlign: 'right', padding: '8px 0', borderBottom: '1px solid #ddd' } }>
												{ __( 'AI visits', 'blaze-ai-discovery-for-woocommerce' ) }
											</th>
										</tr>
									</thead>
									<tbody>
										{ topProducts.map( ( p ) => (
											<tr key={ p.product_id }>
												<td style={ { padding: '8px 0' } }>
													{ p.url ? <a href={ p.url }>{ p.name }</a> : p.name }
												</td>
												<td style={ { textAlign: 'right', padding: '8px 0' } }>
													{ p.visit_count }
												</td>
											</tr>
										) ) }
									</tbody>
								</table>
							</CardBody>
						</Card>
					) }
				</div>
			) }
		</div>
	);
}
