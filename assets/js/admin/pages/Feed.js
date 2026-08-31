import { useState, useEffect, useRef } from '@wordpress/element';
import { Card, CardHeader, CardBody, Button, Spinner, Notice } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { classifyRestError, restErrorMessage } from '../components/restErrors';
import { startPoll, stopReasonToErrorKind } from '../components/polling';

// A queued run is polled every POLL_MS until it finishes. startPoll() ends
// the poll at its 20-minute cap, on a 401/403 and after three unexpected
// responses, and stop() clears the timer when the page is left.
const POLL_MS = 3000;

const isActive = ( progress ) => !! progress && ( progress.state === 'queued' || progress.state === 'running' );

export default function Feed() {
	const [ status, setStatus ] = useState( null );
	const [ validation, setValidation ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	const [ generating, setGenerating ] = useState( false );
	const [ error, setError ] = useState( null );
	// The live poll's stop(); one at a time, cleared on unmount.
	const pollStop = useRef( null );

	const stopPolling = () => {
		if ( pollStop.current ) {
			pollStop.current();
			pollStop.current = null;
		}
	};

	const loadValidation = () =>
		apiFetch( { path: '/blazeaid/v1/feed/validate' } )
			.then( setValidation )
			.catch( () => {} );

	const watchProgress = () => {
		stopPolling();
		setGenerating( true );
		let last = null;
		pollStop.current = startPoll( {
			request: () => apiFetch( { path: '/blazeaid/v1/feed/status' } ),
			onData: ( s ) => {
				last = s;
				setStatus( s );
			},
			isDone: ( s ) => ! isActive( s && s.progress ),
			intervalMs: POLL_MS,
			onStop: ( reason ) => {
				pollStop.current = null;
				setGenerating( false );
				if ( reason === 'done' ) {
					if ( last && last.progress && last.progress.state === 'error' ) {
						setError( last.progress.error || __( 'Feed generation failed.', 'blaze-ai-discovery-for-woocommerce' ) );
					}
					loadValidation();
					return;
				}
				if ( reason === 'timeout' ) {
					setError( __( 'The feed is still queued. Background jobs may not be running on this site — check the Jobs page, then try again.', 'blaze-ai-discovery-for-woocommerce' ) );
					return;
				}
				const kind = stopReasonToErrorKind( reason );
				setError( restErrorMessage( kind ) || __( 'Feed generation failed.', 'blaze-ai-discovery-for-woocommerce' ) );
			},
		} );
	};

	useEffect( () => {
		setLoading( true );
		Promise.all( [
			apiFetch( { path: '/blazeaid/v1/feed/status' } ),
			apiFetch( { path: '/blazeaid/v1/feed/validate' } ),
		] ).then( ( [ s, v ] ) => {
			setStatus( s );
			setValidation( v );
			setLoading( false );
			if ( isActive( s.progress ) ) {
				watchProgress();
			}
		} ).catch( ( err ) => {
			setLoading( false );
			const message = restErrorMessage( classifyRestError( err ) );
			if ( message ) {
				setError( message );
			}
		} );
		return stopPolling;
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps

	const generateFeed = () => {
		setGenerating( true );
		setError( null );
		// Small catalogues run on the request and come back finished; larger ones are queued and polled.
		const inline = !! status && status.total_products <= status.inline_limit;
		apiFetch( { path: '/blazeaid/v1/feed/generate', method: 'POST', data: { force: inline } } )
			.then( ( data ) => {
				setStatus( data );
				if ( data.queued ) {
					watchProgress();
					return;
				}
				setGenerating( false );
				loadValidation();
			} )
			.catch( ( err ) => {
				setGenerating( false );
				// A blocked REST API, an HTML page or no response get the shared
				// sentence; a JSON error (503 no scheduler, 500 write failure,
				// 409 already running) carries its own message.
				const kind = classifyRestError( err );
				const shared = kind === 'other' ? null : restErrorMessage( kind );
				setError( shared || ( err && ( err.error || err.message ) ) || __( 'Feed generation failed.', 'blaze-ai-discovery-for-woocommerce' ) );
			} );
	};

	if ( loading ) {
		return (
			<div style={ { padding: 40, textAlign: 'center' } }>
				<Spinner />
			</div>
		);
	}

	const progress = status?.progress;
	let buttonLabel = __( 'Generate Feed', 'blaze-ai-discovery-for-woocommerce' );
	if ( generating ) {
		if ( progress?.state === 'running' && progress.total > 0 ) {
			buttonLabel = sprintf(
				/* translators: 1: products processed, 2: products total */
				__( 'Generating… %1$s of %2$s', 'blaze-ai-discovery-for-woocommerce' ),
				progress.done,
				progress.total
			);
		} else if ( progress?.state === 'queued' ) {
			buttonLabel = __( 'Queued…', 'blaze-ai-discovery-for-woocommerce' );
		} else {
			buttonLabel = __( 'Generating…', 'blaze-ai-discovery-for-woocommerce' );
		}
	}

	return (
		<div style={ { maxWidth: 900, margin: '20px auto' } }>
			<h1>{ __( 'ChatGPT Merchant Feed', 'blaze-ai-discovery-for-woocommerce' ) }</h1>

			{ error && (
				<Notice status="error" isDismissible onRemove={ () => setError( null ) }>
					{ error }
				</Notice>
			) }

			{ /* Feed status */ }
			<Card style={ { marginBottom: 16 } }>
				<CardHeader>
					<h3 style={ { margin: 0 } }>{ __( 'Feed Status', 'blaze-ai-discovery-for-woocommerce' ) }</h3>
				</CardHeader>
				<CardBody>
					<div style={ { display: 'flex', justifyContent: 'space-between', alignItems: 'center' } }>
						<div>
							<p style={ { margin: '0 0 8px' } }>
								<strong>{ __( 'Products in feed:', 'blaze-ai-discovery-for-woocommerce' ) }</strong> { status?.product_count ?? 0 }
							</p>
							{ status?.generated_at && (
								<p style={ { margin: 0, color: '#757575', fontSize: 13 } }>
									{ __( 'Last generated:', 'blaze-ai-discovery-for-woocommerce' ) } { status.generated_at }
								</p>
							) }
							{ generating && progress?.state === 'queued' && (
								<p style={ { margin: '8px 0 0', color: '#757575', fontSize: 13 } }>
									{ __( 'Queued as a background job — this page updates when it finishes.', 'blaze-ai-discovery-for-woocommerce' ) }
								</p>
							) }
						</div>
						<div style={ { display: 'flex', gap: 8 } }>
							<Button variant="primary" onClick={ generateFeed } disabled={ generating }>
								{ buttonLabel }
							</Button>
							{ status?.download_url && (
								<Button variant="secondary" href={ status.download_url } target="_blank">
									{ __( 'Download CSV', 'blaze-ai-discovery-for-woocommerce' ) }
								</Button>
							) }
							{ status?.json_url && (
								<Button variant="secondary" href={ status.json_url } target="_blank">
									{ __( 'View JSON', 'blaze-ai-discovery-for-woocommerce' ) }
								</Button>
							) }
						</div>
					</div>
				</CardBody>
			</Card>

			{ /* Validation */ }
			<Card style={ { marginBottom: 16 } }>
				<CardHeader>
					<h3 style={ { margin: 0 } }>{ __( 'Feed Validation', 'blaze-ai-discovery-for-woocommerce' ) }</h3>
				</CardHeader>
				<CardBody>
					{ validation && validation.available !== false ? (
						<div>
							<p>
								<span style={ { color: '#00a32a', fontWeight: 600 } }>{ validation.valid } { __( 'valid', 'blaze-ai-discovery-for-woocommerce' ) }</span>
								{ validation.invalid > 0 && (
									<span style={ { color: '#d63638', fontWeight: 600, marginLeft: 16 } }>{ validation.invalid } { __( 'invalid', 'blaze-ai-discovery-for-woocommerce' ) }</span>
								) }
								{ validation.ineligible > 0 && (
									<span style={ { color: '#996800', fontWeight: 600, marginLeft: 16 } }>{ validation.ineligible } { __( 'not searchable yet', 'blaze-ai-discovery-for-woocommerce' ) }</span>
								) }
							</p>
							{ validation.truncated && (
								<p style={ { color: '#757575', fontSize: 13 } }>
									{ sprintf(
										/* translators: %s: number of rows checked */
										__( 'Checked the first %s rows of the feed.', 'blaze-ai-discovery-for-woocommerce' ),
										validation.checked
									) }
								</p>
							) }
							{ validation.issues?.length > 0 && (
								<div style={ { marginTop: 12 } }>
									<h4>{ __( 'Issues to fix:', 'blaze-ai-discovery-for-woocommerce' ) }</h4>
									{ validation.issues.map( ( item, i ) => (
										<div key={ i } style={ { padding: '8px 0', borderBottom: '1px solid #eee' } }>
											<strong>{ item.title }</strong>
											<ul style={ { margin: '4px 0 0', paddingLeft: 20 } }>
												{ item.issues.map( ( issue, j ) => (
													<li key={ j } style={ { fontSize: 13, color: '#555' } }>{ issue }</li>
												) ) }
											</ul>
										</div>
									) ) }
								</div>
							) }
						</div>
					) : (
						<p style={ { color: '#757575' } }>{ __( 'Generate a feed to see validation results.', 'blaze-ai-discovery-for-woocommerce' ) }</p>
					) }
				</CardBody>
			</Card>

			{ /* How to submit */ }
			<Card>
				<CardHeader>
					<h3 style={ { margin: 0 } }>{ __( 'How to Submit to ChatGPT', 'blaze-ai-discovery-for-woocommerce' ) }</h3>
				</CardHeader>
				<CardBody>
					<ol style={ { lineHeight: 1.8 } }>
						<li>{ __( 'Click "Generate Feed", then "Download CSV" — CSV is the format OpenAI ingests.', 'blaze-ai-discovery-for-woocommerce' ) }</li>
						<li>
							{ __( 'Apply to the merchant programme at', 'blaze-ai-discovery-for-woocommerce' ) }{ ' ' }
							<a href="https://chatgpt.com/merchants" target="_blank" rel="noopener noreferrer">chatgpt.com/merchants</a>.
						</li>
						<li>{ __( 'Once approved, OpenAI gives you an SFTP endpoint. Upload the CSV there and re-upload whenever your catalogue changes.', 'blaze-ai-discovery-for-woocommerce' ) }</li>
						<li>
							{ __( 'Want automatic SFTP delivery or help with merchant-programme onboarding? Ask on the', 'blaze-ai-discovery-for-woocommerce' ) }{ ' ' }
							<a href="https://wordpress.org/support/plugin/blaze-ai-discovery-for-woocommerce/" target="_blank" rel="noopener noreferrer">{ __( 'support forum', 'blaze-ai-discovery-for-woocommerce' ) }</a>{ ' ' }
							{ __( 'and we will work with you.', 'blaze-ai-discovery-for-woocommerce' ) }
						</li>
					</ol>
				</CardBody>
			</Card>
		</div>
	);
}
