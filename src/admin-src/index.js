import { createRoot } from '@wordpress/element';
import App from './App';
import './admin.css';
import './builder.css';
import './entries.css';

// Render once the page has loaded, so add-ons loaded after this script (Formume Pro) have registered their parts.
function start() {
	const root = document.getElementById( 'formume-admin' );
	if ( root ) {
		createRoot( root ).render( <App data={ window.formumeAdmin || {} } /> );
	}
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', start );
} else {
	start();
}
