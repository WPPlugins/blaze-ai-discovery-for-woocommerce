import { render } from '@wordpress/element';
import Dashboard from './pages/Dashboard';
import Products from './pages/Products';
import Audit from './pages/Audit';
import Feed from './pages/Feed';

const pages = {
	'blazeaid': Dashboard,
	'blazeaid-products': Products,
	'blazeaid-audit': Audit,
	'blazeaid-feed': Feed,
};

const root = document.getElementById( 'blazeaid-root' );
if ( root ) {
	const currentPage = window.blazeaid?.currentPage || 'blazeaid';
	const PageComponent = pages[ currentPage ] || Dashboard;
	render( <PageComponent />, root );
}
