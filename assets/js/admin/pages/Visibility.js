import { useState, useEffect, useRef } from '@wordpress/element';
import { Card, CardBody, Button, Spinner } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import PayloadRenderer, { PayloadNotices } from '../components/PayloadRenderer';

// GET /blazeaid/v1/visibility → { consent, payload, state }
//   state: consent_off | ready | pending | empty
//   (`empty` is the server's answer: no scheduler, nothing queued. A poll
//   timeout or a failed GET is tracked separately — timedOut / loadFailed —
//   so neither shows the "scheduling unavailable" copy.)
// POST /blazeaid/v1/visibility/refresh → 202 { queued: true }
//   or 200 { queued: false, payload } (no Action Scheduler: ran inline)
//   or 403 { queued: false, state: 'consent_off' } (apiFetch rejects).
const POLL_INTERVAL_MS = 5000;
const POLL_TIMEOUT_MS = 120000;

// Previous calendar month (UTC) — what the service reports on. Used while
// the payload (which carries the authoritative period label) is not yet cached.
const previousMonthLabel = () => {
	const now = new Date();
	const first = new Date( Date.UTC( now.getUTCFullYear(), now.getUTCMonth() - 1, 1 ) );
	try {
		return first.toLocaleDateString( undefined, { month: 'long', year: 'numeric', timeZone: 'UTC' } );
	} catch ( e ) {
		return first.toISOString().slice( 0, 7 );
	}
};

// Mirrors the "Cloud checks" card on the audit page; the copy names what
// this page sends (see VisibilityClient::request_body()).
function ConsentCard( { granted, onToggle, busy } ) {
	return (
		<Card style={ { marginBottom: 16 } } id="blazeaid-cloud-consent">
			<CardBody style={ { display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 16, flexWrap: 'wrap' } }>
				<div style={ { minWidth: 0, flex: 1 } }>
					<strong>{ __( 'Cloud checks', 'blaze-ai-discovery-for-woocommerce' ) }</strong>
					<p style={ { margin: '4px 0 0', color: '#555', fontSize: 13 } }>
						{ granted
							? __( 'On — your store domain, country, language and top product categories are sent to Blaze Commerce once a month to look up how often AI assistants mention your store. Nothing else leaves your site.', 'blaze-ai-discovery-for-woocommerce' )
							: __( 'Off — AI Visibility needs your store domain, country, language and top product categories to be sent to Blaze Commerce once a month to look up how often AI assistants mention your store. Nothing else leaves your site.', 'blaze-ai-discovery-for-woocommerce' ) }
					</p>
				</div>
				<Button variant={ granted ? 'secondary' : 'primary' } onClick={ () => onToggle( ! granted ) } disabled={ busy }>
					{ granted ? __( 'Turn off', 'blaze-ai-discovery-for-woocommerce' ) : __( 'Enable cloud checks', 'blaze-ai-discovery-for-woocommerce' ) }
				</Button>
			</CardBody>
		</Card>
	);
}

