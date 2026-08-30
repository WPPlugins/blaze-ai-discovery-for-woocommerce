import { useState } from '@wordpress/element';
import { Button, Notice } from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';

export const fetchJobsHealth = () => apiFetch( { path: '/blazeaid/v1/jobs/health' } ).catch( () => null );

export const runJobsNow = () => apiFetch( { path: '/blazeaid/v1/jobs/run-now', method: 'POST' } );

const AUDIT_HOOK = 'blazeaid_run_audit';

// "3 minutes", "2 hours", "1 day" — coarse, for "queued X ago".
const formatAge = ( seconds ) => {
	const s = Math.max( 0, Number( seconds ) || 0 );
	if ( s < 3600 ) {
		const m = Math.max( 1, Math.round( s / 60 ) );
		/* translators: %d: number of minutes */
		return sprintf( _n( '%d minute', '%d minutes', m, 'blaze-ai-discovery-for-woocommerce' ), m );
	}
	if ( s < 86400 ) {
		const h = Math.round( s / 3600 );
		/* translators: %d: number of hours */
		return sprintf( _n( '%d hour', '%d hours', h, 'blaze-ai-discovery-for-woocommerce' ), h );
	}
	const d = Math.round( s / 86400 );
	/* translators: %d: number of days */
	return sprintf( _n( '%d day', '%d days', d, 'blaze-ai-discovery-for-woocommerce' ), d );
};

// audit.run_at is a UTC MySQL datetime; failed.at is unix seconds.
const auditRunAtSeconds = ( audit ) => {
	if ( ! audit || ! audit.run_at ) {
		return 0;
	}
	const t = Date.parse( String( audit.run_at ).replace( ' ', 'T' ) + 'Z' );
	return Number.isFinite( t ) ? t / 1000 : 0;
};

/**
 * The most recent failed audit action, when it is newer than the last audit
 * result (an older failure followed by a good run is not worth a notice).
 */
export const auditFailure = ( health, audit ) => {
	const failed = ( health?.failed || [] ).find( ( f ) => f && f.hook === AUDIT_HOOK );
	if ( ! failed ) {
		return null;
	}
	return ( failed.at || 0 ) > auditRunAtSeconds( audit ) ? failed : null;
};

// "N other tasks": the site-wide backlog minus our own due actions; "200+" stays as is.
const otherTasks = ( health ) => {
	const past = health?.past_due;
	if ( typeof past === 'number' ) {
		return Math.max( 0, past - ( health.pending_due || 0 ) );
	}
	return past || 0;
};

/**
 * Warns when the background queue is not moving (our oldest pending action
 * is older than five minutes) or the last audit action failed. Dismissible
 * once per page view. Renders nothing when there is nothing to say.
 *
 * @param {Object}   props
 * @param {Object}   props.health     GET /jobs/health payload (or null).
 * @param {Object}   props.audit      Latest audit (or null) — decides whether a failure is news.
 * @param {Function} props.onRunNow   Called after POST /jobs/run-now resolves (refetch results).
 * @param {Function} props.onRunAudit Forced inline audit run (failure branch). Optional.
 */
