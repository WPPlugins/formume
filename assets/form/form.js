/**
 * Formume visitor form: asks for a security token on first touch, checks answers, sends them without a page reload,
 * and shows fixes or the thank-you message. Vanilla JS, no dependencies. Readable source (not minified).
 * Events: formume:ready, formume:beforesubmit (cancelable), formume:submitted.
 */
( function () {
	'use strict';

	var t = window.formumeForm || {};

	/*
	 * Smart rules in the browser. Mirrors Rules\Evaluator in PHP; both are tested against test/fixtures/rules.json.
	 * Returns { fields: [...hidden field ids], steps: [...hidden step ids], submit: bool }.
	 */
	function lower( s ) {
		return String( s ).trim().toLowerCase();
	}
	function asList( v ) {
		if ( v === true ) {
			return [ '1' ];
		}
		if ( v === null || v === undefined || v === false ) {
			return [ '' ];
		}
		if ( Array.isArray( v ) ) {
			return v.length ? v.map( lower ) : [ '' ];
		}
		if ( typeof v === 'object' ) {
			return [ lower( Object.keys( v ).map( function ( k ) { return v[ k ]; } ).filter( Boolean ).join( ' ' ) ) ];
		}
		return [ lower( v ) ];
	}
	function num( s ) {
		s = String( s ).replace( / /g, '' ).replace( /,/g, '.' );
		return s !== '' && ! isNaN( s ) && isFinite( s ) ? parseFloat( s ) : null;
	}
	function test( c, values ) {
		var list = asList( values[ c.field ] );
		var want = lower( c.value );
		var empty = ! list.some( function ( s ) { return s !== ''; } );
		switch ( c.op ) {
			case 'empty': return empty;
			case 'not_empty':
			case 'checked': return ! empty;
			case 'is': return list.indexOf( want ) > -1;
			case 'is_not': return list.indexOf( want ) === -1;
			case 'contains': return want !== '' && list.some( function ( s ) { return s.indexOf( want ) > -1; } );
			case 'starts_with': return want !== '' && list.some( function ( s ) { return s.indexOf( want ) === 0; } );
			case 'gt':
			case 'lt':
				var a = num( list[ 0 ] );
				var b = num( want );
				if ( a === null || b === null ) {
					return false;
				}
				return c.op === 'gt' ? a > b : a < b;
		}
		return false;
	}
	function group( g, values ) {
		var any = g.match === 'any';
		for ( var i = 0; i < g.items.length; i++ ) {
			var ok = g.items[ i ].items ? group( g.items[ i ], values ) : test( g.items[ i ], values );
			if ( any && ok ) {
				return true;
			}
			if ( ! any && ! ok ) {
				return false;
			}
		}
		return ! any;
	}
	function isHidden( rules, kind, id, values ) {
		var hasShow = false;
		var shown = false;
		for ( var i = 0; i < rules.length; i++ ) {
			var r = rules[ i ];
			if ( r.target.kind !== kind || ( kind !== 'submit' && r.target.id !== id ) ) {
				continue;
			}
			var yes = group( r.when, values );
			if ( r.action === 'hide' && yes ) {
				return true;
			}
			if ( r.action === 'show' ) {
				hasShow = true;
				shown = shown || yes;
			}
		}
		return hasShow && ! shown;
	}
	function hidden( spec, values ) {
		var state = { fields: [], steps: [], submit: false };
		for ( var pass = 0; pass < 10; pass++ ) {
			var seen = {};
			Object.keys( values ).forEach( function ( k ) {
				seen[ k ] = state.fields.indexOf( k ) > -1 ? '' : values[ k ];
			} );
			var next = { fields: [], steps: [], submit: isHidden( spec.rules, 'submit', '', seen ) };
			spec.steps.forEach( function ( s ) {
				var sid = typeof s === 'string' ? s : s.id;
				if ( isHidden( spec.rules, 'step', sid, seen ) ) {
					next.steps.push( sid );
				}
			} );
			spec.fields.forEach( function ( f ) {
				if ( next.steps.indexOf( f.step ) > -1 || isHidden( spec.rules, 'field', f.id, seen ) ) {
					next.fields.push( f.id );
				}
			} );
			if ( JSON.stringify( next ) === JSON.stringify( state ) ) {
				break;
			}
			state = next;
		}
		return state;
	}
	/*
	 * Calculation fields. Mirrors Fields\Calc in PHP: numbers, {field} references, + - * / and brackets only.
	 */
	function numberOf( v ) {
		if ( v === true ) {
			return 1;
		}
		if ( typeof v === 'number' ) {
			return v;
		}
		if ( Array.isArray( v ) ) {
			return v.reduce( function ( s, x ) { return s + numberOf( String( x ) ); }, 0 );
		}
		if ( typeof v !== 'string' ) {
			return 0;
		}
		var m = v.replace( /(\d),(\d{3})(?!\d)/g, '$1$2' ).match( /-?\d+(?:[.,]\d+)?/ );
		return m ? parseFloat( m[ 0 ].replace( ',', '.' ) ) : 0;
	}
	function calc( formula, values ) {
		var t = [];
		var s = String( formula );
		for ( var i = 0; i < s.length; ) {
			var c = s[ i ];
			var m;
			if ( c === ' ' ) {
				i++;
			} else if ( '+-*/()'.indexOf( c ) > -1 ) {
				t.push( c );
				i++;
			} else if ( c === '{' ) {
				var end = s.indexOf( '}', i );
				if ( end < 0 ) {
					return null;
				}
				var fid = s.slice( i + 1, end );
				t.push( Object.prototype.hasOwnProperty.call( values, fid ) ? numberOf( values[ fid ] ) : 0 );
				i = end + 1;
			} else if ( ( m = /^(\d+(?:\.\d+)?|\.\d+)/.exec( s.slice( i ) ) ) ) {
				t.push( parseFloat( m[ 0 ] ) );
				i += m[ 0 ].length;
			} else {
				return null;
			}
		}
		var p = 0;
		function unit() {
			var k = t[ p ];
			if ( typeof k === 'number' ) {
				p++;
				return k;
			}
			if ( k === '-' || k === '+' ) {
				p++;
				var u = unit();
				return u === null ? null : ( k === '-' ? -u : u );
			}
			if ( k === '(' ) {
				p++;
				var v = sum();
				if ( v === null || t[ p ] !== ')' ) {
					return null;
				}
				p++;
				return v;
			}
			return null;
		}
		function product() {
			var l = unit();
			while ( l !== null && ( t[ p ] === '*' || t[ p ] === '/' ) ) {
				var op = t[ p++ ];
				var r = unit();
				if ( r === null ) {
					return null;
				}
				l = op === '*' ? l * r : ( r === 0 ? 0 : l / r );
			}
			return l;
		}
		function sum() {
			var l = product();
			while ( l !== null && ( t[ p ] === '+' || t[ p ] === '-' ) ) {
				var op = t[ p++ ];
				var r = product();
				if ( r === null ) {
					return null;
				}
				l = op === '+' ? l + r : l - r;
			}
			return l;
		}
		if ( ! t.length ) {
			return null;
		}
		var out = sum();
		return out !== null && p === t.length && isFinite( out ) ? out : null;
	}

	window.formume = window.formume || {};
	window.formume.rules = { hidden: hidden };
	window.formume.calc = calc;
	window.formume.fieldValues = window.formume.fieldValues || {};

	function fire( form, name, detail, cancelable ) {
		var ev = new CustomEvent( name, { bubbles: true, cancelable: !! cancelable, detail: detail } );
		return form.dispatchEvent( ev );
	}

	function fieldValue( box ) {
		var type = box.getAttribute( 'data-type' );
		// Add-on fields (Formume Pro) read their own answers: window.formume.fieldValues[ type ] = function ( box ) {…}.
		var own = window.formume && window.formume.fieldValues && window.formume.fieldValues[ type ];
		if ( typeof own === 'function' ) {
			return own( box );
		}
		var inputs = box.querySelectorAll( 'input, select, textarea' );
		if ( type === 'name' || type === 'address' ) {
			var parts = {};
			inputs.forEach( function ( i ) {
				var m = i.name.match( /\[(\w+)\]$/ );
				if ( m ) {
					parts[ m[ 1 ] ] = i.value.trim();
				}
			} );
			return parts;
		}
		if ( type === 'checkbox' ) {
			return [].filter.call( inputs, function ( i ) { return i.checked; } ).map( function ( i ) { return i.value; } );
		}
		if ( type === 'multiselect' ) {
			return [].filter.call( inputs[ 0 ].options, function ( o ) { return o.selected; } ).map( function ( o ) { return o.value; } );
		}
		if ( type === 'radio' || type === 'imagechoice' || type === 'rating' ) {
			var on = box.querySelector( 'input:checked' );
			return on ? on.value : '';
		}
		if ( type === 'consent' ) {
			return inputs[ 0 ].checked ? '1' : '';
		}
		if ( type === 'file' ) {
			return ( box.fmFiles || [] ).filter( function ( x ) { return x.state === 'done'; } ).map( function ( x ) { return x.ticket; } );
		}
		if ( type === 'calculation' ) {
			return typeof box.fmCalc === 'number' ? box.fmCalc : '';
		}
		// A slider or colour picker always shows a value; it only counts as an answer once the visitor moved it.
		if ( ( type === 'slider' || type === 'color' ) && ! box.hasAttribute( 'data-touched' ) ) {
			return '';
		}
		if ( inputs[ 0 ] && inputs[ 0 ].hasAttribute( 'data-iso' ) ) {
			return inputs[ 0 ].getAttribute( 'data-iso' ); // Our date / time picker.
		}
		return inputs[ 0 ] ? inputs[ 0 ].value.trim() : '';
	}

	function hiddenValue( input ) {
		var src = input.getAttribute( 'data-source' );
		var key = input.getAttribute( 'data-key' );
		if ( src === 'url' && key ) {
			return new URLSearchParams( window.location.search ).get( key ) || input.value;
		}
		if ( src === 'page' ) {
			return window.location.href;
		}
		return input.value;
	}

	function isEmpty( v ) {
		if ( Array.isArray( v ) ) {
			return v.length === 0;
		}
		if ( v && typeof v === 'object' ) {
			return Object.keys( v ).every( function ( k ) { return ! v[ k ]; } );
		}
		return v === '' || v === null || v === undefined;
	}

	function clientError( box, value ) {
		var type = box.getAttribute( 'data-type' );
		var required = !! box.querySelector( '[required], [aria-required="true"]' );
		if ( required && isEmpty( value ) ) {
			if ( type === 'consent' ) {
				return t.consent;
			}
			if ( type === 'file' ) {
				return t.file;
			}
			// data-choice: an add-on field that is answered by choosing (Formume Pro survey fields).
			return [ 'radio', 'imagechoice', 'select', 'country', 'checkbox', 'multiselect', 'rating' ].indexOf( type ) > -1 || box.hasAttribute( 'data-choice' ) ? t.choose : t.required;
		}
		if ( type === 'email' && value && ! /^[^@\s]+@[^@\s]+\.[a-z]{2,}$/i.test( value ) ) {
			return t.email;
		}
		return '';
	}

	function showError( box, msg ) {
		var e = box.querySelector( '.fm-e' );
		var controls = box.querySelectorAll( 'input, select, textarea' );
		box.classList.toggle( 'fm-has-error', !! msg );
		controls.forEach( function ( c ) {
			if ( msg ) {
				c.setAttribute( 'aria-invalid', 'true' );
			} else {
				c.removeAttribute( 'aria-invalid' );
			}
		} );
		if ( e ) {
			e.textContent = msg || '';
			e.hidden = ! msg;
		}
	}

	function summary( form, errors ) {
		var sum = form.querySelector( '.fm-sum' );
		var ids = Object.keys( errors );
		if ( ! ids.length ) {
			sum.hidden = true;
			sum.textContent = '';
			return;
		}
		sum.textContent = '';
		var p = document.createElement( 'p' );
		p.textContent = t.fix;
		var ul = document.createElement( 'ul' );
		if ( ids.length === 1 && ids[ 0 ] === '_' ) {
			sum.textContent = errors._;
			sum.hidden = false;
			sum.focus();
			return;
		}
		ids.forEach( function ( id ) {
			var box = form.querySelector( '[data-fid="' + id + '"]' );
			var label = box && box.querySelector( '.fm-l, legend, label' );
			var focus = box && box.querySelector( 'input:not([type=hidden]), select, textarea' );
			var li = document.createElement( 'li' );
			var a = document.createElement( 'a' );
			a.href = '#' + ( focus ? focus.id : '' );
			// The visible label only: no required star, no screen-reader-only words.
			var text = id;
			if ( label ) {
				var copy = label.cloneNode( true );
				copy.querySelectorAll( '.fm-req, .fm-sr' ).forEach( function ( n ) { n.remove(); } );
				text = copy.textContent.replace( /\*\s*$/, '' ).trim();
			}
			a.textContent = text + ': ' + errors[ id ];
			a.addEventListener( 'click', function ( ev ) {
				ev.preventDefault();
				if ( focus ) {
					focus.focus();
				}
			} );
			li.appendChild( a );
			ul.appendChild( li );
		} );
		sum.appendChild( p );
		sum.appendChild( ul );
		sum.hidden = false;
		sum.focus();
	}

	var FILE_ICON = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z M14 3v5h5"/></svg>';

	function fmt( s, n ) {
		return String( s || '' ).replace( '%d', n ).replace( '%s', n );
	}
	function humanSize( b ) {
		return b >= 1048576 ? ( Math.round( b / 104857.6 ) / 10 ) + ' MB' : Math.max( 1, Math.round( b / 1024 ) ) + ' KB';
	}
	// Hidden by a rule, or inside a hidden step.
	function isOff( el ) {
		return !! el.closest( '[hidden]' );
	}

	/*
	 * Date and time pickers in the form's own style (desktop and laptop; phones keep their native pickers, which
	 * are better there). The input keeps the field's id and label; its value shows the date in words, and
	 * data-iso holds what is sent (YYYY-MM-DD or HH:MM). Keyboard: Enter/Space/Arrow down opens, arrows move,
	 * Page up/down change the month, Enter picks, Escape closes.
	 */
	var LANG = document.documentElement.lang || undefined;
	function pad( n ) {
		return ( n < 10 ? '0' : '' ) + n;
	}
	function isoDate( d ) {
		return d.getFullYear() + '-' + pad( d.getMonth() + 1 ) + '-' + pad( d.getDate() );
	}
	function parseIso( s ) {
		var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec( s || '' );
		return m ? new Date( +m[ 1 ], +m[ 2 ] - 1, +m[ 3 ] ) : null;
	}
	function showDate( s ) {
		var d = parseIso( s );
		return d ? d.toLocaleDateString( LANG, { day: 'numeric', month: 'short', year: 'numeric' } ) : '';
	}
	function showTime( s ) {
		var m = /^(\d{2}):(\d{2})$/.exec( s || '' );
		return m ? new Date( 2000, 0, 1, +m[ 1 ], +m[ 2 ] ).toLocaleTimeString( LANG, { hour: 'numeric', minute: '2-digit' } ) : '';
	}
	function setupPicker( input ) {
		var isDate = input.type === 'date';
		var box = input.closest( '.fm-f' );
		var pop = null;
		var view = null; // First day of the month shown.
		input.type = 'text';
		input.readOnly = true;
		input.classList.add( 'fm-pickin' );
		input.setAttribute( 'aria-haspopup', 'dialog' );
		input.setAttribute( 'aria-expanded', 'false' );
		input.setAttribute( 'autocomplete', 'off' );
		input.fmSet = function ( v, quiet ) {
			v = v || '';
			input.setAttribute( 'data-iso', v );
			input.value = isDate ? showDate( v ) : showTime( v );
			if ( ! quiet ) {
				input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
		};
		input.fmSet( input.value, true );

		function close( focus ) {
			if ( ! pop ) {
				return;
			}
			pop.remove();
			pop = null;
			input.setAttribute( 'aria-expanded', 'false' );
			document.removeEventListener( 'mousedown', outside, true );
			if ( focus ) {
				input.focus();
			}
		}
		function outside( e ) {
			if ( pop && ! pop.contains( e.target ) && e.target !== input ) {
				close( false );
			}
		}
		function pick( v ) {
			input.fmSet( v );
			close( true );
		}
		function button( cls, text, label ) {
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = cls;
			b.textContent = text;
			if ( label ) {
				b.setAttribute( 'aria-label', label );
			}
			return b;
		}

		function drawMonth( focusIso ) {
			pop.innerHTML = '';
			var head = document.createElement( 'div' );
			head.className = 'fm-cal-h';
			var prev = button( 'fm-cal-nav', '‹', t.prevMonth );
			var next = button( 'fm-cal-nav', '›', t.nextMonth );
			var title = document.createElement( 'b' );
			title.setAttribute( 'aria-live', 'polite' );
			title.textContent = view.toLocaleDateString( LANG, { month: 'long', year: 'numeric' } );
			prev.addEventListener( 'click', function () { move( -1 ); } );
			next.addEventListener( 'click', function () { move( 1 ); } );
			head.appendChild( prev );
			head.appendChild( title );
			head.appendChild( next );
			pop.appendChild( head );

			var grid = document.createElement( 'div' );
			grid.className = 'fm-cal-g';
			grid.setAttribute( 'role', 'grid' );
			var week = new Date( 2024, 0, 1 ); // A Monday.
			for ( var w = 0; w < 7; w++ ) {
				var wd = document.createElement( 'span' );
				wd.className = 'fm-cal-wd';
				wd.setAttribute( 'aria-hidden', 'true' );
				wd.textContent = new Date( week.getFullYear(), 0, 1 + w ).toLocaleDateString( LANG, { weekday: 'narrow' } );
				grid.appendChild( wd );
			}
			var lead = ( view.getDay() + 6 ) % 7;
			for ( var l = 0; l < lead; l++ ) {
				grid.appendChild( document.createElement( 'span' ) );
			}
			var today = isoDate( new Date() );
			var chosen = input.getAttribute( 'data-iso' );
			var days = new Date( view.getFullYear(), view.getMonth() + 1, 0 ).getDate();
			var target = null;
			for ( var d = 1; d <= days; d++ ) {
				var date = new Date( view.getFullYear(), view.getMonth(), d );
				var iso = isoDate( date );
				var b = button( 'fm-cal-d', String( d ), date.toLocaleDateString( LANG, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' } ) );
				b.setAttribute( 'data-iso', iso );
				b.tabIndex = -1;
				if ( iso === today ) {
					b.classList.add( 'is-today' );
				}
				if ( iso === chosen ) {
					b.classList.add( 'is-on' );
					b.setAttribute( 'aria-pressed', 'true' );
				}
				if ( iso === focusIso ) {
					target = b;
				}
				grid.appendChild( b );
			}
			grid.addEventListener( 'click', function ( e ) {
				var b2 = e.target.closest( '.fm-cal-d' );
				if ( b2 ) {
					pick( b2.getAttribute( 'data-iso' ) );
				}
			} );
			pop.appendChild( grid );

			var foot = document.createElement( 'div' );
			foot.className = 'fm-cal-f';
			var todayBtn = button( 'fm-cal-link', t.today );
			var clear = button( 'fm-cal-link', t.clear );
			todayBtn.addEventListener( 'click', function () { pick( today ); } );
			clear.addEventListener( 'click', function () { pick( '' ); } );
			foot.appendChild( clear );
			foot.appendChild( todayBtn );
			pop.appendChild( foot );

			target = target || grid.querySelector( '.fm-cal-d' );
			target.tabIndex = 0;
			target.focus();
		}
		function move( months, keepDay ) {
			var cur = pop.querySelector( '.fm-cal-d[tabindex="0"]' );
			var day = keepDay && cur ? parseIso( cur.getAttribute( 'data-iso' ) ).getDate() : 1;
			view = new Date( view.getFullYear(), view.getMonth() + months, 1 );
			var last = new Date( view.getFullYear(), view.getMonth() + 1, 0 ).getDate();
			drawMonth( isoDate( new Date( view.getFullYear(), view.getMonth(), Math.min( day, last ) ) ) );
		}
		function dateKeys( e ) {
			var cur = e.target.closest( '.fm-cal-d' );
			var step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[ e.key ];
			if ( e.key === 'Escape' ) {
				e.preventDefault();
				close( true );
			} else if ( e.key === 'PageUp' || e.key === 'PageDown' ) {
				e.preventDefault();
				move( e.key === 'PageUp' ? -1 : 1, true );
			} else if ( step && cur ) {
				e.preventDefault();
				var d = parseIso( cur.getAttribute( 'data-iso' ) );
				d.setDate( d.getDate() + step );
				if ( d.getMonth() !== view.getMonth() ) {
					view = new Date( d.getFullYear(), d.getMonth(), 1 );
					drawMonth( isoDate( d ) );
				} else {
					cur.tabIndex = -1;
					var nb = pop.querySelector( '[data-iso="' + isoDate( d ) + '"]' );
					nb.tabIndex = 0;
					nb.focus();
				}
			}
		}

		function drawTimes() {
			var list = document.createElement( 'div' );
			list.className = 'fm-time-l';
			list.setAttribute( 'role', 'listbox' );
			list.setAttribute( 'aria-label', box ? ( box.querySelector( '.fm-l' ) || {} ).textContent || '' : '' );
			var chosen = input.getAttribute( 'data-iso' );
			var near = '09:00'; // Nothing chosen yet: open at the start of a working day.
			var target = null;
			for ( var m = 0; m < 1440; m += 15 ) {
				var v = pad( Math.floor( m / 60 ) ) + ':' + pad( m % 60 );
				var b = button( 'fm-time-o', showTime( v ) );
				b.setAttribute( 'role', 'option' );
				b.setAttribute( 'data-iso', v );
				b.setAttribute( 'aria-selected', v === chosen ? 'true' : 'false' );
				b.tabIndex = -1;
				if ( v === chosen ) {
					b.classList.add( 'is-on' );
				}
				if ( v === ( chosen || near ) ) {
					target = b;
				}
				list.appendChild( b );
			}
			list.addEventListener( 'click', function ( e ) {
				var o = e.target.closest( '.fm-time-o' );
				if ( o ) {
					pick( o.getAttribute( 'data-iso' ) );
				}
			} );
			list.addEventListener( 'keydown', function ( e ) {
				var o = e.target.closest( '.fm-time-o' );
				var step = { ArrowUp: -1, ArrowDown: 1 }[ e.key ];
				if ( e.key === 'Escape' ) {
					e.preventDefault();
					close( true );
				} else if ( step && o ) {
					e.preventDefault();
					var n = step > 0 ? o.nextElementSibling : o.previousElementSibling;
					if ( n ) {
						o.tabIndex = -1;
						n.tabIndex = 0;
						n.focus();
					}
				}
			} );
			pop.appendChild( list );
			var clear = button( 'fm-cal-link fm-time-clear', t.clear );
			clear.addEventListener( 'click', function () { pick( '' ); } );
			pop.appendChild( clear );
			target = target || list.firstChild;
			target.tabIndex = 0;
			list.scrollTop = target.offsetTop - list.clientHeight / 2 + target.offsetHeight / 2;
			target.focus( { preventScroll: true } );
		}

		function open() {
			if ( pop ) {
				return;
			}
			pop = document.createElement( 'div' );
			pop.className = isDate ? 'fm-cal' : 'fm-cal fm-time';
			pop.setAttribute( 'role', 'dialog' );
			pop.setAttribute( 'aria-label', isDate ? t.chooseDate : t.chooseTime );
			input.after( pop );
			// Right under the input (the field box is a flex column, so place it by hand).
			pop.style.top = ( input.offsetTop + input.offsetHeight ) + 'px';
			pop.style.left = input.offsetLeft + 'px';
			input.setAttribute( 'aria-expanded', 'true' );
			document.addEventListener( 'mousedown', outside, true );
			if ( isDate ) {
				var d = parseIso( input.getAttribute( 'data-iso' ) ) || new Date();
				view = new Date( d.getFullYear(), d.getMonth(), 1 );
				pop.addEventListener( 'keydown', dateKeys );
				drawMonth( isoDate( d ) );
			} else {
				drawTimes();
			}
			// Not enough room below the field: open above it instead.
			var r = pop.getBoundingClientRect();
			if ( r.bottom > window.innerHeight - 8 && input.getBoundingClientRect().top > r.height + 16 ) {
				pop.style.top = ( input.offsetTop - pop.offsetHeight - 6 ) + 'px';
				pop.classList.add( 'is-up' );
			}
			pop.addEventListener( 'focusout', function ( e ) {
				if ( pop && e.relatedTarget && ! pop.contains( e.relatedTarget ) && e.relatedTarget !== input ) {
					close( false );
				}
			} );
		}
		input.addEventListener( 'click', function () {
			return pop ? close( true ) : open();
		} );
		input.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown' ) {
				e.preventDefault();
				open();
			} else if ( ( e.key === 'Backspace' || e.key === 'Delete' ) && input.getAttribute( 'data-iso' ) ) {
				e.preventDefault();
				input.fmSet( '' );
			}
		} );
	}

	// For the builder preview: only the pickers, never the sending part.
	window.formume.enhancePickers = function ( root ) {
		if ( root && window.matchMedia && window.matchMedia( '(pointer: fine)' ).matches ) {
			root.querySelectorAll( 'input.fm-i[type=date], input.fm-i[type=time]' ).forEach( setupPicker );
		}
	};

	function setup( form ) {
		var id = form.getAttribute( 'data-fm' );
		var endpoint = form.getAttribute( 'data-endpoint' );
		var token = null;
		var tokenAsk = null;
		var button = form.querySelector( '.fm-send' ) || form.querySelector( '.fm-btn[type=submit]' );
		var live = form.querySelector( '.fm-live' );
		var reachedSteps = []; // For Insights: steps this visitor got to.
		var started = false;
		var track = form.hasAttribute( 'data-track' );
		function beacon( e, extra ) {
			if ( ! track ) {
				return;
			}
			var body = { e: e, t: token || '', p: window.location.pathname };
			Object.keys( extra || {} ).forEach( function ( k ) { body[ k ] = extra[ k ]; } );
			try {
				navigator.sendBeacon( endpoint + 'track/' + id, new Blob( [ JSON.stringify( body ) ], { type: 'application/json' } ) );
			} catch ( err ) {}
		}

		function getToken() {
			if ( ! tokenAsk ) {
				tokenAsk = fetch( endpoint + 'token/' + id, { cache: 'no-store', credentials: 'same-origin' } )
					.then( function ( r ) { return r.json(); } )
					.then( function ( j ) {
						token = j.t || null;
						// The first touch of the form is a "start" (counted once per page view).
						if ( token && ! started ) {
							started = true;
							beacon( 'start' );
						}
						return token;
					} )
					.catch( function () { tokenAsk = null; return null; } );
			}
			return tokenAsk;
		}
		form.addEventListener( 'focusin', getToken, { once: true } );
		form.addEventListener( 'pointerdown', getToken, { once: true } );

		// Phones keep their own date and time pickers; with a mouse or trackpad ours are used.
		if ( window.matchMedia && window.matchMedia( '(pointer: fine)' ).matches ) {
			form.querySelectorAll( 'input.fm-i[type=date], input.fm-i[type=time]' ).forEach( setupPicker );
		}
		form.querySelectorAll( '.fm-range' ).forEach( function ( r ) {
			var out = r.parentNode.querySelector( '.fm-out' );
			r.addEventListener( 'input', function () { out.textContent = r.value; } );
		} );
		form.querySelectorAll( '[data-type=slider], [data-type=color]' ).forEach( function ( box ) {
			var mark = function () { box.setAttribute( 'data-touched', '' ); };
			box.addEventListener( 'input', mark );
			box.addEventListener( 'change', mark );
		} );

		// ---- File upload: each file goes up on its own as soon as it is chosen; the form sends tickets, not files.
		form.querySelectorAll( '[data-type=file]' ).forEach( function ( box ) {
			var input = box.querySelector( '.fm-file-in' );
			var list = box.querySelector( '.fm-files' );
			var drop = box.querySelector( '.fm-drop' );
			var accept = ( box.getAttribute( 'data-accept' ) || '' ).split( ',' ).filter( Boolean );
			var max = parseInt( box.getAttribute( 'data-max' ), 10 ) || 1;
			var maxMb = parseInt( box.getAttribute( 'data-maxmb' ), 10 ) || 5;
			box.fmFiles = [];

			function row( file ) {
				var li = document.createElement( 'li' );
				li.className = 'fm-file';
				li.innerHTML = '<span class="fm-file-ic">' + FILE_ICON + '</span><div class="fm-file-body"><span class="fm-file-name"></span><small class="fm-file-state"></small><div class="fm-pbar"><i></i></div></div><button type="button" class="fm-file-x"><span aria-hidden="true">×</span></button>';
				li.querySelector( '.fm-file-name' ).textContent = file.name;
				li.querySelector( '.fm-file-x' ).setAttribute( 'aria-label', fmt( t.remove, file.name ) );
				list.appendChild( li );
				return li;
			}
			function setState( item, state, text ) {
				item.state = state;
				item.el.setAttribute( 'data-state', state );
				item.el.querySelector( '.fm-file-state' ).textContent = text;
			}
			function add( files ) {
				getToken();
				[].forEach.call( files, function ( file ) {
					var item = { name: file.name, ticket: null, state: 'uploading' };
					item.el = row( file );
					item.el.querySelector( '.fm-file-x' ).addEventListener( 'click', function () {
						if ( item.xhr ) {
							item.xhr.abort();
						}
						box.fmFiles = box.fmFiles.filter( function ( x ) { return x !== item; } );
						item.el.remove();
						input.focus();
					} );
					box.fmFiles.push( item );
					var ext = ( file.name.split( '.' ).pop() || '' ).toLowerCase();
					var good = box.fmFiles.filter( function ( x ) { return x.state !== 'bad'; } ).length;
					if ( good > max ) {
						return setState( item, 'bad', fmt( t.fileMany, max ) );
					}
					if ( accept.length && ( file.name.indexOf( '.' ) === -1 || accept.indexOf( ext ) === -1 ) ) {
						return setState( item, 'bad', t.fileType );
					}
					if ( file.size > maxMb * 1048576 ) {
						return setState( item, 'bad', fmt( t.fileBig, maxMb ) );
					}
					setState( item, 'uploading', humanSize( file.size ) + ' · ' + t.uploadingShort );
					getToken().then( function () {
						var data = new FormData();
						data.append( 'file', file );
						data.append( 'field', box.getAttribute( 'data-fid' ) );
						data.append( 't', token || '' );
						var xhr = new XMLHttpRequest();
						item.xhr = xhr;
						xhr.open( 'POST', endpoint + 'upload/' + id );
						xhr.upload.addEventListener( 'progress', function ( e ) {
							if ( e.lengthComputable ) {
								item.el.querySelector( '.fm-pbar i' ).style.width = Math.round( e.loaded / e.total * 100 ) + '%';
							}
						} );
						xhr.addEventListener( 'load', function () {
							var j = {};
							try {
								j = JSON.parse( xhr.responseText );
							} catch ( e ) {}
							if ( xhr.status === 200 && j.ticket ) {
								item.ticket = j.ticket;
								setState( item, 'done', humanSize( file.size ) + ' · ' + t.uploaded );
								if ( box.classList.contains( 'fm-has-error' ) ) {
									showError( box, '' );
								}
							} else {
								// No JSON = the host's firewall stopped the file before WordPress saw it.
								setState( item, 'bad', j.message || ( xhr.status >= 400 && xhr.status < 500 ? t.fileBlocked : t.network ) );
							}
						} );
						xhr.addEventListener( 'error', function () {
							setState( item, 'bad', t.network );
						} );
						xhr.send( data );
					} );
				} );
				input.value = '';
			}
			input.addEventListener( 'change', function () {
				add( input.files );
			} );
			[ 'dragenter', 'dragover' ].forEach( function ( n ) {
				drop.addEventListener( n, function ( e ) {
					e.preventDefault();
					drop.classList.add( 'is-over' );
				} );
			} );
			[ 'dragleave', 'drop' ].forEach( function ( n ) {
				drop.addEventListener( n, function () {
					drop.classList.remove( 'is-over' );
				} );
			} );
			drop.addEventListener( 'drop', function ( e ) {
				e.preventDefault();
				if ( e.dataTransfer && e.dataTransfer.files.length ) {
					add( e.dataTransfer.files );
				}
			} );
		} );

		// ---- Steps: one at a time with Back and Next; without JavaScript every step shows as one form.
		var steps = [].slice.call( form.querySelectorAll( '.fm-step' ) );
		var current = 0;
		var prog = form.querySelector( '.fm-prog' );
		var back = form.querySelector( '.fm-back' );
		var next = form.querySelector( '.fm-next' );
		var sendRuleHidden = button.hidden;
		function visibleSteps() {
			return steps.filter( function ( s ) { return ! s.hidden; } );
		}
		function showStep( el, moved ) {
			var vis = visibleSteps();
			var at = Math.max( 0, vis.indexOf( el ) );
			steps.forEach( function ( s ) { s.classList.toggle( 'is-current', s === vis[ at ] ); } );
			current = steps.indexOf( vis[ at ] );
			if ( reachedSteps.indexOf( vis[ at ].getAttribute( 'data-sid' ) ) < 0 ) {
				reachedSteps.push( vis[ at ].getAttribute( 'data-sid' ) );
			}
			var last = at === vis.length - 1;
			back.hidden = at === 0;
			next.hidden = last;
			button.hidden = ! last || sendRuleHidden;
			var title = vis[ at ].querySelector( '.fm-step-title' ).textContent;
			var count = fmt( fmt( t.stepOf, at + 1 ).replace( '%2$d', vis.length ).replace( '%1$d', at + 1 ), at + 1 );
			if ( prog ) {
				prog.hidden = false;
				prog.querySelector( '.fm-prog-title' ).textContent = title;
				prog.querySelector( '.fm-prog-count' ).textContent = count;
				prog.querySelector( '.fm-bar i' ).style.width = Math.round( ( at + 1 ) / vis.length * 100 ) + '%';
			}
			if ( moved ) {
				live.textContent = count + ': ' + title;
				vis[ at ].querySelector( '.fm-step-title' ).focus();
				var top = form.getBoundingClientRect().top;
				if ( top < 0 ) {
					form.scrollIntoView( { block: 'start', behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth' } );
				}
			}
		}
		function check( scope ) {
			var values = {};
			var errors = {};
			var busy = false;
			scope.querySelectorAll( 'div[data-fid]' ).forEach( function ( box ) {
				if ( isOff( box ) || box.querySelector( '.fm-heading, .fm-content, .fm-divider' ) ) {
					return;
				}
				var fid = box.getAttribute( 'data-fid' );
				var v = fieldValue( box );
				var err = clientError( box, v );
				if ( box.fmFiles && box.fmFiles.some( function ( x ) { return x.state === 'uploading'; } ) ) {
					err = t.uploading;
					busy = true;
				}
				showError( box, err );
				if ( err ) {
					errors[ fid ] = err;
				}
				values[ fid ] = v;
			} );
			return { values: values, errors: errors, busy: busy };
		}
		if ( steps.length > 1 ) {
			form.classList.add( 'fm-js-steps' );
			back.addEventListener( 'click', function () {
				var vis = visibleSteps();
				var at = vis.indexOf( steps[ current ] );
				summary( form, {} );
				showStep( vis[ Math.max( 0, at - 1 ) ], true );
			} );
			next.addEventListener( 'click', function () {
				var res = check( steps[ current ] );
				summary( form, res.errors );
				if ( Object.keys( res.errors ).length ) {
					return;
				}
				var vis = visibleSteps();
				showStep( vis[ Math.min( vis.length - 1, vis.indexOf( steps[ current ] ) + 1 ) ], true );
			} );
			showStep( steps[ 0 ], false );
		}

		// ---- Calculations: worked out again on every change, in form order (hidden answers count as nothing).
		var calcs = [].slice.call( form.querySelectorAll( '[data-type=calculation]' ) );
		function updateCalcs() {
			if ( ! calcs.length ) {
				return;
			}
			var values = {};
			form.querySelectorAll( '[data-fid]' ).forEach( function ( el ) {
				if ( el.tagName === 'INPUT' ) {
					if ( ! el.disabled ) {
						values[ el.getAttribute( 'data-fid' ) ] = hiddenValue( el );
					}
				} else if ( ! isOff( el ) && el.getAttribute( 'data-type' ) !== 'calculation' ) {
					values[ el.getAttribute( 'data-fid' ) ] = fieldValue( el );
				}
			} );
			calcs.forEach( function ( box ) {
				var n = calc( box.getAttribute( 'data-formula' ), values );
				var dec = parseInt( box.getAttribute( 'data-decimals' ), 10 ) || 0;
				n = n === null ? 0 : Math.round( n * Math.pow( 10, dec ) ) / Math.pow( 10, dec );
				box.fmCalc = n;
				if ( ! isOff( box ) ) {
					values[ box.getAttribute( 'data-fid' ) ] = n;
				}
				box.querySelector( '.fm-calc' ).textContent = ( box.getAttribute( 'data-prefix' ) || '' ) + n.toLocaleString( 'en-US', { minimumFractionDigits: dec, maximumFractionDigits: dec } ) + ( box.getAttribute( 'data-suffix' ) || '' );
			} );
		}
		form.addEventListener( 'input', updateCalcs );
		form.addEventListener( 'change', updateCalcs );
		updateCalcs();

		// ---- Smart rules: show and hide as people answer. The server checks the same rules again on send.
		var spec = null;
		try {
			spec = JSON.parse( form.getAttribute( 'data-rules' ) || 'null' );
		} catch ( e ) {}
		function applyRules() {
			if ( ! spec ) {
				return;
			}
			var values = {};
			form.querySelectorAll( 'div[data-fid]' ).forEach( function ( box ) {
				values[ box.getAttribute( 'data-fid' ) ] = fieldValue( box );
			} );
			form.querySelectorAll( 'input[type=hidden][data-fid]' ).forEach( function ( h ) {
				values[ h.getAttribute( 'data-fid' ) ] = hiddenValue( h );
			} );
			var h = hidden( spec, values );
			form.querySelectorAll( '[data-fid]' ).forEach( function ( el ) {
				var off = h.fields.indexOf( el.getAttribute( 'data-fid' ) ) > -1;
				if ( el.tagName === 'INPUT' ) {
					el.disabled = off;
				} else if ( el.hidden !== off ) {
					el.hidden = off;
					if ( off ) {
						showError( el, '' );
					}
				}
			} );
			steps.forEach( function ( s ) {
				s.hidden = h.steps.indexOf( s.getAttribute( 'data-sid' ) ) > -1;
			} );
			sendRuleHidden = h.submit;
			if ( steps.length > 1 ) {
				// Stay on the current step if it is still shown; otherwise go to the nearest one before it.
				var cur = steps[ current ];
				while ( cur && cur.hidden ) {
					cur = steps[ steps.indexOf( cur ) - 1 ];
				}
				showStep( cur || visibleSteps()[ 0 ], false );
			} else {
				button.hidden = h.submit;
			}
		}
		form.addEventListener( 'input', applyRules );
		form.addEventListener( 'change', applyRules );
		applyRules();
		if ( spec && calcs.length ) {
			// A field a rule just hid no longer counts in the totals.
			form.addEventListener( 'input', updateCalcs );
			form.addEventListener( 'change', updateCalcs );
			updateCalcs();
		}

		// A shown error updates while people type (not on blur): clearing it on blur moved the buttons under the
		// pointer, so a click on Next right after typing could miss.
		function recheck( ev ) {
			var box = ev.target.closest( '[data-fid]' );
			if ( box && box.classList.contains( 'fm-has-error' ) && box.getAttribute( 'data-type' ) !== 'file' ) {
				showError( box, clientError( box, fieldValue( box ) ) );
			}
		}
		form.addEventListener( 'input', recheck );
		form.addEventListener( 'change', recheck );

		// ---- Partial entries (opt-in per form): what was typed is kept when the visitor leaves the page.
		// One random key per visit, so later sends update the same entry; sending the form for real removes it.
		var pk = '';
		var sent = false;
		if ( form.hasAttribute( 'data-partials' ) && navigator.sendBeacon && window.crypto && window.crypto.getRandomValues ) {
			pk = [].map.call( window.crypto.getRandomValues( new Uint8Array( 12 ) ), function ( b ) { return ( b + 256 ).toString( 16 ).slice( 1 ); } ).join( '' );
			var dirty = false;
			var at = '';
			var mark = function () { dirty = true; };
			form.addEventListener( 'input', mark );
			form.addEventListener( 'change', mark );
			form.addEventListener( 'focusin', function ( e ) {
				var box = e.target.closest( 'div[data-fid]' );
				if ( box ) {
					at = box.getAttribute( 'data-fid' );
				}
			} );
			var leave = function () {
				if ( ! dirty || ! token || sent ) {
					return;
				}
				dirty = false;
				var values = {};
				form.querySelectorAll( 'div[data-fid]' ).forEach( function ( box ) {
					if ( ! isOff( box ) && box.getAttribute( 'data-type' ) !== 'file' && ! box.querySelector( '.fm-heading, .fm-content, .fm-divider' ) ) {
						values[ box.getAttribute( 'data-fid' ) ] = fieldValue( box );
					}
				} );
				navigator.sendBeacon( endpoint + 'partial/' + id, new Blob( [ JSON.stringify( {
					t: token,
					hp: ( form.querySelector( '[name=fm_hp]' ) || {} ).value || '',
					pk: pk,
					values: values,
					at: at,
					page: window.location.href,
					ref: document.referrer,
				} ) ], { type: 'application/json' } ) );
			};
			document.addEventListener( 'visibilitychange', function () {
				if ( document.visibilityState === 'hidden' ) {
					leave();
				}
			} );
			window.addEventListener( 'pagehide', leave );
		}

		// ---- Save and finish later: the answers are kept under a secret key; the link (?fmu_resume=key) fills them in.
		var later = form.querySelector( '.fm-later' );
		function answersNow() {
			var values = {};
			form.querySelectorAll( 'div[data-fid]' ).forEach( function ( box ) {
				var type = box.getAttribute( 'data-type' );
				if ( ! isOff( box ) && type !== 'file' && type !== 'calculation' && ! box.querySelector( '.fm-heading, .fm-content, .fm-divider' ) ) {
					values[ box.getAttribute( 'data-fid' ) ] = fieldValue( box );
				}
			} );
			form.querySelectorAll( 'input[type=hidden][data-fid]:not(:disabled)' ).forEach( function ( h ) {
				values[ h.getAttribute( 'data-fid' ) ] = hiddenValue( h );
			} );
			return values;
		}
		function fillField( box, v ) {
			var type = box.getAttribute( 'data-type' );
			var inputs = box.querySelectorAll( 'input, select, textarea' );
			var list = [].concat( v ).map( String );
			// Add-on fields (Formume Pro) read their own inputs; they are not filled in again here.
			if ( v === null || v === undefined || type === 'file' || type === 'calculation' || ! inputs.length || ( window.formume.fieldValues && window.formume.fieldValues[ type ] ) ) {
				return;
			}
			if ( type === 'name' || type === 'address' ) {
				inputs.forEach( function ( i ) {
					var m = i.name.match( /\[(\w+)\]$/ );
					if ( m && typeof v === 'object' && v[ m[ 1 ] ] !== undefined ) {
						i.value = v[ m[ 1 ] ];
					}
				} );
			} else if ( type === 'checkbox' || type === 'radio' || type === 'imagechoice' || type === 'rating' ) {
				inputs.forEach( function ( i ) { i.checked = list.indexOf( i.value ) > -1; } );
			} else if ( type === 'multiselect' ) {
				[].forEach.call( inputs[ 0 ].options, function ( o ) { o.selected = list.indexOf( o.value ) > -1; } );
			} else if ( type === 'consent' ) {
				inputs[ 0 ].checked = !! v;
			} else {
				if ( inputs[ 0 ].fmSet ) {
					inputs[ 0 ].fmSet( String( v ), true );
				} else {
					inputs[ 0 ].value = String( v );
				}
				if ( type === 'slider' || type === 'color' ) {
					box.setAttribute( 'data-touched', '' );
					var out = box.querySelector( '.fm-out' );
					if ( out ) {
						out.textContent = String( v );
					}
				}
			}
		}
		var resumeKey = '';
		// A finish-later link (?fmu_resume=key) fills the answers in, from the button or from a follow-up email.
		{
			var asked = new URLSearchParams( window.location.search ).get( 'fmu_resume' ) || '';
			if ( /^[a-f0-9]{32}$/.test( asked ) ) {
				fetch( endpoint + 'resume/' + id + '?k=' + asked, { cache: 'no-store', credentials: 'same-origin' } )
					.then( function ( r ) { return r.json().then( function ( j ) { return { ok: r.ok, body: j }; } ); } )
					.then( function ( res ) {
						if ( ! res.ok || ! res.body.values ) {
							if ( later ) {
								summary( form, { _: res.body.message || t.network } ); // Another form on the page stays quiet.
							}
							return;
						}
						Object.keys( res.body.values ).forEach( function ( fid ) {
							var box = form.querySelector( 'div[data-fid="' + fid + '"]' );
							if ( box ) {
								fillField( box, res.body.values[ fid ] );
							}
						} );
						resumeKey = asked;
						pk = asked; // Sending the form removes the saved copy.
						form.dispatchEvent( new Event( 'change', { bubbles: true } ) );
						live.textContent = t.resumed;
						var note = document.createElement( 'p' );
						note.className = 'fm-resumed';
						note.textContent = t.resumed;
						form.insertBefore( note, form.querySelector( '.fm-sum' ) );
					} )
					.catch( function () {} );
			}
		}
		if ( later ) {
			later.parentNode.hidden = false;
			later.addEventListener( 'click', function () {
				var text = later.textContent;
				later.disabled = true;
				later.textContent = t.saving;
				getToken().then( function () {
					return fetch( endpoint + 'resume/' + id, {
						method: 'POST',
						credentials: 'same-origin',
						headers: { 'Content-Type': 'application/json' },
						body: JSON.stringify( {
							t: token,
							hp: ( form.querySelector( '[name=fm_hp]' ) || {} ).value || '',
							rk: resumeKey,
							values: answersNow(),
							page: window.location.href,
						} ),
					} );
				} ).then( function ( r ) {
					return r.json().then( function ( j ) { return { ok: r.ok, body: j }; } );
				} ).then( function ( res ) {
					later.disabled = false;
					later.textContent = text;
					if ( ! res.ok || ! res.body.link ) {
						summary( form, { _: res.body.message || t.network } );
						return;
					}
					summary( form, {} );
					resumeKey = res.body.key;
					pk = res.body.key;
					var old = form.querySelector( '.fm-saved' );
					if ( old ) {
						old.remove();
					}
					var box = document.createElement( 'div' );
					box.className = 'fm-saved';
					box.setAttribute( 'role', 'status' );
					box.setAttribute( 'tabindex', '-1' );
					box.innerHTML = '<p></p><div class="fm-saved-row"><input class="fm-i" type="text" readonly><button type="button" class="fm-btn fm-ghost"></button></div>';
					box.querySelector( 'p' ).textContent = t.saved + ( res.body.mailed ? ' ' + fmt( t.mailed, res.body.mailed ) : '' );
					var input = box.querySelector( 'input' );
					input.value = res.body.link;
					input.setAttribute( 'aria-label', t.saved );
					var copy = box.querySelector( 'button' );
					copy.textContent = t.copy;
					copy.addEventListener( 'click', function () {
						input.select();
						( navigator.clipboard ? navigator.clipboard.writeText( res.body.link ) : Promise.reject() ).then( function () {
							copy.textContent = t.copied;
						}, function () {} );
					} );
					later.parentNode.after( box );
					box.focus();
				} ).catch( function () {
					later.disabled = false;
					later.textContent = text;
					summary( form, { _: t.network } );
				} );
			} );
		}

		// ---- Insights: seen (once it is on screen), started (first touch, above), left at a field (page closed).
		var lastField = '';
		var left = false;
		form.addEventListener( 'focusin', function ( e ) {
			var box = e.target.closest( 'div[data-fid]' );
			if ( box ) {
				lastField = box.getAttribute( 'data-fid' );
			}
		} );
		if ( track ) {
			if ( window.IntersectionObserver ) {
				var seen = new IntersectionObserver( function ( list ) {
					if ( list.some( function ( x ) { return x.isIntersecting; } ) ) {
						seen.disconnect();
						beacon( 'view' );
					}
				}, { threshold: 0.25 } );
				seen.observe( form );
			} else {
				beacon( 'view' );
			}
			window.addEventListener( 'pagehide', function () {
				if ( started && ! sent && ! left ) {
					left = true;
					beacon( 'leave', { l: lastField, s: reachedSteps } );
				}
			} );
		}

		// ---- Optional human check: Turnstile / hCaptcha draw a box; reCAPTCHA v3 runs on Send.
		var cap = '';
		var capBox = form.querySelector( '.fm-captcha' );
		var capWidget = null;
		var capApi = function () {
			return capBox && window[ capBox.getAttribute( 'data-kind' ) === 'hcaptcha' ? 'hcaptcha' : 'turnstile' ];
		};
		if ( capBox ) {
			var tries = 0;
			( function draw() {
				var api = capApi();
				if ( ! api || ! api.render ) {
					if ( ++tries < 100 ) {
						setTimeout( draw, 200 );
					}
					return;
				}
				capWidget = api.render( capBox, {
					sitekey: capBox.getAttribute( 'data-sitekey' ),
					callback: function ( v ) { cap = v; },
					'expired-callback': function () { cap = ''; },
					'error-callback': function () { cap = ''; },
				} );
			}() );
		}
		var recaptchaKey = form.getAttribute( 'data-recaptcha' );
		function captchaToken() {
			if ( ! recaptchaKey ) {
				return Promise.resolve( cap );
			}
			return new Promise( function ( done ) {
				if ( ! window.grecaptcha ) {
					done( '' );
					return;
				}
				window.grecaptcha.ready( function () {
					window.grecaptcha.execute( recaptchaKey, { action: 'formume_submit' } ).then( done, function () { done( '' ); } );
				} );
			} );
		}
		function resetCaptcha() {
			cap = '';
			var api = capApi();
			if ( api && api.reset && capWidget !== null ) {
				api.reset( capWidget );
			}
		}

		form.addEventListener( 'submit', function ( ev ) {
			ev.preventDefault();
			if ( form.getAttribute( 'aria-busy' ) === 'true' ) {
				return;
			}
			// Enter on an earlier step means Next.
			if ( steps.length > 1 && ! next.hidden ) {
				next.click();
				return;
			}
			var res = check( form );
			var values = res.values;
			var errors = res.errors;
			form.querySelectorAll( 'input[type=hidden][data-fid]:not(:disabled)' ).forEach( function ( h ) {
				values[ h.getAttribute( 'data-fid' ) ] = hiddenValue( h );
			} );
			summary( form, errors );
			if ( Object.keys( errors ).length ) {
				goToFirstError( errors );
				return;
			}
			if ( capBox && ! cap ) {
				summary( form, { _: t.captcha } );
				return;
			}
			if ( ! fire( form, 'formume:beforesubmit', { values: values }, true ) ) {
				return;
			}

			var label = button.textContent;
			form.setAttribute( 'aria-busy', 'true' );
			button.disabled = true;
			button.textContent = t.sending;

			getToken().then( captchaToken ).then( function ( capToken ) {
				return fetch( endpoint + 'submit/' + id, {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify( {
						t: token,
						hp: ( form.querySelector( '[name=fm_hp]' ) || {} ).value || '',
						values: values,
						cap: capToken,
						pk: pk,
						page: window.location.href,
						ref: document.referrer,
					} ),
				} );
			} ).then( function ( r ) {
				return r.json().then( function ( j ) { return { status: r.status, body: j }; } );
			} ).then( function ( resp ) {
				var body = resp.body || {};
				if ( resp.status === 200 && body.ok ) {
					sent = true;
					fire( form, 'formume:submitted', { response: body } );
					// Analytics: only call tags the site already has (nothing is loaded by Formume).
					if ( form.hasAttribute( 'data-events' ) ) {
						var formName = form.getAttribute( 'aria-label' ) || '';
						try {
							if ( typeof window.gtag === 'function' ) {
								window.gtag( 'event', 'generate_lead', { form_id: id, form_name: formName } );
							} else if ( Array.isArray( window.dataLayer ) ) {
								window.dataLayer.push( { event: 'generate_lead', form_id: id, form_name: formName } );
							}
							if ( typeof window.fbq === 'function' ) {
								window.fbq( 'track', 'Lead', { content_name: formName } );
							}
						} catch ( err ) {}
					}
					if ( body.redirect ) {
						window.location.assign( body.redirect );
						return;
					}
					var done = document.createElement( 'div' );
					done.className = 'fm-succ';
					done.setAttribute( 'role', 'status' );
					done.setAttribute( 'tabindex', '-1' );
					done.innerHTML = '<svg class="fm-tick" viewBox="0 0 64 64" aria-hidden="true"><circle cx="32" cy="32" r="28"/><path d="M21 33l7.5 7.5L44 24"/></svg><div class="fm-succ-msg"></div>';
					done.querySelector( '.fm-succ-msg' ).innerHTML = body.message; // Cleaned on the server (links, bold, line breaks only).
					form.replaceChildren( done );
					form.removeAttribute( 'aria-busy' );
					done.focus();
					return;
				}
				resetCaptcha(); // A check token works once: get a fresh one for the next try.
				var serverErrors = body.errors || {};
				Object.keys( serverErrors ).forEach( function ( fid ) {
					var box = form.querySelector( '[data-fid="' + fid + '"]' );
					if ( box ) {
						showError( box, serverErrors[ fid ] );
					}
				} );
				if ( Object.keys( serverErrors ).length ) {
					goToFirstError( serverErrors );
					summary( form, serverErrors );
				} else {
					summary( form, { _: body.message || t.network } );
				}
				throw null;
			} ).catch( function ( e ) {
				if ( e !== null ) {
					summary( form, { _: t.network } );
				}
				form.removeAttribute( 'aria-busy' );
				button.disabled = false;
				button.textContent = label;
			} );
		} );

		// With steps, show the step that holds the first problem.
		function goToFirstError( errors ) {
			if ( steps.length < 2 ) {
				return;
			}
			var first = form.querySelector( '[data-fid="' + Object.keys( errors )[ 0 ] + '"]' );
			var step = first && first.closest( '.fm-step' );
			if ( step && ! step.classList.contains( 'is-current' ) ) {
				showStep( step, false );
			}
		}

		fire( form, 'formume:ready', { id: id } );
	}

	function init() {
		document.querySelectorAll( 'form.fm[data-fm]' ).forEach( function ( f ) {
			if ( ! f.formumeReady ) {
				f.formumeReady = true;
				setup( f );
			}
		} );
	}
	// Add-ons that put a form on the page later (Formume Pro's A/B test) start it with this; already started forms are skipped.
	window.formume.init = init;

	// Popups: a [formume … popup] dialog opens from its button or from any link to #formume-popup-<slug>.
	function popupFor( slug ) {
		var d = document.getElementById( 'formume-popup-' + slug );
		return d && d.showModal ? d : null;
	}
	document.addEventListener( 'click', function ( e ) {
		var opener = e.target.closest( '[data-formume-popup], a[href*="#formume-popup-"]' );
		if ( opener ) {
			var slug = opener.getAttribute( 'data-formume-popup' ) || opener.getAttribute( 'href' ).split( '#formume-popup-' )[ 1 ];
			var d = popupFor( slug );
			if ( d ) {
				e.preventDefault();
				d.showModal();
			}
			return;
		}
		var dlg = e.target.closest( 'dialog.fm-popup' );
		// The close button, or a click on the dimmed backdrop (the dialog itself, outside the form).
		if ( dlg && ( e.target.closest( '.fm-popup-x' ) || e.target === dlg ) ) {
			dlg.close();
		}
	} );

	function openFromHash() {
		var m = /^#formume-popup-([a-z0-9-]+)$/.exec( window.location.hash );
		var d = m && popupFor( m[ 1 ] );
		if ( d && ! d.open ) {
			d.showModal();
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			init();
			openFromHash();
		} );
	} else {
		init();
		openFromHash();
	}
} )();
