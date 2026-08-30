import { Card, CardHeader, CardBody, Notice } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

// Renders the server-defined display payload (docs/api/visibility.md).
// Every string in the payload has already passed wp_kses in
// PayloadSanitizer (allowlist a[href|rel|target] strong em p br), URLs are
// https-only and unknown block types have been dropped. The renderer still
// ignores anything it does not recognise so a newer service payload degrades
// to "render what we know" rather than breaking the page.


const chipColors = ( status ) => {
	switch ( status ) {
		case 'pass': return { color: '#155724', bg: '#d4edda', border: '#8fd19e' };
		case 'warning': return { color: '#856404', bg: '#fff3cd', border: '#ffe08a' };
		case 'fail': return { color: '#721c24', bg: '#f8d7da', border: '#f1aeb5' };
		default: return { color: '#50575e', bg: '#f0f0f1', border: '#c3c4c7' };
	}
};

const chipStatusClass = ( status ) =>
	[ 'pass', 'warning', 'fail' ].includes( status ) ? status : 'unknown';

const formatNumber = ( value ) =>
	typeof value === 'number' && Number.isFinite( value )
		? new Intl.NumberFormat().format( value )
		: String( value ?? '' );

// Trend line for a stat: ▲ / ▼ / no arrow, plus the server's delta_label.
export function StatDelta( { delta, deltaLabel } ) {
	const hasDelta = typeof delta === 'number' && Number.isFinite( delta );
	if ( ! hasDelta && ! deltaLabel ) {
		return null;
	}
	let arrow = '';
	let color = '#757575';
	if ( hasDelta && delta > 0 ) {
		arrow = '▲ ';
		color = '#00a32a';
	} else if ( hasDelta && delta < 0 ) {
		arrow = '▼ ';
		color = '#d63638';
	}
	return (
		<p style={ { margin: '4px 0 0', fontSize: 13, color } }>
			{ hasDelta && (
				<span>
					{ arrow }
					{ formatNumber( Math.abs( delta ) ) }
				</span>
			) }
			{ hasDelta && deltaLabel ? ' ' : '' }
			{ deltaLabel && <span style={ { color: '#757575' } }>{ deltaLabel }</span> }
		</p>
	);
}

function StatBlock( { block } ) {
	return (
		<div style={ { padding: '4px 0' } }>
			<div style={ { fontSize: 32, fontWeight: 'bold', lineHeight: 1.2 } }>
				{ formatNumber( block.value ) }
			</div>
			<p style={ { margin: '4px 0 0', color: '#757575', fontSize: 14 } }>{ block.label }</p>
			<StatDelta delta={ block.delta } deltaLabel={ block.delta_label } />
		</div>
	);
}

function TableBlock( { block } ) {
	const columns = Array.isArray( block.columns ) ? block.columns : [];
	const rows = Array.isArray( block.rows ) ? block.rows : [];
	if ( ! columns.length && ! rows.length ) {
		return null;
	}
	const cellStyle = ( value, isHeader ) => ( {
		textAlign: typeof value === 'number' ? 'right' : 'left',
		padding: '8px 12px 8px 0',
		borderBottom: isHeader ? '1px solid #ddd' : '1px solid #f0f0f1',
		whiteSpace: 'nowrap',
	} );
	// Header alignment follows the first row's cell type so numeric columns line up.
	const firstRow = rows[ 0 ] || [];
	return (
		<div style={ { overflowX: 'auto' } }>
			<table style={ { width: '100%', borderCollapse: 'collapse' } }>
				{ columns.length > 0 && (
					<thead>
						<tr>
							{ columns.map( ( column, i ) => (
								<th key={ i } style={ cellStyle( firstRow[ i ], true ) }>{ column }</th>
							) ) }
						</tr>
					</thead>
				) }
				<tbody>
					{ rows.map( ( row, r ) => (
						<tr key={ r }>
							{ ( Array.isArray( row ) ? row : [] ).map( ( cell, c ) => (
								<td key={ c } style={ cellStyle( cell, false ) }>
									{ typeof cell === 'number' ? formatNumber( cell ) : cell }
								</td>
							) ) }
						</tr>
					) ) }
				</tbody>
			</table>
		</div>
	);
}

function ListBlock( { block } ) {
	const items = Array.isArray( block.items ) ? block.items : [];
	if ( ! items.length ) {
		return null;
	}
	return (
		<ul style={ { margin: '4px 0', paddingLeft: 18 } }>
			{ items.map( ( item, i ) => (
				<li key={ i } style={ { marginBottom: 4 } }>
					{ item.url ? (
						<a href={ item.url } target="_blank" rel="noopener noreferrer">{ item.text }</a>
					) : (
						item.text
					) }
				</li>
			) ) }
		</ul>
	);
}

