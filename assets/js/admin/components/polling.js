import { classifyRestError } from './restErrors';

// Every poll in the admin app runs through startPoll(): it stops on a
// 401/403 (the REST API is blocked for this session — polling will not fix
// that), after three consecutive non-JSON or failed responses, and in any
// case at the 20-minute cap. stop() clears the timer, so an unmounting page
// leaves nothing running.

export const POLL_MAX_MS = 20 * 60 * 1000;
export const MAX_CONSECUTIVE_FAILURES = 3;

/**
 * @param {Object}   options
 * @param {Function} options.request          Returns a promise of the next payload (an apiFetch call).
 * @param {Function} options.onData           Called with every successful payload.
 * @param {Function} options.isDone           Given the payload, true ends the poll (reason 'done').
 * @param {number}   options.intervalMs       Delay between polls.
 * @param {number}   [options.firstDelayMs]   Delay before the first poll (default: intervalMs).
 * @param {number}   [options.slowAfterMs]    After this long, call onSlow once and switch to slowIntervalMs.
 * @param {number}   [options.slowIntervalMs] Slower interval after slowAfterMs.
 * @param {Function} [options.onSlow]         Called once when slowAfterMs passes.
 * @param {number}   [options.maxMs]          Hard cap (default POLL_MAX_MS, never above it).
 * @param {Function} [options.onStop]         Called with the reason when the poll ends on its own: done | timeout | auth | unexpected | network.
 * @return {Function} stop() — cancels the poll (onStop is not called).
 */
export function startPoll( {
	request,
	onData,
	isDone,
	intervalMs,
	firstDelayMs,
	slowAfterMs,
	slowIntervalMs,
	onSlow,
	maxMs,
	onStop,
} ) {
	const cap = Math.min( POLL_MAX_MS, typeof maxMs === 'number' && maxMs > 0 ? maxMs : POLL_MAX_MS );
	const startedAt = Date.now();
	let timer = null;
	let stopped = false;
	let slowNotified = false;
	let failures = 0;
	let lastFailure = null;

	const stop = () => {
		stopped = true;
		if ( timer ) {
			clearTimeout( timer );
			timer = null;
		}
	};

	const end = ( reason ) => {
		stop();
		if ( onStop ) {
			onStop( reason );
		}
	};

	const schedule = () => {
		if ( stopped ) {
			return;
		}
		const elapsed = Date.now() - startedAt;
		if ( elapsed >= cap ) {
			end( 'timeout' );
			return;
		}
		let delay = intervalMs;
		if ( typeof slowAfterMs === 'number' && elapsed >= slowAfterMs ) {
			if ( ! slowNotified ) {
				slowNotified = true;
				if ( onSlow ) {
					onSlow();
				}
			}
			delay = slowIntervalMs || intervalMs;
		}
		timer = setTimeout( tick, delay );
	};

	const tick = () => {
		timer = null;
		if ( stopped ) {
			return;
		}
		Promise.resolve()
			.then( request )
			.then( ( data ) => {
				if ( stopped ) {
					return;
				}
				failures = 0;
				lastFailure = null;
				if ( onData ) {
					onData( data );
				}
				if ( isDone && isDone( data ) ) {
					end( 'done' );
					return;
				}
				schedule();
			} )
			.catch( ( err ) => {
				if ( stopped ) {
					return;
				}
				const kind = classifyRestError( err );
				if ( kind === 'auth' ) {
					end( 'auth' );
					return;
				}
				if ( kind === 'not_found' ) {
					// A legitimate "nothing yet" (GET /audit before the first run).
					failures = 0;
					schedule();
					return;
				}
				failures += 1;
				lastFailure = kind;
				if ( failures >= MAX_CONSECUTIVE_FAILURES ) {
					end( lastFailure === 'network' ? 'network' : 'unexpected' );
					return;
				}
				schedule();
			} );
	};

	timer = setTimeout( tick, typeof firstDelayMs === 'number' ? firstDelayMs : intervalMs );

	return stop;
}

// The REST-error kind a poll stop reason maps to, or null for done/timeout.
export const stopReasonToErrorKind = ( reason ) => {
	switch ( reason ) {
		case 'auth':
			return 'auth';
		case 'unexpected':
			return 'html';
		case 'network':
			return 'network';
		default:
			return null;
	}
};
