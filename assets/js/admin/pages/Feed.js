import { useState, useEffect } from '@wordpress/element';
import { Card, CardHeader, CardBody, Button, Spinner } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';

export default function Feed() {
	const [ status, setStatus ] = useState( null );
	const [ validation, setValidation ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	const [ generating, setGenerating ] = useState( false );

	useEffect( () => {
		setLoading( true );
		Promise.all( [
			apiFetch( { path: '/blazeaid/v1/feed/status' } ),
			apiFetch( { path: '/blazeaid/v1/feed/validate' } ),
		] ).then( ( [ s, v ] ) => {
			setStatus( s );
			setValidation( v );
			setLoading( false );
		} ).catch( () => setLoading( false ) );
	}, [] );

	const generateFeed = () => {
		setGenerating( true );
		apiFetch( { path: '/blazeaid/v1/feed/generate', method: 'POST' } )
			.then( ( data ) => {
				setStatus( data );
				setGenerating( false );
			} )
			.catch( () => setGenerating( false ) );
	};

	if ( loading ) {
		return (
			<div style={ { padding: 40, textAlign: 'center' } }>
				<Spinner />
			</div>
		);
	}

	return (
		<div style={ { maxWidth: 900, margin: '20px auto' } }>
			<h1>{ __( 'ChatGPT Merchant Feed', 'blaze-ai-discovery-for-woocommerce' ) }</h1>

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
						</div>
						<div style={ { display: 'flex', gap: 8 } }>
							<Button variant="primary" onClick={ generateFeed } disabled={ generating }>
								{ generating ? __( 'Generating…', 'blaze-ai-discovery-for-woocommerce' ) : __( 'Generate Feed', 'blaze-ai-discovery-for-woocommerce' ) }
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
					{ validation ? (
						<div>
							<p>
								<span style={ { color: '#00a32a', fontWeight: 600 } }>{ validation.valid } { __( 'valid', 'blaze-ai-discovery-for-woocommerce' ) }</span>
								{ validation.invalid > 0 && (
									<span style={ { color: '#d63638', fontWeight: 600, marginLeft: 16 } }>{ validation.invalid } { __( 'invalid', 'blaze-ai-discovery-for-woocommerce' ) }</span>
								) }
							</p>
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
