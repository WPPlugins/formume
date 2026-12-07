import { __ } from '@wordpress/i18n';
import { EXT } from '../extensions';

// Mirrors Fields\Types::FREE in PHP (type => kind). The server cleans everything again; this only drives the UI.
export const KIND = {
	text: 'text', textarea: 'long', email: 'text', phone: 'text', number: 'number', url: 'text', name: 'name', address: 'address',
	date: 'text', time: 'text', select: 'one', multiselect: 'many', radio: 'one', checkbox: 'many', country: 'one', imagechoice: 'one',
	rating: 'rating', slider: 'number', color: 'text', consent: 'consent', file: 'file', hidden: 'text', calculation: 'calc', heading: 'layout', content: 'layout', divider: 'layout',
};

// Translatable names (the icon source keeps English labels for the mockups only).
export const TYPE_LABEL = {
	text: __( 'Single line', 'formume' ), textarea: __( 'Paragraph', 'formume' ), email: __( 'Email', 'formume' ), phone: __( 'Phone', 'formume' ),
	number: __( 'Number', 'formume' ), url: __( 'Website', 'formume' ), name: __( 'Name', 'formume' ), address: __( 'Address', 'formume' ),
	date: __( 'Date', 'formume' ), time: __( 'Time', 'formume' ), select: __( 'Dropdown', 'formume' ), multiselect: __( 'Multi-select', 'formume' ),
	radio: __( 'Radio buttons', 'formume' ), checkbox: __( 'Checkboxes', 'formume' ), country: __( 'Country', 'formume' ), imagechoice: __( 'Image choice', 'formume' ),
	rating: __( 'Rating', 'formume' ), slider: __( 'Slider', 'formume' ), color: __( 'Colour', 'formume' ), consent: __( 'Consent', 'formume' ),
	file: __( 'File upload', 'formume' ), hidden: __( 'Hidden value', 'formume' ), heading: __( 'Heading', 'formume' ), content: __( 'Content block', 'formume' ),
	divider: __( 'Divider', 'formume' ), step: __( 'Step break', 'formume' ),
	nps: __( 'Net Promoter Score', 'formume' ), likert: __( 'Likert scale', 'formume' ), matrix: __( 'Choice grid', 'formume' ), ranking: __( 'Ranking', 'formume' ),
	richtext: __( 'Rich text editor', 'formume' ), calculation: __( 'Calculation', 'formume' ), payment: __( 'Payment', 'formume' ), product: __( 'Product', 'formume' ),
	total: __( 'Total', 'formume' ), coupon: __( 'Coupon', 'formume' ), signature: __( 'Signature', 'formume' ), repeater: __( 'Repeater', 'formume' ),
	appointment: __( 'Appointment', 'formume' ), places: __( 'Address lookup', 'formume' ),
};
// Add-on field types (Formume Pro) join the same tables.
Object.entries( EXT.fields ).forEach( ( [ type, def ] ) => {
	KIND[ type ] = def.kind || 'text';
	if ( def.label ) {
		TYPE_LABEL[ type ] = def.label;
	}
} );

export const GROUP_LABEL = {
	Basic: __( 'Basic', 'formume' ), Choices: __( 'Choices', 'formume' ), Advanced: __( 'Advanced', 'formume' ), Layout: __( 'Layout', 'formume' ),
	Surveys: __( 'Surveys', 'formume' ), Payments: __( 'Payments', 'formume' ), 'Pro advanced': __( 'More Pro fields', 'formume' ),
};

// Widths offered in the inspector (12-column grid).
export const WIDTHS = [ [ 3, '¼' ], [ 4, '⅓' ], [ 6, '½' ], [ 8, '⅔' ], [ 9, '¾' ], [ 12, __( 'Full', 'formume' ) ] ];

// Short answers sit two to a row after Auto-order; long ones take the full width.
const SHORT = [ 'text', 'email', 'phone', 'number', 'url', 'date', 'time', 'select', 'country', 'color', 'multiselect', 'slider' ];

