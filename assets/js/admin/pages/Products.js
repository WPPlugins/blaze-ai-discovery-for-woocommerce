import { useState, useEffect } from '@wordpress/element';
import { Card, CardHeader, CardBody, Button, Spinner, Notice } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import JobsHealthNotice, { fetchJobsHealth } from '../components/JobsHealthNotice';
import RestErrorNotice, { classifyRestError, restErrorMessage } from '../components/restErrors';
import { startPoll, stopReasonToErrorKind } from '../components/polling';

// GET /scores/progress every 3 s while a run is in flight; 20 min cap.
const PROGRESS_POLL_MS = 3000;

const severityStyle = ( severity ) => {
	switch ( severity ) {
		case 'error': return { color: '#721c24', icon: '\u2717' };
		case 'warning': return { color: '#856404', icon: '\u26A0' };
		default: return { color: '#004085', icon: '\u2139' };
	}
};

function ProductRow( { product } ) {
	const [ expanded, setExpanded ] = useState( false );
	const issues = product.issues || [];
	const issueCount = issues.filter( ( i ) => i.severity === 'error' || i.severity === 'warning' ).length;

	return (
		<>
			<tr
				onClick={ () => issues.length > 0 && setExpanded( ! expanded ) }
				style={ { cursor: issues.length > 0 ? 'pointer' : 'default' } }
			>
				<td style={ { padding: '10px 0', borderBottom: expanded ? 'none' : '1px solid #eee' } }>
					<div style={ { display: 'flex', alignItems: 'center', gap: 8 } }>
						{ issues.length > 0 && (
							<span style={ { fontSize: 11, color: '#757575', transition: 'transform 0.2s', transform: expanded ? 'rotate(90deg)' : 'none' } }>&#9654;</span>
						) }
						<span>{ product.product_name }</span>
						{ issueCount > 0 && (
							<span style={ { fontSize: 11, color: '#757575', background: '#f0f0f0', padding: '1px 6px', borderRadius: 8 } }>
								{ issueCount } { issueCount === 1 ? 'issue' : 'issues' }
							</span>
						) }
					</div>
				</td>
				<td style={ { textAlign: 'center', padding: '10px 0', borderBottom: expanded ? 'none' : '1px solid #eee' } }>
					<span style={ {
						display: 'inline-block',
						padding: '2px 12px',
						borderRadius: 12,
						fontSize: 13,
						fontWeight: 600,
						background: product.total_score >= 70 ? '#d4edda' : product.total_score >= 40 ? '#fff3cd' : '#f8d7da',
						color: product.total_score >= 70 ? '#155724' : product.total_score >= 40 ? '#856404' : '#721c24',
					} }>
						{ product.total_score }
					</span>
				</td>
				<td style={ { textAlign: 'right', padding: '10px 0', borderBottom: expanded ? 'none' : '1px solid #eee' } }>
					{ product.edit_url && (
						<a href={ product.edit_url } onClick={ ( e ) => e.stopPropagation() } style={ { fontSize: 13 } }>
							{ __( 'Edit', 'blaze-ai-discovery-for-woocommerce' ) }
						</a>
					) }
				</td>
			</tr>
			{ expanded && (
				<tr>
					<td colSpan="3" style={ { padding: '0 0 12px 28px', borderBottom: '1px solid #eee' } }>
						<div style={ { background: '#f9f9f9', borderRadius: 6, padding: 16 } }>
							{ /* Score breakdown */ }
							<div style={ { display: 'flex', gap: 8, flexWrap: 'wrap', marginBottom: 12 } }>
								{ [
									[ 'title_score', 'Title', 15 ],
									[ 'description_score', 'Description', 15 ],
									[ 'image_score', 'Images', 10 ],
									[ 'brand_score', 'Brand', 10 ],
									[ 'category_score', 'Category', 10 ],
									[ 'attributes_score', 'Attributes', 15 ],
									[ 'price_score', 'Price', 5 ],
									[ 'identifier_score', 'Identifiers', 10 ],
									[ 'rating_score', 'Reviews', 5 ],
									[ 'policy_score', 'Policies', 5 ],
								].map( ( [ key, label, max ] ) => {
									const val = parseInt( product[ key ] ) || 0;
									const pct = Math.round( ( val / max ) * 100 );
									return (
										<span key={ key } style={ {
											fontSize: 11,
											padding: '3px 8px',
											borderRadius: 4,
											background: pct >= 80 ? '#d4edda' : pct >= 40 ? '#fff3cd' : '#f8d7da',
											color: pct >= 80 ? '#155724' : pct >= 40 ? '#856404' : '#721c24',
										} }>
											{ label } { val }/{ max }
										</span>
									);
								} ) }
							</div>
							{ /* Issues / recommendations */ }
							{ issues.length > 0 && (
								<div>
									<p style={ { fontWeight: 600, fontSize: 13, margin: '0 0 8px' } }>
										{ __( 'How to improve this product:', 'blaze-ai-discovery-for-woocommerce' ) }
									</p>
									{ issues.map( ( issue, j ) => {
										const s = severityStyle( issue.severity );
										return (
											<div key={ j } style={ { display: 'flex', gap: 8, alignItems: 'flex-start', marginBottom: 6 } }>
												<span style={ { color: s.color, fontSize: 12, flexShrink: 0, marginTop: 1 } }>{ s.icon }</span>
												<span style={ { fontSize: 13, color: '#333' } }>
													<strong style={ { color: s.color } }>{ issue.name }:</strong> { issue.message }
												</span>
											</div>
										);
									} ) }
								</div>
							) }
						</div>
					</td>
				</tr>
			) }
		</>
	);
}

