import { __ } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import { Icon } from './Icon';

// The product name shown in help texts (Formume, or an agency's own name with Formume Pro's white label).
export const BRAND = ( window.formumeAdmin && window.formumeAdmin.brand && window.formumeAdmin.brand.name ) || 'Formume';

// Small shared controls, styled from the approved mockup.

// On/off settings are always switches, never checkboxes. Style E (2026-11-02): an Off | On pair you can read;
// it stays one control (role=switch), so a click anywhere, Space or Enter flips it.
export function Switch( { checked, onChange, label, hideLabel = false } ) {
	return (
		<button type="button" className="fmu-switch" role="switch" aria-checked={ !! checked } onClick={ () => onChange( ! checked ) } aria-label={ hideLabel ? label : undefined }>
			{ ! hideLabel && <span>{ label }</span> }
			<span className="fmu-track" aria-hidden="true">
				<span className={ checked ? '' : 'sel' }>{ __( 'Off', 'formume' ) }</span>
				<span className={ checked ? 'sel on' : '' }>{ __( 'On', 'formume' ) }</span>
			</span>
		</button>
	);
}

export function ToggleRow( { label, hint, checked, onChange } ) {
	return (
		<div className="fmu-togrow">
			<span>
				{ label }
				{ hint && <small>{ hint }</small> }
			</span>
			<Switch checked={ checked } onChange={ onChange } label={ label } hideLabel />
		</div>
	);
}

export function Seg( { value, options, onChange, label, icons = false } ) {
	return (
		<div className={ 'fmu-seg' + ( icons ? ' icons' : '' ) } role="group" aria-label={ label }>
			{ options.map( ( o ) => (
				<button key={ o.value } type="button" aria-pressed={ value === o.value } aria-label={ icons ? o.label : undefined } onClick={ () => onChange( o.value ) }>
					{ o.icon && <Icon name={ o.icon } /> }
					{ ! icons && o.label }
				</button>
			) ) }
		</div>
	);
}

// Modal dialog: focus moves in, Escape closes, focus returns to what opened it.
export function Modal( { onClose, labelledBy, children, className = '' } ) {
	const box = useRef();
	useEffect( () => {
		const before = document.activeElement;
		const first = box.current.querySelector( 'button, input, [href], [tabindex]:not([tabindex="-1"])' );
		( first || box.current ).focus();
		const onKey = ( e ) => {
			if ( e.key === 'Escape' ) {
				onClose();
			}
			if ( e.key === 'Tab' ) {
				const items = [ ...box.current.querySelectorAll( 'button:not(:disabled), input, textarea, select, [href]' ) ];
				if ( ! items.length ) {
					return;
				}
				const [ a, z ] = [ items[ 0 ], items[ items.length - 1 ] ];
				if ( e.shiftKey && document.activeElement === a ) {
					e.preventDefault();
					z.focus();
				} else if ( ! e.shiftKey && document.activeElement === z ) {
					e.preventDefault();
					a.focus();
				}
			}
		};
		document.addEventListener( 'keydown', onKey );
		return () => {
			document.removeEventListener( 'keydown', onKey );
			if ( before && before.focus ) {
				before.focus();
			}
		};
	}, [] );
	return (
		<div className="fmu-overlay" onMouseDown={ ( e ) => e.target === e.currentTarget && onClose() }>
			<div className={ 'fmu-modal ' + className } role="dialog" aria-modal="true" aria-labelledby={ labelledBy } ref={ box } tabIndex="-1">
				{ children }
			</div>
		</div>
	);
}

// Pro features are shown as information only: nothing in the free plugin is locked.
export function ProModal( { title, icon, field = false, onClose, proUrl } ) {
	return (
		<Modal onClose={ onClose } labelledBy="fmu-pro-title" className="fmu-pro-modal">
			<div className="fmu-modal-hero">
				<div className="fmu-row">
					<span className="fmu-hero-ic"><Icon name={ icon || 'pro' } field={ field } /></span>
					<span className="fmu-pro">Pro</span>
				</div>
				<h2 id="fmu-pro-title">{ title }</h2>
				<p className="fmu-help">{ __( 'Your free Formume keeps working exactly as it is. Pro adds new fields and tools on top.', 'formume' ) }</p>
			</div>
			<ul className="fmu-modal-list">
				<li><Icon name="done" />{ __( 'Signature, payments, calculations, repeaters and survey fields', 'formume' ) }</li>
				<li><Icon name="done" />{ __( 'A/B test two versions of a form and keep the winner', 'formume' ) }</li>
				<li><Icon name="done" />{ __( 'Win back partial entries with a follow-up email', 'formume' ) }</li>
				<li><Icon name="done" />{ __( 'From $49 a year · 14-day money-back', 'formume' ) }</li>
			</ul>
			<div className="fmu-modal-f">
				<button type="button" className="fmu-btn" onClick={ onClose }>{ __( 'Not now', 'formume' ) }</button>
				<a className="fmu-btn p" href={ proUrl } target="_blank" rel="noopener noreferrer">{ __( 'See Pro plans', 'formume' ) }</a>
			</div>
		</Modal>
	);
}