export const isLayout = ( f ) => KIND[ f.type ] === 'layout';
export const hasOptions = ( f ) => [ 'one', 'many' ].includes( KIND[ f.type ] ) && f.type !== 'country';

export function newId( prefix, taken ) {
	let id;
	do {
		id = prefix + Math.random().toString( 36 ).slice( 2, 8 );
	} while ( taken.includes( id ) );
	return id;
}

// A new field with sensible starting settings.
export function makeField( type, label, step, taken ) {
	const f = { id: newId( 'f_', taken ), type, label, step, cols: 12, required: false, help: '' };
	if ( [ 'text', 'long', 'number' ].includes( KIND[ type ] ) ) {
		Object.assign( f, { placeholder: '', default: '', readonly: false } );
	}
	if ( hasOptions( f ) ) {
		f.options = [ 1, 2, 3 ].map( ( n ) => {
			/* translators: %d: option number. */
			const l = __( 'Option %d', 'formume' ).replace( '%d', n );
			return { value: l, label: l };
		} );
	}
	if ( KIND[ type ] === 'number' ) {
		Object.assign( f, { min: type === 'slider' ? 0 : null, max: type === 'slider' ? 100 : null, stepBy: 1 } );
	}
	if ( type === 'rating' ) {
		f.max = 5;
	}
	if ( type === 'hidden' ) {
		Object.assign( f, { source: 'static', key: '' } );
	}
	if ( type === 'calculation' ) {
		Object.assign( f, { formula: '', decimals: 2, prefix: '', suffix: '' } );
		delete f.required;
	}
	if ( type === 'heading' ) {
		f.level = 3;
	}
	if ( type === 'content' ) {
		f.html = __( 'Add a short note for your visitors.', 'formume' );
	}
	if ( type === 'consent' ) {
		f.label = __( 'I agree to be contacted about this request.', 'formume' );
		f.required = true;
	}
	if ( type === 'file' ) {
		Object.assign( f, { accept: 'documents', maxMb: 5, max: 1 } );
	}
	if ( SHORT.includes( type ) ) {
		f.cols = 6;
	}
	if ( EXT.fields[ type ] && EXT.fields[ type ].make ) {
		Object.assign( f, EXT.fields[ type ].make() );
	}
	return f;
}

/**
 * Auto-order: inside each step, and between headings/dividers/content blocks (which stay where they are),
 * short answers are paired side by side and long ones take a full row. The order people chose is kept as far as
 * possible: a short field only moves up to fill the empty half next to another short field.
 * Fields marked "side by side on phones" keep their width. Returns a new fields array.
 */
export function autoOrder( fields, steps ) {
	const out = [];
	for ( const step of steps ) {
		const inStep = fields.filter( ( f ) => f.step === step.id );
		let segment = [];
		const flush = () => {
			const pool = segment.map( ( f ) => ( { ...f, cols: SHORT.includes( f.type ) || f.mobileHalf ? 6 : 12 } ) );
			while ( pool.length ) {
				const f = pool.shift();
				out.push( f );
				if ( f.cols === 6 ) {
					const mate = pool.findIndex( ( g ) => g.cols === 6 );
					if ( mate === -1 ) {
						f.cols = 12; // A lonely short field takes the whole row.
					} else {
						out.push( pool.splice( mate, 1 )[ 0 ] );
					}
				}
			}
			segment = [];
		};
		for ( const f of inStep ) {
			if ( isLayout( f ) ) {
				flush();
				out.push( { ...f, cols: 12 } );
			} else {
				segment.push( f );
			}
		}
		flush();
	}
	// Fields whose step no longer exists keep their place at the end (the server moves them to the first step).
	return out.concat( fields.filter( ( f ) => ! steps.some( ( s ) => s.id === f.step ) ) );
}

// Smart-rule operators, worded as the rest of a sentence ("If Budget … is more than 500").
export const OPS = {
	is: __( 'is', 'formume' ),
	is_not: __( 'is not', 'formume' ),
	contains: __( 'contains', 'formume' ),
	starts_with: __( 'starts with', 'formume' ),
	empty: __( 'is empty', 'formume' ),
	not_empty: __( 'is answered', 'formume' ),
	gt: __( 'is more than', 'formume' ),
	lt: __( 'is less than', 'formume' ),
	checked: __( 'is ticked', 'formume' ),
};
export const NO_VALUE = [ 'empty', 'not_empty', 'checked' ];

