<?php
/**
 * Generates inline JS tracker for wp_footer.
 *
 * Modeled on Independent Analytics: inline script survives page caching,
 * uses requestIdleCallback for zero Core Web Vitals impact, and sends
 * data to a local REST endpoint via fetch with keepalive. Referrer hosts
 * are matched host-anchored (the server re-derives the platform anyway),
 * and a stale signature from a long-cached page is retried once with the
 * fresh one the endpoint hands back.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Attribution;

defined( 'ABSPATH' ) || exit;

class InlineTracker {

	/**
	 * Output the inline tracking script in wp_footer.
	 */
	public static function render(): void {
		// Don't track admin/preview/REST requests.
		if ( is_admin() || is_preview() || defined( 'REST_REQUEST' ) ) {
			return;
		}

		$payload   = self::build_payload();
		$signature = PayloadSignature::generate( $payload );

		$config = [
			'endpoint'    => esc_url_raw( rest_url( 'blazeaid/v1/track' ) ),
			'referrerMap' => Platforms::js_referrer_map(),
			'utmMap'      => Platforms::js_utm_map(),
			'payload'     => $payload,
			'signature'   => $signature,
		];

		wp_print_inline_script_tag( self::get_js( $config ), [ 'id' => 'blazeaid-tracker' ] );
	}

	/**
	 * Build the server-side payload embedded in each page.
	 *
	 * @return array
	 */
	private static function build_payload(): array {
		$payload = [
			'url' => self::get_current_url(),
		];

		// Add product ID if on a product page.
		if ( function_exists( 'is_product' ) && is_product() ) {
			$payload['product_id'] = get_the_ID();
		}

		return $payload;
	}

	/**
	 * Get the current page URL.
	 */
	private static function get_current_url(): string {
		$scheme = is_ssl() ? 'https' : 'http';
		$host   = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';

		return $scheme . '://' . $host . $uri;
	}

	/**
	 * Generate the inline JavaScript.
	 *
	 * @param array $config Configuration to embed.
	 * @return string JavaScript code.
	 */
	private static function get_js( array $config ): string {
		$json = wp_json_encode( $config ); // Default flags escape "/" so the inline script cannot be terminated early.

		return '(function(){' .
			'var c=' . $json . ';' .
			'(window.requestIdleCallback||function(cb){setTimeout(cb,1)})(function(){' .
			'if(navigator.webdriver||/bot|crawler|spider|crawling/i.test(navigator.userAgent))return;' .
			'var ref=document.referrer||\'\';' .
			'var params=new URLSearchParams(window.location.search);' .
			'var hash=window.location.hash||\'\';' .
			'var platform=null;var method=null;' .
			// Host-anchored referrer match: exact host or a subdomain of it, plus the path prefix when the pattern has one.
			'var refHost=\'\',refPath=\'/\';' .
			'if(ref){try{var u=new URL(ref);refHost=(u.hostname||\'\').toLowerCase();refPath=u.pathname||\'/\';}catch(e){}}' .
			'if(refHost){var rm=c.referrerMap;for(var d in rm){var i=d.indexOf(\'/\');var dh=i===-1?d:d.slice(0,i);var dp=i===-1?\'\':d.slice(i);' .
			'if((refHost===dh||refHost.slice(-(dh.length+1))===\'.\'+dh)&&(!dp||refPath.indexOf(dp)===0)){platform=rm[d];method=\'referrer\';break;}}}' .
			'if(!platform){var src=(params.get(\'utm_source\')||\'\').toLowerCase();if(src){var um=c.utmMap;if(um[src]){platform=um[src];method=\'utm\';}}}' .
			'if(!platform&&hash.indexOf(\':~:text=\')!==-1){platform=\'google_ai\';method=\'text_fragment\';}' .
			'if(!platform)return;' .
			'var body={referrer_url:ref||null,platform:platform,detection_method:method,' .
			'utm_source:params.get(\'utm_source\')||null,utm_medium:params.get(\'utm_medium\')||null,' .
			'utm_campaign:params.get(\'utm_campaign\')||null,search_query:params.get(\'q\')||params.get(\'query\')||null,' .
			'payload:c.payload,signature:c.signature};' .
			// fetch first: it returns the response, so a stale signature (page cached past the window) can be re-signed and retried once.
			'var send=function(sig,retry){body.signature=sig;var json=JSON.stringify(body);' .
			'if(window.fetch){fetch(c.endpoint,{method:\'POST\',body:json,headers:{\'Content-Type\':\'application/json\'},keepalive:true})' .
			'.then(function(r){return r.json();}).then(function(d){if(retry&&d&&typeof d.resign===\'string\'&&d.resign){send(d.resign,false);}}).catch(function(){});}' .
			'else if(navigator.sendBeacon){navigator.sendBeacon(c.endpoint,new Blob([json],{type:\'application/json\'}));}' .
			'else{var xhr=new XMLHttpRequest();xhr.open(\'POST\',c.endpoint);xhr.setRequestHeader(\'Content-Type\',\'application/json\');xhr.send(json);}};' .
			'send(c.signature,true);' .
			'var d=new Date();d.setTime(d.getTime()+30*24*60*60*1000);var ex=\'expires=\'+d.toUTCString();' .
			'var sec=(location.protocol===\'https:\')?\';Secure\':\'\';' .
			'document.cookie=\'blazeaid_src=\'+platform+\';\'+ex+\';path=/;SameSite=Lax\'+sec;' .
			'document.cookie=\'blazeaid_ts=\'+Math.floor(Date.now()/1000)+\';\'+ex+\';path=/;SameSite=Lax\'+sec;' .
			'document.cookie=\'blazeaid_lp=\'+encodeURIComponent(window.location.pathname)+\';\'+ex+\';path=/;SameSite=Lax\'+sec;' .
			'});})();';
	}
}
