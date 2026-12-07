import { __, sprintf } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import { Icon, Mark } from './Icon';
import Empty from './Empty';
import FormsList from './FormsList';
import Inbox from './entries/Inbox';
import SettingsScreen from './settings/SettingsScreen';
import InsightsScreen from './insights/InsightsScreen';
import TemplatesScreen from './library/TemplatesScreen';
import IntegrationsScreen from './library/IntegrationsScreen';
import Wizard from './library/Wizard';
import Builder from './builder/Builder';
import CommandPalette from './CommandPalette';
import { api } from './api';

const NAV_ICON = { forms: 'forms', entries: 'entries', insights: 'insights', templates: 'templates', integrations: 'integrations', settings: 'settings' };

const THEME_KEY = 'formume-theme';
function storedTheme() {
	try {
		return window.localStorage.getItem( THEME_KEY ) || 'auto';
	} catch ( e ) {
		return 'auto';
	}
}

export default function App( { data } ) {
	const screens = data.screens || [];
	const active = data.screen || 'forms';
	const current = screens.find( ( s ) => s.id === active ) || { label: __( 'Forms', 'formume' ) };
	const [ palette, setPalette ] = useState( false );
	const [ creating, setCreating ] = useState( false );
	const [ unread, setUnread ] = useState( data.newCount || 0 );
	const brand = data.brand || { name: 'Formume' };
	const ownBrand = brand.name === 'Formume';

	// Light / dark: follows the computer until the person picks one; the choice is remembered in this browser.
	const [ theme, setTheme ] = useState( storedTheme );
	const [ osDark, setOsDark ] = useState( () => window.matchMedia && window.matchMedia( '(prefers-color-scheme: dark)' ).matches );
	useEffect( () => {
		if ( ! window.matchMedia ) {
			return undefined;
		}
		const mq = window.matchMedia( '(prefers-color-scheme: dark)' );
		const onChange = ( e ) => setOsDark( e.matches );
		mq.addEventListener( 'change', onChange );
		return () => mq.removeEventListener( 'change', onChange );
	}, [] );
	const dark = theme === 'dark' || ( theme === 'auto' && osDark );
	const toggleTheme = () => {
		const next = dark ? 'light' : 'dark';
		setTheme( next );
		try {
			window.localStorage.setItem( THEME_KEY, next );
		} catch ( e ) {}
	};

	// Ctrl K outside the builder: jump anywhere (the builder has its own, richer list).
	useEffect( () => {
		if ( data.formId || data.wizard ) {
			return undefined;
		}
		const onKey = ( e ) => {
			if ( ( e.ctrlKey || e.metaKey ) && e.key.toLowerCase() === 'k' ) {
				// Capture phase + stopPropagation: WordPress's own command menu would otherwise open too.
				e.preventDefault();
				e.stopPropagation();
				if ( active === 'entries' ) {
					document.dispatchEvent( new CustomEvent( 'formume:search' ) ); // Entries: Ctrl K is the search box (mockup).
				} else {
					setPalette( true );
				}
			}
		};
		window.addEventListener( 'keydown', onKey, true );
		return () => window.removeEventListener( 'keydown', onKey, true );
	}, [ data.formId, active ] );

	// New form = the setup wizard (it also offers "Skip setup" for a blank form).
	const newForm = () => {
		setCreating( true );
		window.location.assign( data.formsUrl + '&wizard=1' );
	};

	const defs = (
		<svg width="0" height="0" className="fmu-defs" aria-hidden="true" focusable="false">
			<defs>
				<linearGradient id="fmu-grad" x1="0" y1="0" x2="1" y2="1">
					<stop offset="0" className="fmu-g1" />
					<stop offset="1" className="fmu-g2" />
				</linearGradient>
			</defs>
		</svg>
	);

	if ( data.wizard ) {
		return (
			<div className="fmu-app is-builder" data-theme={ dark ? 'dark' : 'light' }>
				{ defs }
				<Wizard formsUrl={ data.formsUrl } adminEmail={ data.adminEmail } />
			</div>
		);
	}

	if ( data.formId ) {
		return (
			<div className="fmu-app is-builder" data-theme={ dark ? 'dark' : 'light' }>
				{ defs }
				<Builder formId={ data.formId } formsUrl={ data.formsUrl } proUrl={ data.proUrl } />
			</div>
		);
	}

	const themeButton = (
		<button type="button" className="fmu-btn icon ghost" onClick={ toggleTheme } aria-label={ dark ? __( 'Switch to light mode', 'formume' ) : __( 'Switch to dark mode', 'formume' ) }>
			<Icon name={ dark ? 'sun' : 'moon' } />
		</button>
	);

	const commands = [
		{ id: 'new', label: __( 'New form', 'formume' ), icon: 'add', run: newForm },
		...screens.map( ( s ) => ( { id: s.id, label: s.label, icon: NAV_ICON[ s.id ], run: () => window.location.assign( s.url ) } ) ),
		{ id: 'theme', label: dark ? __( 'Switch to light mode', 'formume' ) : __( 'Switch to dark mode', 'formume' ), icon: dark ? 'sun' : 'moon', run: toggleTheme },
	];

	return (
		<div className="fmu-app" data-theme={ dark ? 'dark' : 'light' }>
			{ defs }
			<aside className="fmu-side">
				<div className="fmu-brand">{ ownBrand ? <><Mark /><span>Form<b>ume</b></span></> : <span>{ brand.name }</span> }</div>
				<nav className="fmu-nav" aria-label={ brand.name }>
					{ screens.map( ( s ) => (
						<a key={ s.id } className={ 'fmu-nav-i' + ( s.id === active ? ' on' : '' ) } href={ s.url } aria-current={ s.id === active ? 'page' : undefined }>
							<span className="fmu-ic"><Icon name={ NAV_ICON[ s.id ] } /></span>
							<span>{ s.label }</span>
							{ s.id === 'entries' && unread > 0 && <span className="fmu-badge" aria-label={ sprintf( /* translators: %d: new entries. */ __( '%d new', 'formume' ), unread ) }>{ unread > 99 ? '99+' : unread }</span> }
						</a>
					) ) }
				</nav>
				<div className="fmu-grow" />
				{ ! brand.hidePro && (
				<a className="fmu-pro-card" href={ data.proUrl } target="_blank" rel="noopener noreferrer">
					<Icon name="pro" />
					<span>
						<b>{ __( 'Formume Pro', 'formume' ) }</b>
						<small>{ __( 'Payments, A/B tests, surveys', 'formume' ) }</small>
					</span>
				</a>
				) }
				{ ! brand.hideHelp && (
				<a className="fmu-nav-i" href="https://formume.com/docs/" target="_blank" rel="noopener noreferrer">
					<span className="fmu-ic"><Icon name="help" /></span>
					<span>{ __( 'Help', 'formume' ) }</span>
				</a>
				) }
			</aside>
			<div className="fmu-main">
				{ active === 'entries' ? (
					<Inbox data={ data } onUnread={ setUnread } themeButton={ themeButton } />
				) : active === 'insights' ? (
					<InsightsScreen themeButton={ themeButton } formsUrl={ data.formsUrl } />
				) : active === 'templates' ? (
					<TemplatesScreen formsUrl={ data.formsUrl } proUrl={ data.proUrl } themeButton={ themeButton } />
				) : active === 'integrations' ? (
					<IntegrationsScreen formsUrl={ data.formsUrl } themeButton={ themeButton } />
				) : active === 'settings' ? (
					<SettingsScreen themeButton={ themeButton } />
				) : (
				<>
				<header className="fmu-top">
					<h1>{ current.label }</h1>
					<button type="button" className="fmu-cmdk" onClick={ () => setPalette( true ) }>
						<Icon name="search" />
						<span>{ __( 'Search or jump to…', 'formume' ) }</span>
						<kbd className="fmu-kbd">Ctrl K</kbd>
					</button>
					{ themeButton }
					{ active === 'forms' && (
						<button type="button" className="fmu-btn p" onClick={ newForm } disabled={ creating }><Icon name="add" />{ __( 'New form', 'formume' ) }</button>
					) }
				</header>
				<main className="fmu-view">
					{ active === 'forms' ? <FormsList formsUrl={ data.formsUrl } entriesUrl={ ( screens.find( ( s ) => s.id === 'entries' ) || {} ).url } onNew={ newForm } /> : <Empty screen={ active } /> }
				</main>
				</>
				) }
			</div>
			{ palette && <CommandPalette commands={ commands } onClose={ () => setPalette( false ) } /> }
		</div>
	);
}
