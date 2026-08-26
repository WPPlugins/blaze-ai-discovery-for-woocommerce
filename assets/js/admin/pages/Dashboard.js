import { useState, useEffect } from '@wordpress/element';
import { Card, CardHeader, CardBody, Spinner, SelectControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';

export default function Dashboard() {
	const [ summary, setSummary ] = useState( null );
	const [ products, setProducts ] = useState( [] );
	const [ trend, setTrend ] = useState( [] );
	const [ audit, setAudit ] = useState( null );
	const [ storeScore, setStoreScore ] = useState( null );
	const [ days, setDays ] = useState( '30' );
	const [ loading, setLoading ] = useState( true );

	useEffect( () => {
		setLoading( true );
		Promise.all( [
			apiFetch( { path: `/blazeaid/v1/attribution/summary?days=${ days }` } ),
			apiFetch( { path: `/blazeaid/v1/attribution/products?days=${ days }` } ),
			apiFetch( { path: `/blazeaid/v1/attribution/trend?days=${ days }` } ),
			apiFetch( { path: '/blazeaid/v1/audit' } ).catch( () => null ),
			apiFetch( { path: '/blazeaid/v1/scores/summary' } ).catch( () => null ),
		] ).then( ( [ s, p, t, a, sc ] ) => {
			setSummary( s );
			setProducts( p );
			setTrend( t );
			setAudit( a );
			setStoreScore( sc );
			setLoading( false );
		} ).catch( () => setLoading( false ) );
	}, [ days ] );

	if ( loading ) {
		return (
			<div style={ { padding: '40px', textAlign: 'center' } }>
				<Spinner />
				<p>{ __( 'Loading AI traffic data…', 'blaze-ai-discovery-for-woocommerce' ) }</p>
			</div>
		);
	}

	return (
		<div className="blazeaid-dashboard" style={ { maxWidth: 1200, margin: '20px auto' } }>
			<div style={ { display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 20 } }>
				<h1>{ __( 'AI Discovery Dashboard', 'blaze-ai-discovery-for-woocommerce' ) }</h1>
				<SelectControl
					value={ days }
					options={ [
						{ label: __( 'Last 7 days', 'blaze-ai-discovery-for-woocommerce' ), value: '7' },
						{ label: __( 'Last 30 days', 'blaze-ai-discovery-for-woocommerce' ), value: '30' },
						{ label: __( 'Last 90 days', 'blaze-ai-discovery-for-woocommerce' ), value: '90' },
					] }
					onChange={ setDays }
				/>
			</div>

			{ /* Summary cards */ }
			<div style={ { display: 'grid', gridTemplateColumns: 'repeat(3, 1fr)', gap: 16, marginBottom: 24 } }>
				<Card>
					<CardBody style={ { padding: 24 } }>
						<h2 style={ { fontSize: 36, margin: '0 0 4px' } }>{ summary?.total_visits ?? 0 }</h2>
						<p style={ { color: '#757575', margin: 0, fontSize: 14 } }>
							{ __( 'AI-Referred Visits', 'blaze-ai-discovery-for-woocommerce' ) }
						</p>
					</CardBody>
				</Card>
				<Card>
					<CardBody style={ { padding: 24 } }>
						<h2 style={ { fontSize: 36, margin: '0 0 4px' } }>{ summary?.orders?.count ?? 0 }</h2>
						<p style={ { color: '#757575', margin: 0, fontSize: 14 } }>
							{ __( 'AI-Attributed Orders', 'blaze-ai-discovery-for-woocommerce' ) }
						</p>
					</CardBody>
				</Card>
				<Card>
					<CardBody style={ { padding: 24 } }>
						<h2 style={ { fontSize: 36, margin: '0 0 4px' } }>
							{ new Intl.NumberFormat( undefined, { style: 'currency', currency: window.blazeaid?.currency || 'USD' } )
								.format( summary?.orders?.revenue ?? 0 ) }
						</h2>
						<p style={ { color: '#757575', margin: 0, fontSize: 14 } }>
							{ __( 'AI-Attributed Revenue', 'blaze-ai-discovery-for-woocommerce' ) }
						</p>
					</CardBody>
				</Card>
			</div>

			{ /* Store health row */ }
			<div style={ { display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 16, marginBottom: 16 } }>
				{ /* AI Readiness Score */ }
				<Card>
					<CardBody style={ { padding: 20, display: 'flex', alignItems: 'center', gap: 16 } }>
						<div style={ {
							fontSize: 32,
							fontWeight: 'bold',
							width: 56,
							height: 56,
							borderRadius: '50%',
							display: 'flex',
							alignItems: 'center',
							justifyContent: 'center',
							background: ( storeScore?.average ?? 0 ) >= 70 ? '#d4edda' : ( storeScore?.average ?? 0 ) >= 40 ? '#fff3cd' : '#f8d7da',
							color: ( storeScore?.average ?? 0 ) >= 70 ? '#155724' : ( storeScore?.average ?? 0 ) >= 40 ? '#856404' : '#721c24',
							flexShrink: 0,
						} }>
							{ Math.round( storeScore?.average ?? 0 ) }
						</div>
						<div>
							<p style={ { margin: 0, fontWeight: 600 } }>
								{ __( 'Store AI Readiness', 'blaze-ai-discovery-for-woocommerce' ) }
							</p>
							<p style={ { margin: '4px 0 0', color: '#757575', fontSize: 13 } }>
								{ storeScore
									? `${ storeScore.scored_products } / ${ storeScore.total_products } ${ __( 'products scored', 'blaze-ai-discovery-for-woocommerce' ) }`
									: __( 'Not yet scored', 'blaze-ai-discovery-for-woocommerce' )
								}
								{ ' \u2014 ' }
								<a href="admin.php?page=blazeaid-products">{ __( 'View details', 'blaze-ai-discovery-for-woocommerce' ) }</a>
							</p>
						</div>
					</CardBody>
				</Card>

				{ /* Audit Summary */ }
				<Card>
					<CardBody style={ { padding: 20, display: 'flex', alignItems: 'center', gap: 16 } }>
						{ audit?.results ? ( () => {
							const warnings = audit.results.filter( ( c ) => c.status === 'warning' ).length;
							const fails = audit.results.filter( ( c ) => c.status === 'fail' ).length;
							const issues = warnings + fails;
							const iconBg = fails > 0 ? '#f8d7da' : warnings > 0 ? '#fff3cd' : '#d4edda';
							const iconColor = fails > 0 ? '#721c24' : warnings > 0 ? '#856404' : '#155724';
							const icon = fails > 0 ? '\u2717' : warnings > 0 ? '\u26A0' : '\u2713';
							return (
								<>
									<div style={ {
										fontSize: 24,
										width: 56,
										height: 56,
										borderRadius: '50%',
										display: 'flex',
										alignItems: 'center',
										justifyContent: 'center',
										background: iconBg,
										color: iconColor,
										flexShrink: 0,
									} }>
										{ icon }
									</div>
									<div>
										<p style={ { margin: 0, fontWeight: 600 } }>
											{ issues > 0
												? `${ issues } ${ issues === 1
													? __( 'issue detected', 'blaze-ai-discovery-for-woocommerce' )
													: __( 'issues detected', 'blaze-ai-discovery-for-woocommerce' ) }`
												: __( 'All checks passed', 'blaze-ai-discovery-for-woocommerce' )
											}
										</p>
										<p style={ { margin: '4px 0 0', color: '#757575', fontSize: 13 } }>
											{ `${ audit.results.length } ${ __( 'readiness checks', 'blaze-ai-discovery-for-woocommerce' ) }` }
											{ ' \u2014 ' }
											<a href="admin.php?page=blazeaid-audit">{ __( 'View full report', 'blaze-ai-discovery-for-woocommerce' ) }</a>
										</p>
									</div>
								</>
							);
						} )() : (
							<>
								<div style={ {
									fontSize: 24,
									width: 56,
									height: 56,
									borderRadius: '50%',
									display: 'flex',
									alignItems: 'center',
									justifyContent: 'center',
									background: '#f0f0f0',
									color: '#757575',
									flexShrink: 0,
								} }>?</div>
								<div>
									<p style={ { margin: 0, fontWeight: 600 } }>{ __( 'Store Audit', 'blaze-ai-discovery-for-woocommerce' ) }</p>
									<p style={ { margin: '4px 0 0', color: '#757575', fontSize: 13 } }>
										<a href="admin.php?page=blazeaid-audit">{ __( 'Run your first audit', 'blaze-ai-discovery-for-woocommerce' ) }</a>
									</p>
								</div>
							</>
						) }
					</CardBody>
				</Card>
			</div>

			{ /* Platform breakdown */ }
			<div style={ { display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 16 } }>
				<Card>
					<CardHeader>
						<h3 style={ { margin: 0 } }>{ __( 'Visits by Platform', 'blaze-ai-discovery-for-woocommerce' ) }</h3>
					</CardHeader>
					<CardBody>
						{ summary?.platforms?.length ? (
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
									{ summary.platforms.map( ( p ) => (
										<tr key={ p.platform }>
											<td style={ { padding: '8px 0', textTransform: 'capitalize' } }>
												{ p.platform.replace( '_', ' ' ) }
											</td>
											<td style={ { textAlign: 'right', padding: '8px 0' } }>
												{ p.count }
											</td>
										</tr>
									) ) }
								</tbody>
							</table>
						) : (
							<p style={ { color: '#757575' } }>
								{ __( 'No AI traffic detected yet. Data will appear here as visitors arrive from AI platforms.', 'blaze-ai-discovery-for-woocommerce' ) }
							</p>
						) }
					</CardBody>
				</Card>

				<Card>
					<CardHeader>
						<h3 style={ { margin: 0 } }>{ __( 'Top Products', 'blaze-ai-discovery-for-woocommerce' ) }</h3>
					</CardHeader>
					<CardBody>
						{ products.length ? (
							<table style={ { width: '100%', borderCollapse: 'collapse' } }>
								<thead>
									<tr>
										<th style={ { textAlign: 'left', padding: '8px 0', borderBottom: '1px solid #ddd' } }>
											{ __( 'Product', 'blaze-ai-discovery-for-woocommerce' ) }
										</th>
										<th style={ { textAlign: 'right', padding: '8px 0', borderBottom: '1px solid #ddd' } }>
											{ __( 'AI Visits', 'blaze-ai-discovery-for-woocommerce' ) }
										</th>
									</tr>
								</thead>
								<tbody>
									{ products.map( ( p ) => (
										<tr key={ p.product_id }>
											<td style={ { padding: '8px 0' } }>
												<a href={ p.url }>{ p.name }</a>
											</td>
											<td style={ { textAlign: 'right', padding: '8px 0' } }>
												{ p.visit_count }
											</td>
										</tr>
									) ) }
								</tbody>
							</table>
						) : (
							<p style={ { color: '#757575' } }>
								{ __( 'No product visits from AI platforms yet.', 'blaze-ai-discovery-for-woocommerce' ) }
							</p>
						) }
					</CardBody>
				</Card>
			</div>

			{ /* Transparency note */ }
			<Card style={ { marginTop: 16 } }>
				<CardBody>
					<p style={ { color: '#757575', fontSize: 13, margin: 0 } }>
						{ __(
							'Industry benchmarks show ~70% of AI traffic arrives without identifiable headers. Your actual AI traffic is likely higher than what we can detect. We track referrer headers, UTM parameters, and URL text fragments to capture as much as possible.',
							'blaze-ai-discovery-for-woocommerce'
						) }
					</p>
				</CardBody>
			</Card>
		</div>
	);
}