function ChipsBlock( { block } ) {
	const items = Array.isArray( block.items ) ? block.items : [];
	if ( ! items.length ) {
		return null;
	}
	return (
		<div style={ { display: 'flex', flexWrap: 'wrap', gap: 6 } }>
			{ items.map( ( item, i ) => {
				const status = chipStatusClass( item.status );
				const colors = chipColors( status );
				return (
					<span
						key={ i }
						className={ `blazeaid-chip blazeaid-chip--${ status }` }
						style={ {
							display: 'inline-flex',
							alignItems: 'center',
							padding: '2px 8px',
							borderRadius: 12,
							fontSize: 12,
							lineHeight: '18px',
							color: colors.color,
							background: colors.bg,
							border: `1px solid ${ colors.border }`,
						} }
					>
						{ item.label }
					</span>
				);
			} ) }
		</div>
	);
}

function TextBlock( { block } ) {
	if ( ! block.html ) {
		return null;
	}
	// dangerouslySetInnerHTML is acceptable here ONLY because the PHP side
	// (Cloud\PayloadSanitizer) has already run this string through wp_kses
	// with the contract allowlist (a[href|rel|target] strong em p br) before
	// it was cached and served by the REST controller. Never render raw
	// service output through this path.
	return (
		<div
			className="blazeaid-payload-text"
			style={ { fontSize: 13, color: '#50575e' } }
			dangerouslySetInnerHTML={ { __html: block.html } }
		/>
	);
}

// Group consecutive `stat` blocks so they render side by side; every other block stands alone.
export function groupBlocks( blocks ) {
	const groups = [];
	( Array.isArray( blocks ) ? blocks : [] ).forEach( ( block ) => {
		const last = groups[ groups.length - 1 ];
		if ( block && block.type === 'stat' ) {
			if ( last && last.kind === 'stats' ) {
				last.items.push( block );
			} else {
				groups.push( { kind: 'stats', items: [ block ] } );
			}
			return;
		}
		groups.push( { kind: 'block', block } );
	} );
	return groups;
}

export function PayloadBlock( { block } ) {
	if ( ! block || typeof block !== 'object' ) {
		return null;
	}
	switch ( block.type ) {
		case 'stat': return <StatBlock block={ block } />;
		case 'table': return <TableBlock block={ block } />;
		case 'list': return <ListBlock block={ block } />;
		case 'chips': return <ChipsBlock block={ block } />;
		case 'text': return <TextBlock block={ block } />;
		default: return null;
	}
}

const noticeStatus = ( level ) =>
	[ 'info', 'warning', 'error' ].includes( level ) ? level : 'info';

export function PayloadNotices( { notices } ) {
	const list = Array.isArray( notices ) ? notices : [];
	if ( ! list.length ) {
		return null;
	}
	return (
		<div style={ { display: 'grid', gap: 12, marginBottom: 16 } }>
			{ list.map( ( notice, i ) => (
				<Notice key={ i } status={ noticeStatus( notice.level ) } isDismissible={ false }>
					{ notice.text }
					{ notice.link && notice.link.url && (
						<>
							{ ' ' }
							<a href={ notice.link.url } target="_blank" rel="noopener noreferrer">
								{ notice.link.label || notice.link.url }
							</a>
						</>
					) }
				</Notice>
			) ) }
		</div>
	);
}

export default function PayloadRenderer( { payload } ) {
	if ( ! payload || typeof payload !== 'object' ) {
		return null;
	}
	const sections = Array.isArray( payload.sections ) ? payload.sections : [];

	return (
		<div className="blazeaid-payload">
			<PayloadNotices notices={ payload.notices } />
			{ sections.map( ( section, s ) => {
				const blocks = Array.isArray( section.blocks ) ? section.blocks : [];
				return (
					<Card key={ section.id || s } style={ { marginBottom: 16 } }>
						<CardHeader>
							<h3 style={ { margin: 0 } }>
								{ section.title || __( 'Untitled section', 'blaze-ai-discovery-for-woocommerce' ) }
							</h3>
						</CardHeader>
						<CardBody>
							{ blocks.length ? (
								groupBlocks( blocks ).map( ( group, g, all ) => (
									<div key={ g } style={ { marginBottom: g < all.length - 1 ? 16 : 0 } }>
										{ group.kind === 'stats' ? (
											// Consecutive stat blocks share one row (e.g. mentions + AI search volume).
											<div style={ { display: 'flex', flexWrap: 'wrap', gap: '16px 48px' } }>
												{ group.items.map( ( block, i ) => (
													<div key={ i } style={ { minWidth: 160 } }>
														<PayloadBlock block={ block } />
													</div>
												) ) }
											</div>
										) : (
											<PayloadBlock block={ group.block } />
										) }
									</div>
								) )
							) : (
								<p style={ { color: '#757575', margin: 0 } }>
									{ __( 'No data for this period.', 'blaze-ai-discovery-for-woocommerce' ) }
								</p>
							) }
						</CardBody>
					</Card>
				);
			} ) }
		</div>
	);
}