// A dropdown in our own style (the browser's native list cannot be styled). Button + listbox popover:
// arrows move, Enter/Space picks, Escape or a click outside closes, focus returns to the button.
export function Picker( { label, value, options, onChange, icon, iconField = false } ) {
	const [ open, setOpen ] = useState( false );
	const [ at, setAt ] = useState( 0 );
	const wrap = useRef( null );
	const list = useRef( null );
	const btn = useRef( null );
	const id = useRef( 'fmu-pk-' + Math.random().toString( 36 ).slice( 2, 8 ) ).current;
	const current = options.find( ( o ) => o.value === value ) || options[ 0 ];
	useEffect( () => {
		if ( ! open ) {
			return;
		}
		const out = ( e ) => wrap.current && ! wrap.current.contains( e.target ) && setOpen( false );
		document.addEventListener( 'mousedown', out );
		list.current && list.current.focus();
		return () => document.removeEventListener( 'mousedown', out );
	}, [ open ] );
	useEffect( () => {
		const li = open && list.current ? list.current.children[ at ] : null;
		if ( li ) {
			li.scrollIntoView( { block: 'nearest' } );
		}
	}, [ open, at ] );
	const show = () => {
		setAt( Math.max( 0, options.indexOf( current ) ) );
		setOpen( true );
	};
	const pick = ( o ) => {
		setOpen( false );
		btn.current && btn.current.focus();
		if ( o && o.value !== value ) {
			onChange( o.value );
		}
	};
	const keys = ( e ) => {
		if ( e.key === 'ArrowDown' || e.key === 'ArrowUp' ) {
			e.preventDefault();
			setAt( ( a ) => Math.max( 0, Math.min( options.length - 1, a + ( e.key === 'ArrowDown' ? 1 : -1 ) ) ) );
		} else if ( e.key === 'Home' || e.key === 'End' ) {
			e.preventDefault();
			setAt( e.key === 'Home' ? 0 : options.length - 1 );
		} else if ( e.key === 'Enter' || e.key === ' ' ) {
			e.preventDefault();
			pick( options[ at ] );
		} else if ( e.key === 'Escape' || e.key === 'Tab' ) {
			e.key === 'Escape' && e.preventDefault();
			pick( null );
		}
	};
	return (
		<span className={ 'fmu-picker' + ( open ? ' open' : '' ) } ref={ wrap }>
			<button
				type="button"
				ref={ btn }
				className="fmu-picker-b"
				aria-haspopup="listbox"
				aria-expanded={ open }
				aria-label={ label + ': ' + ( current ? current.label + ( current.count ? ' (' + current.count + ')' : '' ) : '' ) }
				onClick={ () => ( open ? pick( null ) : show() ) }
				onKeyDown={ ( e ) => ( e.key === 'ArrowDown' || e.key === 'ArrowUp' ) && ( e.preventDefault(), show() ) }
			>
				{ icon && <Icon name={ icon } field={ iconField } /> }
				<span className="fmu-picker-v">{ current ? current.label : '' }</span>
				{ current && current.count > 0 && <span className="fmu-picker-n">{ current.count }</span> }
				<span className="fmu-picker-c" aria-hidden="true" />
			</button>
			{ open && (
				<ul className="fmu-picker-l" role="listbox" tabIndex="-1" ref={ list } aria-label={ label } aria-activedescendant={ id + '-' + at } onKeyDown={ keys }>
					{ options.map( ( o, i ) => (
						<li
							key={ o.value }
							id={ id + '-' + i }
							role="option"
							aria-selected={ o.value === value }
							className={ ( i === at ? 'at' : '' ) + ( o.value === value ? ' on' : '' ) }
							onMouseEnter={ () => setAt( i ) }
							onClick={ () => pick( o ) }
						>
							<span>{ o.icon && <Icon name={ o.icon } /> }{ o.label }</span>
							<span className="fmu-picker-r">{ o.count > 0 && <span className="fmu-picker-n">{ o.count }</span> }{ o.value === value && <Icon name="done" /> }</span>
						</li>
					) ) }
				</ul>
			) }
		</span>
	);
}
