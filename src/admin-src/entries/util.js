import { __, sprintf } from '@wordpress/i18n';

export const STATUS = {
	new: { label: __( 'New', 'formume' ), pill: 'new' },
	reviewed: { label: __( 'Reviewed', 'formume' ), pill: 'mute' },
	done: { label: __( 'Done', 'formume' ), pill: 'ok', icon: 'done' },
	partial: { label: __( 'Partial', 'formume' ), pill: 'warn', icon: 'partial' },
	spam: { label: __( 'Spam', 'formume' ), pill: 'bad', icon: 'spam' },
	trash: { label: __( 'Trash', 'formume' ), pill: 'mute', icon: 'trash' },
};

// "4 min", "2 h", "Yesterday", "Mon", "12 Oct" — short, like the mockup's list.
export function ago( iso, now = Date.now() ) {
	const t = new Date( iso ).getTime();
	const s = Math.max( 0, Math.round( ( now - t ) / 1000 ) );
	if ( s < 60 ) {
		return __( 'now', 'formume' );
	}
	if ( s < 3600 ) {
		return sprintf( /* translators: %d: minutes. */ __( '%d min', 'formume' ), Math.floor( s / 60 ) );
	}
	const d = new Date( t );
	const today = new Date( now );
	const days = Math.round( ( new Date( today.toDateString() ) - new Date( d.toDateString() ) ) / 86400000 );
	if ( days === 0 ) {
		return sprintf( /* translators: %d: hours. */ __( '%d h', 'formume' ), Math.floor( s / 3600 ) );
	}
	if ( days === 1 ) {
		return __( 'Yesterday', 'formume' );
	}
	if ( days < 7 ) {
		return d.toLocaleDateString( [], { weekday: 'short' } );
	}
	return d.toLocaleDateString( [], { day: 'numeric', month: 'short', year: d.getFullYear() === today.getFullYear() ? undefined : 'numeric' } );
}

export function when( iso ) {
	return new Date( iso ).toLocaleString( [], { dateStyle: 'medium', timeStyle: 'short' } );
}

// "2 min 14 s".
export function duration( sec ) {
	const m = Math.floor( sec / 60 );
	const s = sec % 60;
	return m ? sprintf( /* translators: 1: minutes, 2: seconds. */ __( '%1$d min %2$d s', 'formume' ), m, s ) : sprintf( /* translators: %d: seconds. */ __( '%d s', 'formume' ), s );
}
