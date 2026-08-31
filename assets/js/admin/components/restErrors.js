import { __ } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';

// apiFetch rejects with the parsed JSON body of a non-2xx response
// ({ code, message, data: { status } }), with { code: 'invalid_json' } when
// the body is not JSON (an HTML error page, a PHP notice before the JSON,
// a bot challenge), and with { code: 'fetch_error' } when the request never
// got a response. None of these mean "the background job has not run yet",
// which is what the pages used to assume.

export const AUTH_CODES = [ 'rest_forbidden', 'rest_cookie_invalid_nonce', 'rest_not_logged_in', 'rest_forbidden_context' ];

/**
 * Classify an apiFetch rejection.
 *
 * @param {*} err The rejection.
 * @return {'auth'|'html'|'network'|'not_found'|'other'} Kind.
 */
export const classifyRestError = ( err ) => {
	if ( ! err || typeof err !== 'object' ) {
		return 'other';
	}
	const status = Number( err.data && err.data.status );
	const code = typeof err.code === 'string' ? err.code : '';
	if ( status === 401 || status === 403 || AUTH_CODES.includes( code ) ) {
		return 'auth';
	}
	if ( code === 'invalid_json' ) {
		return 'html';
	}
	if ( code === 'fetch_error' ) {
		return 'network';
	}
	if ( status === 404 ) {
		return 'not_found';
	}
	return 'other';
};

export const REST_BLOCKED_MESSAGE = __(
	'Your session expired or a security plugin is blocking the WordPress REST API for logged-in requests — reload the page.',
	'blaze-ai-discovery-for-woocommerce'
);

export const UNEXPECTED_RESPONSE_MESSAGE = __(
	"Unexpected response from your site's REST API (not JSON — a firewall page, a maintenance page or a PHP error printed before the data). Reload the page; if it keeps happening, check the site's error log.",
	'blaze-ai-discovery-for-woocommerce'
);

export const NETWORK_MESSAGE = __(
	'Could not reach your site. Check your connection and reload the page.',
	'blaze-ai-discovery-for-woocommerce'
);

/**
 * The sentence to show for an error kind, or null when it is not worth a notice.
 *
 * @param {string} kind classifyRestError() result.
 * @return {string|null} Message.
 */
export const restErrorMessage = ( kind ) => {
	switch ( kind ) {
		case 'auth':
			return REST_BLOCKED_MESSAGE;
		case 'html':
		case 'other':
			return UNEXPECTED_RESPONSE_MESSAGE;
		case 'network':
			return NETWORK_MESSAGE;
		default:
			return null;
	}
};

/**
 * A non-dismissible error notice for a REST failure kind; renders nothing
 * for kinds that are not errors (not_found).
 *
 * @param {Object} props
 * @param {string} props.kind classifyRestError() result.
 */
export default function RestErrorNotice( { kind } ) {
	const message = restErrorMessage( kind );
	if ( ! message ) {
		return null;
	}
	return (
		<div style={ { display: 'grid', gap: 12, marginBottom: 16 } }>
			<Notice status="error" isDismissible={ false } className="blazeaid-rest-error">
				{ message }
			</Notice>
		</div>
	);
}