export default function Visibility() {
	const [ loading, setLoading ] = useState( true );
	const [ state, setState ] = useState( null );
	const [ payload, setPayload ] = useState( null );
	const [ consent, setConsent ] = useState( false );
	const [ refreshing, setRefreshing ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const [ timedOut, setTimedOut ] = useState( false );
	const [ loadFailed, setLoadFailed ] = useState( false );
	const pollTimer = useRef( null );
	const unmounted = useRef( false );

	const stopPolling = () => {
		if ( pollTimer.current ) {
			clearTimeout( pollTimer.current );
			pollTimer.current = null;
		}
	};

	const applyResponse = ( data ) => {
		setConsent( !! data?.consent );
		setPayload( data?.payload || null );
		setState( data?.state || 'empty' );
	};

	const load = () => {
		setLoading( true );
		setNotice( null );
		setTimedOut( false );
		setLoadFailed( false );
		apiFetch( { path: '/blazeaid/v1/visibility' } )
			.then( ( data ) => {
				if ( unmounted.current ) {
					return;
				}
				applyResponse( data );
				setLoading( false );
				if ( data?.state === 'pending' ) {
					scheduleNextPoll( Date.now() );
				}
			} )
			.catch( () => {
				if ( unmounted.current ) {
					return;
				}
				// Not `empty`: that state means "no scheduler" and shows different copy.
				setState( null );
				setLoadFailed( true );
				setLoading( false );
				setNotice( __( 'Could not load AI visibility data. Reload the page to try again.', 'blaze-ai-discovery-for-woocommerce' ) );
			} );
	};

	// Poll GET /visibility every 5 s (up to 2 min) until the background
	// refresh has cached a payload and the state moves off `pending`.
	const poll = ( startedAt ) => {
		apiFetch( { path: '/blazeaid/v1/visibility' } )
			.then( ( data ) => {
				if ( unmounted.current ) {
					return;
				}
				if ( data && data.state !== 'pending' ) {
					applyResponse( data );
					setRefreshing( false );
					return;
				}
				scheduleNextPoll( startedAt );
			} )
			.catch( () => scheduleNextPoll( startedAt ) );
	};

	const scheduleNextPoll = ( startedAt ) => {
		if ( unmounted.current ) {
			return;
		}
		if ( Date.now() - startedAt >= POLL_TIMEOUT_MS ) {
			// The background job is still running; stop polling, keep the
			// state as pending (so nothing claims there is no data) and let
			// the user try Refresh again.
			setRefreshing( false );
			setTimedOut( true );
			setNotice( __( 'Still fetching — check back shortly.', 'blaze-ai-discovery-for-woocommerce' ) );
			return;
		}
		stopPolling();
		pollTimer.current = setTimeout( () => poll( startedAt ), POLL_INTERVAL_MS );
	};

	useEffect( () => {
		unmounted.current = false;
		load();
		return () => {
			unmounted.current = true;
			stopPolling();
		};
	}, [] );

	const refresh = () => {
		setRefreshing( true );
		setNotice( null );
		setTimedOut( false );
		setLoadFailed( false );
		apiFetch( { path: '/blazeaid/v1/visibility/refresh', method: 'POST' } )
			.then( ( data ) => {
				if ( unmounted.current ) {
					return;
				}
				if ( data && data.queued ) {
					setPayload( null );
					setState( 'pending' );
					scheduleNextPoll( Date.now() );
					return;
				}
				// No scheduler: the refresh ran inline and the payload came back.
				if ( data && data.payload ) {
					setPayload( data.payload );
					setState( 'ready' );
				} else {
					setState( 'empty' );
				}
				setRefreshing( false );
			} )
			.catch( ( err ) => {
				if ( unmounted.current ) {
					return;
				}
				setRefreshing( false );
				// apiFetch rejects with the parsed JSON body of a non-2xx response, so the
				// controller's 403 arrives as { queued: false, state: 'consent_off' }.
				if ( err && ( err.state === 'consent_off' || ( err.data && err.data.status === 403 ) ) ) {
					setConsent( false );
					setPayload( null );
					setState( 'consent_off' );
					return;
				}
				setNotice( __( 'Could not start a refresh. Please try again.', 'blaze-ai-discovery-for-woocommerce' ) );
			} );
	};

	const setCloud = ( granted ) => {
		setRefreshing( true );
		apiFetch( { path: '/blazeaid/v1/cloud/consent', method: 'POST', data: { granted } } )
			.then( () => {
				if ( unmounted.current ) {
					return;
				}
				setRefreshing( false );
				stopPolling();
				load();
			} )
			.catch( () => setRefreshing( false ) );
	};

	if ( loading ) {
		return (
			<div style={ { padding: 40, textAlign: 'center' } }>
				<Spinner />
			</div>
		);
	}

	const periodLabel = payload?.period?.label || previousMonthLabel();
	const sections = Array.isArray( payload?.sections ) ? payload.sections : [];
	const hasSections = sections.length > 0;
	const showEmpty = state === 'empty' || ( state === 'ready' && ! hasSections );
	const stillPending = state === 'pending' && ! timedOut;
	const canRefresh = consent && state !== 'consent_off' && ! stillPending && ! refreshing;

	return (
		<div style={ { maxWidth: 900, margin: '20px auto' } }>
			<div style={ { display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 20, gap: 16, flexWrap: 'wrap' } }>
				<h1 style={ { margin: 0 } }>{ __( 'AI Visibility', 'blaze-ai-discovery-for-woocommerce' ) }</h1>
				{ consent && state !== 'consent_off' && (
					<Button variant="primary" onClick={ refresh } disabled={ ! canRefresh }>
						{ stillPending || refreshing
							? __( 'Refreshing…', 'blaze-ai-discovery-for-woocommerce' )
							: __( 'Refresh', 'blaze-ai-discovery-for-woocommerce' ) }
					</Button>
				) }
			</div>

			<p style={ { color: '#757575', marginBottom: 16 } }>
				{ sprintf(
					/* translators: %s: month and year, e.g. July 2026 */
					__( 'How often AI assistants (ChatGPT, Google AI) mentioned your store in %s, and who gets named instead.', 'blaze-ai-discovery-for-woocommerce' ),
					periodLabel
				) }
			</p>

			{ notice && (
				<p style={ { color: loadFailed ? '#d63638' : '#856404', marginBottom: 16 } } role={ loadFailed ? 'alert' : 'status' }>{ notice }</p>
			) }

			{ state === 'consent_off' && (
				<ConsentCard granted={ false } onToggle={ setCloud } busy={ refreshing } />
			) }

			{ stillPending && (
				<Card style={ { marginBottom: 16 } }>
					<CardBody style={ { display: 'flex', alignItems: 'center', gap: 12 } }>
						<Spinner />
						<p style={ { margin: 0, color: '#555' } }>
							{ sprintf(
								/* translators: %s: month and year, e.g. July 2026 */
								__( 'Fetching AI visibility data for %s — this runs in the background and usually takes under a minute.', 'blaze-ai-discovery-for-woocommerce' ),
								periodLabel
							) }
						</p>
					</CardBody>
				</Card>
			) }

			{ state === 'ready' && hasSections && (
				<PayloadRenderer payload={ payload } />
			) }

			{ showEmpty && (
				<>
					<PayloadNotices notices={ payload?.notices } />
					<Card style={ { marginBottom: 16 } }>
						<CardBody>
							<p style={ { margin: 0, color: '#555' } }>
								{ state === 'ready'
									? __( 'No AI visibility data is available for this period yet.', 'blaze-ai-discovery-for-woocommerce' )
									: __( 'AI visibility data has not been fetched yet. Background scheduling is unavailable on this site, so use Refresh to fetch it now.', 'blaze-ai-discovery-for-woocommerce' ) }
								{ ' ' }
								{ __( 'Data for the previous calendar month refreshes automatically on the 2nd.', 'blaze-ai-discovery-for-woocommerce' ) }
							</p>
						</CardBody>
					</Card>
				</>
			) }

			{ state === 'ready' && hasSections && (
				<p style={ { color: '#757575', fontSize: 13 } }>
					{ __( 'Data for the previous calendar month refreshes automatically on the 2nd.', 'blaze-ai-discovery-for-woocommerce' ) }
				</p>
			) }

			{ consent && state !== 'consent_off' && (
				<ConsentCard granted={ true } onToggle={ setCloud } busy={ refreshing } />
			) }
		</div>
	);
}
