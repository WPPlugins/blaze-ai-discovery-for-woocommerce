import { render } from '@wordpress/element';
import Dashboard from './pages/Dashboard';
import Products from './pages/Products';
import Audit from './pages/Audit';
import Feed from './pages/Feed';
import Visibility from './pages/Visibility';

const pages = {
	'blazeaid': Dashboard,
	'blazeaid-products': Products,
	'blazeaid-audit': Audit,
	'blazeaid-feed': Feed,
	'blazeaid-visibility': Visibility,
};

const root = document.getElementById( 'blazeaid-root' );
if ( root ) {
	const currentPage = window.blazeaid?.currentPage || 'blazeaid';
	const PageComponent = pages[ currentPage ] || Dashboard;
	render( <PageComponent />, root );
}
