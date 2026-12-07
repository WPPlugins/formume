import { __, sprintf } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import { Icon } from '../Icon';
import { ToggleRow } from '../ui';
import { api } from '../api';
import ImportModal from './ImportModal';

const PROVIDERS = [
	{ id: 'mailchimp', name: 'Mailchimp', help: __( 'Account → Profile → Extras → API keys. The key ends in something like -us21.', 'formume' ) },
	{ id: 'brevo', name: 'Brevo', help: __( 'Brevo → SMTP & API → API keys. Use an API key, not the SMTP key.', 'formume' ) },
];

// Integrations: email-marketing lists, analytics events, and importing from other form plugins.
export default function IntegrationsScreen( { formsUrl, themeButton } ) {
	const [ settings, setSettings ] = useState( null );
	const [ keys, setKeys ] = useState( { mailchimp: '', brevo: '' } );
	const [ check, setCheck ] = useState( {} );
	const [ notice, setNotice ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ importing, setImporting ] = useState( '' );

	const load = () => api.settings().then( ( r ) => setSettings( r.settings ), ( e ) => setNotice( { bad: true, text: e.message } ) );
	useEffect( () => {
		load();
	}, [] );

	const save = async ( marketing ) => {
		setBusy( true );
		setNotice( null );
		try {
			const res = await api.saveSettings( { marketing } );
			setSettings( res.settings );
			setKeys( { mailchimp: '', brevo: '' } );
			setNotice( { text: __( 'Saved.', 'formume' ) } );
			return res.settings;
		} catch ( e ) {
			setNotice( { bad: true, text: e.message } );
			return null;
		} finally {
			setBusy( false );
		}
	};
	const test = async ( p ) => {
		setCheck( { ...check, [ p ]: { busy: true } } );
		try {
			const res = await api.marketingLists( p );
			setCheck( { ...check, [ p ]: { ok: true, n: res.lists.length } } );
		} catch ( e ) {
			setCheck( { ...check, [ p ]: { ok: false, text: e.message } } );
		}
	};

	return (
		<>
			<header className="fmu-top"><h1>{ __( 'Integrations', 'formume' ) }</h1><div className="fmu-grow" />{ themeButton }</header>
			<main className="fmu-view">
				<div className="fmu-stack fmu-narrow-page">
					<div aria-live="polite">{ notice && <p className={ 'fmu-callout ' + ( notice.bad ? 'warn' : 'ok' ) }><Icon name={ notice.bad ? 'warning' : 'done' } />{ notice.text }</p> }</div>
					{ ! settings && ! notice && <p className="fmu-help">{ __( 'Loading…', 'formume' ) }</p> }
					{ settings && PROVIDERS.map( ( p ) => {
						const set = settings.marketing[ p.id ].keySet;
						const c = check[ p.id ];
						return (
							<section key={ p.id } className="fmu-card fmu-sec" aria-labelledby={ 'fmu-i-' + p.id }>
								<div className="fmu-togrow">
									<div><h3 id={ 'fmu-i-' + p.id }>{ p.name }</h3><p className="fmu-sub">{ __( 'Add people who send a form to a list. Pick the list per form in the builder (Form settings → Marketing), optionally only when a consent box is ticked.', 'formume' ) }</p></div>
									{ set ? <span className="fmu-pill ok"><Icon name="done" />{ __( 'Key saved', 'formume' ) }</span> : <span className="fmu-pill mute">{ __( 'Not connected', 'formume' ) }</span> }
								</div>
								<div>
									<label className="fmu-lab" htmlFor={ 'fmu-key-' + p.id }>{ __( 'API key', 'formume' ) }</label>
									<input className="fmu-in" id={ 'fmu-key-' + p.id } type="password" autoComplete="new-password" value={ keys[ p.id ] } placeholder={ set ? __( 'Saved — type to replace', 'formume' ) : '' } onChange={ ( e ) => setKeys( { ...keys, [ p.id ]: e.target.value } ) } aria-describedby={ 'fmu-key-h-' + p.id } />
									<p className="fmu-help" id={ 'fmu-key-h-' + p.id }>{ p.help } { __( 'Stored encrypted, never shown again.', 'formume' ) }</p>
								</div>
								<div className="fmu-row fmu-flexwrap">
									<button type="button" className="fmu-btn p" disabled={ ! keys[ p.id ] || busy } onClick={ () => save( { [ p.id ]: { newKey: keys[ p.id ] } } ) }>{ __( 'Save key', 'formume' ) }</button>
									{ set && <button type="button" className="fmu-btn" onClick={ () => test( p.id ) } disabled={ c && c.busy }>{ c && c.busy ? __( 'Checking…', 'formume' ) : __( 'Check connection', 'formume' ) }</button> }
									{ set && <button type="button" className="fmu-btn ghost" onClick={ () => window.confirm( __( 'Remove the saved API key?', 'formume' ) ) && save( { [ p.id ]: { forgetKey: true } } ) }>{ __( 'Remove key', 'formume' ) }</button> }
									{ c && ! c.busy && ( c.ok
										? <span className="fmu-pill ok" role="status"><Icon name="done" />{ sprintf( /* translators: %d: number of lists. */ __( 'Connected · %d lists', 'formume' ), c.n ) }</span>
										: <span className="fmu-pill bad" role="alert"><Icon name="warning" />{ c.text }</span> ) }
								</div>
							</section>
						);
					} ) }
					{ settings && (
						<section className="fmu-card fmu-sec" aria-labelledby="fmu-i-events">
							<h3 id="fmu-i-events">{ __( 'Google Analytics 4 and Meta Pixel', 'formume' ) }</h3>
							<ToggleRow label={ __( 'Tell my analytics when a form is sent', 'formume' ) } hint={ __( 'Off by default. When on, a sent form adds generate_lead to GA4 (or Google Tag Manager) and Lead to the Meta Pixel, only when those tags are already on your site. Formume loads no tracking code and sends nothing to Google or Meta itself. Switch it on only if your site asks visitors for consent to these tags.', 'formume' ) } checked={ settings.marketing.events } onChange={ ( v ) => save( { events: v } ) } />
						</section>
					) }
					<section className="fmu-card fmu-sec" aria-labelledby="fmu-i-import">
						<div><h3 id="fmu-i-import">{ __( 'Move from another form plugin', 'formume' ) }</h3><p className="fmu-sub">{ __( 'Bring your forms over from Contact Form 7, WPForms, Gravity Forms, Fluent Forms, Ninja Forms, Forminator, Formidable Forms and more, with a report of anything that could not come over.', 'formume' ) }</p></div>
						<div className="fmu-row">
							<button type="button" className="fmu-btn" onClick={ () => setImporting( 'auto' ) }><Icon name="export" />{ __( 'Find forms to import', 'formume' ) }</button>
						</div>
					</section>
				</div>
			</main>
			{ importing && <ImportModal formsUrl={ formsUrl } start={ importing } onClose={ () => setImporting( '' ) } /> }
		</>
	);
}