export default function Products() {
	const [ summary, setSummary ] = useState( null );
	const [ products, setProducts ] = useState( [] );
	const [ progress, setProgress ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	const [ scoring, setScoring ] = useState( false );
	const [ jobsHealth, setJobsHealth ] = useState( null );
	// 401/403, non-JSON or no response from the REST API.
	const [ restError, setRestError ] = useState( null );
	const [ scoringNotice, setScoringNotice ] = useState( null );

	const noteRestError = ( errOrKind ) => {
		const kind = typeof errOrKind === 'string' ? errOrKind : classifyRestError( errOrKind );
		if ( restErrorMessage( kind ) ) {
			setRestError( kind );
		}
		return kind;
	};

	// Refetch everything; `initial` shows the page spinner (which would
	// unmount the jobs notice and lose its result line on a later refetch).
	const loadData = ( initial = true ) => {
		if ( initial ) {
			setLoading( true );
		}
		Promise.all( [
			apiFetch( { path: '/blazeaid/v1/scores/summary' } ),
			apiFetch( { path: '/blazeaid/v1/scores/products?per_page=100&order=ASC' } ),
			apiFetch( { path: '/blazeaid/v1/scores/progress' } ),
			fetchJobsHealth(),
		] ).then( ( [ s, p, pr, h ] ) => {
			setSummary( s );
			setProducts( p );
			setProgress( pr );
			if ( h ) {
				setJobsHealth( h );
			}
			if ( pr?.status === 'running' ) {
				// A background run (activation, catch-up) is in flight: poll it like a click-started one.
				setScoring( true );
			}
			setLoading( false );
		} ).catch( ( err ) => {
			noteRestError( err );
			setLoading( false );
		} );
	};

	useEffect( () => loadData( true ), [] ); // eslint-disable-line react-hooks/exhaustive-deps

	// While a run is in flight: poll progress until it completes or fails.
	// Bounded (20 min), stops on a 401/403 or three unexpected responses,
	// and the timer is cleared when the page unmounts.
	useEffect( () => {
		if ( ! scoring ) {
			return undefined;
		}
		let last = null;
		const isOver = ( pr ) => !! pr && ( pr.status === 'complete' || pr.status === 'idle' || pr.status === 'failed' );
		return startPoll( {
			request: () => apiFetch( { path: '/blazeaid/v1/scores/progress' } ),
			onData: ( pr ) => {
				last = pr;
				setProgress( pr );
			},
			isDone: isOver,
			intervalMs: PROGRESS_POLL_MS,
			onStop: ( reason ) => {
				setScoring( false );
				if ( reason === 'done' ) {
					if ( last && last.status !== 'failed' ) {
						loadData( false );
					}
					return;
				}
				if ( reason === 'timeout' ) {
					setScoringNotice( __( 'Scoring is still running in the background — reload the page later to see the result.', 'blaze-ai-discovery-for-woocommerce' ) );
					return;
				}
				const kind = stopReasonToErrorKind( reason );
				if ( kind ) {
					noteRestError( kind );
				}
			},
		} );
	}, [ scoring ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const startScoring = () => {
		setScoringNotice( null );
		setScoring( true );
		apiFetch( { path: '/blazeaid/v1/scores/recalculate', method: 'POST' } )
			.then( ( r ) => {
				if ( r && r.progress ) {
					setProgress( r.progress );
				}
			} )
			.catch( ( err ) => {
				setScoring( false );
				const kind = noteRestError( err );
				if ( ! restErrorMessage( kind ) ) {
					setScoringNotice( __( 'Could not start scoring. Please try again.', 'blaze-ai-discovery-for-woocommerce' ) );
				}
			} );
	};

	if ( loading ) {
		return (
			<div style={ { padding: 40, textAlign: 'center' } }>
				<Spinner />
			</div>
		);
	}

	const pct = progress?.total > 0
		? Math.round( ( progress.scored / progress.total ) * 100 )
		: 0;

	return (
		<div style={ { maxWidth: 1200, margin: '20px auto' } }>
			<div style={ { display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 20 } }>
				<h1>{ __( 'Product AI Readiness', 'blaze-ai-discovery-for-woocommerce' ) }</h1>
				<Button variant="primary" onClick={ startScoring } disabled={ scoring }>
					{ scoring ? __( 'Scoring...', 'blaze-ai-discovery-for-woocommerce' ) : __( 'Recalculate All', 'blaze-ai-discovery-for-woocommerce' ) }
				</Button>
			</div>

			{ restError && <RestErrorNotice kind={ restError } /> }

			<JobsHealthNotice health={ jobsHealth } onRunNow={ () => loadData( false ) } />

			{ progress?.status === 'failed' && (
				<div style={ { display: 'grid', gap: 12, marginBottom: 16 } }>
					<Notice status="error" isDismissible={ false }>
						{ progress.reason || __( 'The last scoring run stopped before it finished. Click Recalculate All to start again.', 'blaze-ai-discovery-for-woocommerce' ) }
					</Notice>
				</div>
			) }

			{ scoringNotice && (
				<div style={ { display: 'grid', gap: 12, marginBottom: 16 } }>
					<Notice status="warning" onRemove={ () => setScoringNotice( null ) }>{ scoringNotice }</Notice>
				</div>
			) }

			{ scoring && progress?.status === 'running' && (
				<Card style={ { marginBottom: 16 } }>
					<CardBody style={ { padding: 20 } }>
						<p>{ __( 'Scoring products...', 'blaze-ai-discovery-for-woocommerce' ) } { progress.scored } / { progress.total } ({ pct }%)</p>
						<div style={ { background: '#e0e0e0', borderRadius: 4, height: 8 } }>
							<div style={ { background: '#007cba', borderRadius: 4, height: 8, width: `${ pct }%`, transition: 'width 0.3s' } } />
						</div>
					</CardBody>
				</Card>
			) }

			{ /* Store-wide score */ }
			<Card style={ { marginBottom: 16 } }>
				<CardBody style={ { padding: 24 } }>
					<div style={ { display: 'flex', alignItems: 'center', gap: 24 } }>
						<div style={ {
							fontSize: 48,
							fontWeight: 'bold',
							color: summary?.average >= 70 ? '#00a32a' : summary?.average >= 40 ? '#dba617' : '#d63638',
						} }>
							{ summary?.average ?? 0 }
						</div>
						<div>
							<p style={ { fontSize: 18, margin: 0 } }>{ __( 'Product AI Readiness Score', 'blaze-ai-discovery-for-woocommerce' ) }</p>
							<p style={ { color: '#757575', margin: 0 } }>
								{ progress?.status === 'running'
									? sprintf(
										/* translators: 1: products scored so far, 2: total products */
										__( 'Scoring your products… %1$d / %2$d', 'blaze-ai-discovery-for-woocommerce' ),
										progress.scored ?? 0,
										progress.total ?? 0
									)
									: `${ summary?.scored_products ?? 0 } / ${ summary?.total_products ?? 0 } ${ __( 'products scored', 'blaze-ai-discovery-for-woocommerce' ) }` }
							</p>
						</div>
					</div>
				</CardBody>
			</Card>

			{ /* Product list */ }
			<Card>
				<CardHeader>
					<h3 style={ { margin: 0 } }>
						{ __( 'Products by AI Readiness (lowest first)', 'blaze-ai-discovery-for-woocommerce' ) }
						<span style={ { fontWeight: 'normal', fontSize: 13, color: '#757575', marginLeft: 8 } }>
							{ __( 'Click a row to see recommendations', 'blaze-ai-discovery-for-woocommerce' ) }
						</span>
					</h3>
				</CardHeader>
				<CardBody>
					{ products.length > 0 ? (
						<table style={ { width: '100%', borderCollapse: 'collapse' } }>
							<thead>
								<tr>
									<th style={ { textAlign: 'left', padding: '8px 0', borderBottom: '2px solid #ddd' } }>
										{ __( 'Product', 'blaze-ai-discovery-for-woocommerce' ) }
									</th>
									<th style={ { textAlign: 'center', padding: '8px 0', borderBottom: '2px solid #ddd', width: 100 } }>
										{ __( 'Score', 'blaze-ai-discovery-for-woocommerce' ) }
									</th>
									<th style={ { textAlign: 'right', padding: '8px 0', borderBottom: '2px solid #ddd', width: 80 } }>
										{ __( 'Action', 'blaze-ai-discovery-for-woocommerce' ) }
									</th>
								</tr>
							</thead>
							<tbody>
								{ products.map( ( p ) => (
									<ProductRow key={ p.product_id } product={ p } />
								) ) }
							</tbody>
						</table>
					) : (
						<p style={ { color: '#757575' } }>
							{ __( 'No products scored yet. Click "Recalculate All" to scan your catalog.', 'blaze-ai-discovery-for-woocommerce' ) }
						</p>
					) }
				</CardBody>
			</Card>
		</div>
	);
}
