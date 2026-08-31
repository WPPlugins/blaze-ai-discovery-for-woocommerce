import { useState, useEffect, useRef } from '@wordpress/element';
import { Card, CardBody, Button, Spinner } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import CloudConsentCard from '../components/CloudConsentCard';
import PayloadRenderer, { PayloadNotices } from '../components/PayloadRenderer';
import { classifyRestError, restErrorMessage } from '../components/restErrors';
import { startPoll, stopReasonToErrorKind } from '../components/polling';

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


// Mirrors the "Cloud checks" card on the audit page; the copy names what
// this page sends (see VisibilityClient::request_body()).
export default function Visibility() {
	const [ loading, setLoading ] = useState( true );
	const [ state, setState ] = useState( null );
	const [ payload, setPayload ] = useState( null );
	const [ consent, setConsent ] = useState( false );
	const [ refreshing, setRefreshing ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const [ timedOut, setTimedOut ] = useState( false );
	const [ loadFailed, setLoadFailed ] = useState( false );
	const pollStop = useRef( null );
	const unmounted = useRef( false );

	const stopPolling = () => {
		if ( pollStop.current ) {
			pollStop.current();
			pollStop.current = null;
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
					startPolling();
				}
			} )
			.catch( ( err ) => {
				if ( unmounted.current ) {
					return;
				}
				// Not `empty`: that state means "no scheduler" and shows different copy.
				setState( null );
				setLoadFailed( true );
				setLoading( false );
				// 401/403 or a non-JSON answer is named as such; anything else gets the generic line.
				setNotice( restErrorMessage( classifyRestError( err ) ) || __( 'Could not load AI visibility data. Reload the page to try again.', 'blaze-ai-discovery-for-woocommerce' ) );
			} );
	};

	// Poll GET /visibility every 5 s (up to 2 min) until the background
	// refresh has cached a payload and the state moves off `pending`. Stops
	// early on a 401/403 or three unexpected responses.
	const startPolling = () => {
		stopPolling();
		pollStop.current = startPoll( {
			request: () => apiFetch( { path: '/blazeaid/v1/visibility' } ),
			onData: ( data ) => {
				if ( data && data.state !== 'pending' ) {
					applyResponse( data );
				}
			},
			isDone: ( data ) => !! ( data && data.state !== 'pending' ),
			intervalMs: POLL_INTERVAL_MS,
			maxMs: POLL_TIMEOUT_MS,
			onStop: ( reason ) => {
				pollStop.current = null;
				if ( unmounted.current ) {
					return;
				}
				setRefreshing( false );
				if ( reason === 'timeout' ) {
					// The background job is still running; keep the state as
					// pending (so nothing claims there is no data) and let the
					// user try Refresh again.
					setTimedOut( true );
					setNotice( __( 'Still fetching — check back shortly.', 'blaze-ai-discovery-for-woocommerce' ) );
					return;
				}
				const kind = stopReasonToErrorKind( reason );
				if ( kind ) {
					setLoadFailed( true );
					setNotice( restErrorMessage( kind ) );
				}
			},
		} );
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
					startPolling();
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
				if ( err && err.state === 'consent_off' ) {
					setConsent( false );
					setPayload( null );
					setState( 'consent_off' );
					return;
				}
				setNotice( restErrorMessage( classifyRestError( err ) ) || __( 'Could not start a refresh. Please try again.', 'blaze-ai-discovery-for-woocommerce' ) );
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

	// The payload carries the authoritative period label (e.g. '30 days to 28 Aug 2026');
	// before it is cached, describe the window generically.
	const periodLabel = payload?.period?.label || __( 'last 30 days', 'blaze-ai-discovery-for-woocommerce' );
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
					/* translators: %s: reporting window, e.g. "30 days to 28 Aug 2026" or "last 30 days" */
					__( 'How often AI assistants (ChatGPT, Google AI) mentioned your store over the %s, and who gets named instead.', 'blaze-ai-discovery-for-woocommerce' ),
					periodLabel
				) }
			</p>

			{ notice && (
				<p style={ { color: loadFailed ? '#d63638' : '#856404', marginBottom: 16 } } role={ loadFailed ? 'alert' : 'status' }>{ notice }</p>
			) }

			{ state === 'consent_off' && (
				<CloudConsentCard consent={ { granted: false, decided: true } } onToggle={ setCloud } busy={ refreshing } style={ { marginTop: 16 } } />
			) }

			{ stillPending && (
				<Card style={ { marginBottom: 16 } }>
					<CardBody style={ { display: 'flex', alignItems: 'center', gap: 12 } }>
						<Spinner />
						<p style={ { margin: 0, color: '#555' } }>
							{ sprintf(
								/* translators: %s: reporting window, e.g. "last 30 days" */
								__( 'Fetching AI visibility data for the %s — this runs in the background and usually takes under a minute.', 'blaze-ai-discovery-for-woocommerce' ),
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
								{ __( 'Figures cover the 30 days before each refresh; the report refreshes automatically on the 2nd of every month.', 'blaze-ai-discovery-for-woocommerce' ) }
							</p>
						</CardBody>
					</Card>
				</>
			) }

			{ state === 'ready' && hasSections && (
				<p style={ { color: '#757575', fontSize: 13 } }>
					{ __( 'Figures cover the 30 days before each refresh; the report refreshes automatically on the 2nd of every month.', 'blaze-ai-discovery-for-woocommerce' ) }
				</p>
			) }

			{ consent && state !== 'consent_off' && (
				<CloudConsentCard consent={ { granted: true, decided: true } } onToggle={ setCloud } busy={ refreshing } style={ { marginTop: 16 } } />
			) }
		</div>
	);
}