// Which operators make sense for a field.
export function opsFor( f ) {
	const kind = KIND[ f.type ];
	if ( kind === 'consent' ) {
		return [ 'checked', 'empty' ];
	}
	if ( [ 'one', 'many' ].includes( kind ) ) {
		return [ 'is', 'is_not', 'empty', 'not_empty' ];
	}
	if ( [ 'number', 'rating', 'calc' ].includes( kind ) ) {
		return [ 'is', 'is_not', 'gt', 'lt', 'empty', 'not_empty' ];
	}
	return [ 'is', 'is_not', 'contains', 'starts_with', 'empty', 'not_empty' ];
}

// Fields a condition can look at (not layout pieces, not files).
export const canTest = ( f ) => ! isLayout( f ) && KIND[ f.type ] !== 'file';

/**
 * Removes conditions that point at fields which no longer exist, then empty groups and rules,
 * and rules whose target field is gone. Mirrors what the server's schema cleaner does.
 */
export function pruneRules( rules, fieldIds, stepIds ) {
	const prune = ( g ) => {
		const items = g.items
			.map( ( it ) => ( it.items ? prune( it ) : it ) )
			.filter( ( it ) => it && ( it.items ? it.items.length : fieldIds.includes( it.field ) ) );
		return items.length ? { ...g, items } : null;
	};
	return ( rules || [] )
		.filter( ( r ) => r.target.kind === 'submit' || ( r.target.kind === 'field' ? fieldIds : stepIds ).includes( r.target.id ) )
		.map( ( r ) => ( { ...r, when: prune( r.when ) } ) )
		.filter( ( r ) => r.when );
}

// Moves a field to a new index inside its step's slice of the array, or to another step.
export function moveField( fields, id, toStep, beforeId ) {
	const f = fields.find( ( x ) => x.id === id );
	if ( ! f ) {
		return fields;
	}
	const rest = fields.filter( ( x ) => x.id !== id );
	const moved = { ...f, step: toStep };
	let at = beforeId ? rest.findIndex( ( x ) => x.id === beforeId ) : -1;
	if ( at === -1 ) {
		// End of the target step.
		const lastInStep = rest.map( ( x ) => x.step ).lastIndexOf( toStep );
		at = lastInStep === -1 ? rest.length : lastInStep + 1;
	}
	rest.splice( at, 0, moved );
	return rest;
}

// ---- Design: WCAG contrast (same maths as Front\Design.php).
function lum( hex ) {
	const h = /^#([0-9a-f]{6})$/i.exec( hex || '' );
	if ( ! h ) {
		return 1;
	}
	const c = [ 0, 2, 4 ].map( ( i ) => parseInt( h[ 1 ].slice( i, i + 2 ), 16 ) / 255 ).map( ( v ) => ( v <= 0.03928 ? v / 12.92 : Math.pow( ( v + 0.055 ) / 1.055, 2.4 ) ) );
	return 0.2126 * c[ 0 ] + 0.7152 * c[ 1 ] + 0.0722 * c[ 2 ];
}
export function contrast( a, b ) {
	const x = lum( a );
	const y = lum( b );
	return Math.round( ( ( Math.max( x, y ) + 0.05 ) / ( Math.min( x, y ) + 0.05 ) ) * 100 ) / 100;
}
// Button text the form will use on this accent (white, or near-black when white reads badly).
export const textOn = ( accent ) => ( contrast( accent, '#ffffff' ) >= 4.5 ? '#ffffff' : '#0b1020' );