export default function JobsHealthNotice( { health, audit, onRunNow, onRunAudit } ) {
	const [ dismissed, setDismissed ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ result, setResult ] = useState( null );

	if ( ! health || dismissed ) {
		return null;
	}

	const failure = onRunAudit ? auditFailure( health, audit ) : null;
	if ( ! failure && ! health.stuck ) {
		return null;
	}

	const runQueue = () => {
		setBusy( true );
		setResult( null );
		runJobsNow()
			.then( ( r ) => {
				setResult( r || {} );
				if ( onRunNow ) {
					onRunNow( r );
				}
			} )
			.catch( () => setResult( { error: true } ) )
			.finally( () => setBusy( false ) );
	};

	const runAudit = () => {
		setBusy( true );
		Promise.resolve( onRunAudit() ).finally( () => setBusy( false ) );
	};

	let text;
	if ( failure ) {
		text = failure.message
			? sprintf(
				/* translators: %s: the Action Scheduler log line for the failed action */
				__( 'The last background audit failed: %s', 'blaze-ai-discovery-for-woocommerce' ),
				failure.message
			)
			: __( 'The last background audit failed.', 'blaze-ai-discovery-for-woocommerce' );
	} else {
		const others = otherTasks( health );
		const age = formatAge( health.oldest_pending_age_s );
		let queued;
		if ( typeof others === 'string' ) {
			// Capped backlog, e.g. "200+".
			queued = sprintf(
				/* translators: 1: how long ago, e.g. "13 minutes"; 2: capped number of other past-due tasks, e.g. "200+" */
				__( 'queued %1$s ago; %2$s other tasks are waiting', 'blaze-ai-discovery-for-woocommerce' ),
				age,
				others
			);
		} else if ( others > 0 ) {
			queued = sprintf(
				/* translators: 1: how long ago, e.g. "13 minutes"; 2: number of other past-due tasks */
				_n(
					'queued %1$s ago; %2$d other task is waiting',
					'queued %1$s ago; %2$d other tasks are waiting',
					others,
					'blaze-ai-discovery-for-woocommerce'
				),
				age,
				others
			);
		} else {
			queued = sprintf(
				/* translators: %s: how long ago, e.g. "13 minutes" */
				__( 'queued %s ago', 'blaze-ai-discovery-for-woocommerce' ),
				age
			);
		}
		const why = health.wp_cron_disabled
			? __( 'WP-Cron is disabled on this site (DISABLE_WP_CRON); jobs run only from a server cron.', 'blaze-ai-discovery-for-woocommerce' )
			: __( 'WP-Cron runs only when the site gets visits, so on quiet or shared hosts this can take a while.', 'blaze-ai-discovery-for-woocommerce' );
		text = sprintf(
			/* translators: 1: "queued 13 minutes ago; 48 other tasks are waiting"; 2: the sentence explaining why */
			__( "Your site's background job queue hasn't run Blaze AI Discovery's tasks yet (%1$s). %2$s", 'blaze-ai-discovery-for-woocommerce' ),
			queued,
			why
		);
	}

	let outcome = null;
	if ( result && result.error ) {
		outcome = __( 'Could not run the queue — try again or use the link.', 'blaze-ai-discovery-for-woocommerce' );
	} else if ( result ) {
		const ran = result.processed || 0;
		const due = result.remaining_due || 0;
		outcome = sprintf(
			/* translators: %d: number of tasks processed */
			_n( 'Ran %d task', 'Ran %d tasks', ran, 'blaze-ai-discovery-for-woocommerce' ),
			ran
		) + '; ' + sprintf(
			/* translators: %d: number of tasks still due */
			_n( '%d task still due.', '%d tasks still due.', due, 'blaze-ai-discovery-for-woocommerce' ),
			due
		);
	}

	return (
		<div style={ { display: 'grid', gap: 12, marginBottom: 16 } }>
			<Notice status="warning" onRemove={ () => setDismissed( true ) } className="blazeaid-jobs-health">
				<div style={ { display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap' } }>
					<span style={ { flex: 1, minWidth: 0 } }>
						{ text }
						{ outcome && <span style={ { display: 'block', marginTop: 4, color: '#555' } }>{ outcome }</span> }
					</span>
					<Button variant="primary" onClick={ failure ? runAudit : runQueue } isBusy={ busy } disabled={ busy }>
						{ __( 'Run now', 'blaze-ai-discovery-for-woocommerce' ) }
					</Button>
					{ health.faq_url && (
						<a href={ health.faq_url } target="_blank" rel="noreferrer">
							{ __( 'How to fix', 'blaze-ai-discovery-for-woocommerce' ) }
						</a>
					) }
				</div>
			</Notice>
		</div>
	);
}