// ---- Accessibility check while building: plain-language tips, each pointing at a field.
export function a11yIssues( config ) {
	const out = [];
	config.fields.forEach( ( f ) => {
		if ( isLayout( f ) || f.type === 'hidden' ) {
			return;
		}
		const label = ( f.label || '' ).trim();
		const ph = ( f.placeholder || '' ).trim();
		if ( ! label ) {
			out.push( { field: f.id, level: 'bad', key: ph ? 'placeholder' : 'label' } );
		} else if ( ph && ph.toLowerCase() === label.toLowerCase() ) {
			out.push( { field: f.id, level: 'warn', key: 'same' } );
		}
		if ( hasOptions( f ) && ( f.options || [] ).length < 2 && f.type !== 'checkbox' ) {
			out.push( { field: f.id, level: 'warn', key: 'choices' } );
		}
		if ( f.type === 'imagechoice' && ( f.options || [] ).some( ( o ) => ! ( o.label || '' ).trim() ) ) {
			out.push( { field: f.id, level: 'bad', key: 'alt' } );
		}
	} );
	const accent = config.design && config.design.accent;
	if ( accent && contrast( accent, '#ffffff' ) < 3 ) {
		out.push( { field: '', level: 'warn', key: 'accent' } );
	}
	return out;
}

// Calculation formula, the same rules as calc() in assets/form/form.js and Fields\Calc in PHP.
// Returns null for a broken formula. Field references take their numbers from `values` (missing = 0).
export function numberOf( v ) {
	if ( v === true ) {
		return 1;
	}
	if ( typeof v === 'number' ) {
		return v;
	}
	if ( Array.isArray( v ) ) {
		return v.reduce( ( s, x ) => s + numberOf( String( x ) ), 0 );
	}
	if ( typeof v !== 'string' ) {
		return 0;
	}
	const m = v.replace( /(\d),(\d{3})(?!\d)/g, '$1$2' ).match( /-?\d+(?:[.,]\d+)?/ );
	return m ? parseFloat( m[ 0 ].replace( ',', '.' ) ) : 0;
}

export function calc( formula, values ) {
	const t = [];
	const s = String( formula );
	for ( let i = 0; i < s.length; ) {
		const c = s[ i ];
		let m;
		if ( c === ' ' ) {
			i++;
		} else if ( '+-*/()'.includes( c ) ) {
			t.push( c );
			i++;
		} else if ( c === '{' ) {
			const end = s.indexOf( '}', i );
			if ( end < 0 ) {
				return null;
			}
			const id = s.slice( i + 1, end );
			t.push( Object.prototype.hasOwnProperty.call( values, id ) ? numberOf( values[ id ] ) : 0 );
			i = end + 1;
		} else if ( ( m = /^(\d+(?:\.\d+)?|\.\d+)/.exec( s.slice( i ) ) ) ) {
			t.push( parseFloat( m[ 0 ] ) );
			i += m[ 0 ].length;
		} else {
			return null;
		}
	}
	let p = 0;
	const unit = () => {
		const k = t[ p ];
		if ( typeof k === 'number' ) {
			p++;
			return k;
		}
		if ( k === '-' || k === '+' ) {
			p++;
			const u = unit();
			return u === null ? null : ( k === '-' ? -u : u );
		}
		if ( k === '(' ) {
			p++;
			const v = sum(); // eslint-disable-line no-use-before-define
			if ( v === null || t[ p ] !== ')' ) {
				return null;
			}
			p++;
			return v;
		}
		return null;
	};
	const product = () => {
		let l = unit();
		while ( l !== null && ( t[ p ] === '*' || t[ p ] === '/' ) ) {
			const op = t[ p++ ];
			const r = unit();
			if ( r === null ) {
				return null;
			}
			l = op === '*' ? l * r : ( r === 0 ? 0 : l / r );
		}
		return l;
	};
	const sum = () => {
		let l = product();
		while ( l !== null && ( t[ p ] === '+' || t[ p ] === '-' ) ) {
			const op = t[ p++ ];
			const r = product();
			if ( r === null ) {
				return null;
			}
			l = op === '+' ? l + r : l - r;
		}
		return l;
	};
	if ( ! t.length ) {
		return null;
	}
	const out = sum();
	return out !== null && p === t.length && isFinite( out ) ? out : null;
}
