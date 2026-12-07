import { __, sprintf } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import { Icon } from '../Icon';
import { Seg, Switch, ToggleRow, BRAND } from '../ui';
import { api } from '../api';
import { when } from '../entries/util';
import { EXT } from '../extensions';
// Delivery log: how long rows are kept (Settings → Emails).
const LOG_DAYS = [ 7, 14, 30, 90, 180, 365 ];

// Settings 1:1 with mockup screen 07. Sections arrive with their build steps: Emails (D6), Data and privacy;
// Spam protection (D7), Marketing (D8), Insights and tracking (D7), Team access (D9).
export default function SettingsScreen( { themeButton } ) {
	const [ section, setSection ] = useState( 'emails' );
	const [ loaded, setLoaded ] = useState( null );
	const [ draft, setDraft ] = useState( null );
	const [ newPassword, setNewPassword ] = useState( '' );
	const [ secrets, setSecrets ] = useState( { turnstile: '', hcaptcha: '', recaptcha: '' } );
	const [ saving, setSaving ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const [ test, setTest ] = useState( null );
	const [ testTo, setTestTo ] = useState( '' );
	const [ log, setLog ] = useState( null );
	const [ logView, setLogView ] = useState( 'all' );
	const [ clearAsk, setClearAsk ] = useState( '' );

	const take = ( res ) => {
		setLoaded( res );
		setDraft( res.settings );
		setNewPassword( '' );
		setSecrets( { turnstile: '', hcaptcha: '', recaptcha: '' } );
	};
	useEffect( () => {
		api.settings().then( take, ( e ) => setNotice( { bad: true, text: e.message } ) );
	}, [] );
	const loadLog = () => api.mailLog( logView ).then( setLog, () => {} );
	useEffect( () => {
		loadLog();
	}, [ logView ] );

	if ( ! draft ) {
		return (
			<>
				<header className="fmu-top"><h1>{ __( 'Settings', 'formume' ) }</h1></header>
				<main className="fmu-view">{ notice ? <p className="fmu-callout warn" role="alert"><Icon name="warning" />{ notice.text }</p> : <p className="fmu-help">{ __( 'Loading…', 'formume' ) }</p> }</main>
			</>
		);
	}

	const s = draft;
	const smtp = s.smtp;
	const set = ( patch ) => setDraft( { ...s, ...patch } );
	const setSmtp = ( patch ) => set( { smtp: { ...smtp, ...patch } } );
	const dirty = JSON.stringify( draft ) !== JSON.stringify( loaded.settings ) || newPassword !== '' || Object.values( secrets ).some( Boolean );

	const save = async ( extra = {}, spamExtra = {} ) => {
		setSaving( true );
		setNotice( null );
		try {
			const { passwordSet, passwordConstant, ...plain } = smtp; // eslint-disable-line no-unused-vars
			const spam = { akismet: s.spam.akismet };
			[ 'turnstile', 'hcaptcha', 'recaptcha' ].forEach( ( k ) => {
				const { secretSet, ...keys } = s.spam[ k ]; // eslint-disable-line no-unused-vars
				spam[ k ] = { ...keys, ...( secrets[ k ] ? { newSecret: secrets[ k ] } : {} ), ...( spamExtra[ k ] || {} ) };
			} );
			const res = await api.saveSettings( { ...s, spam, smtp: { ...plain, ...( newPassword ? { newPassword } : {} ), ...extra } } );
			take( res );
			setNotice( { text: __( 'Settings saved.', 'formume' ) } );
		} catch ( e ) {
			setNotice( { bad: true, text: e.message } );
		}
		setSaving( false );
	};
	const sendTest = async () => {
		setTest( { busy: true } );
		try {
			const res = await api.testEmail( testTo );
			setTest( { ...res, at: new Date().toISOString() } );
			setLog( { ...( log || {} ), rows: res.log } );
		} catch ( e ) {
			setTest( { ok: false, error: e.message } );
		}
	};
	const clearLog = async ( which ) => {
		setClearAsk( '' );
		try {
			const res = await api.clearLog( which );
			setNotice( { text: sprintf( /* translators: %d: rows. */ __( '%d log rows deleted.', 'formume' ), res.removed ) } );
		} catch ( e ) {
			setNotice( { bad: true, text: e.message } );
		}
		loadLog();
	};
	const resend = async ( row ) => {
		try {
			const res = await api.resend( row.id );
			setNotice( res.ok ? { text: sprintf( /* translators: %s: email address. */ __( 'Sent again to %s.', 'formume' ), row.recipient ) } : { bad: true, text: res.error } );
		} catch ( e ) {
			setNotice( { bad: true, text: e.message } );
		}
		loadLog();
	};

	const nav = [
		{ id: 'emails', label: __( 'Emails', 'formume' ), icon: 'send' },
		{ id: 'spam', label: __( 'Spam protection', 'formume' ), icon: 'spam' },
		{ id: 'team', label: __( 'Team access', 'formume' ), icon: 'name', field: true },
		{ id: 'privacy', label: __( 'Data and privacy', 'formume' ), icon: 'partial' },
		// Add-on sections (Formume Pro: Payments). They save through their own button.
		...EXT.settingsSections.map( ( x ) => ( { id: x.id, label: x.label, icon: x.icon || 'pro', field: !! x.field } ) ),
	];

	return (
		<>
			<header className="fmu-top">
				<h1>{ __( 'Settings', 'formume' ) }</h1>
				<div className="fmu-grow" />
				{ themeButton }
				<button type="button" className="fmu-btn p" onClick={ () => save() } disabled={ ! dirty || saving }>{ saving ? __( 'Saving…', 'formume' ) : __( 'Save changes', 'formume' ) }</button>
			</header>
			<main className="fmu-view">
				<div className="fmu-set">
					<nav className="fmu-subnav" aria-label={ __( 'Settings sections', 'formume' ) }>
						{ nav.map( ( n ) => (
							<button key={ n.id } type="button" className={ section === n.id ? 'on' : '' } aria-current={ section === n.id ? 'page' : undefined } onClick={ () => setSection( n.id ) }><Icon name={ n.icon } field={ !! n.field } />{ n.label }</button>
						) ) }
					</nav>
					<div className="fmu-stack">
						<div aria-live="polite">{ notice && <p className={ 'fmu-callout ' + ( notice.bad ? 'warn' : 'ok' ) } role={ notice.bad ? 'alert' : undefined }><Icon name={ notice.bad ? 'warning' : 'done' } />{ notice.text }</p> }</div>

						{ section === 'emails' && (
							<>
								<section className="fmu-card fmu-sec" aria-labelledby="fmu-s-sender">
									<div><h3 id="fmu-s-sender">{ __( 'Sender', 'formume' ) }</h3><p className="fmu-sub">{ __( 'Who your emails come from. Use an address on your own domain so they don\'t land in spam.', 'formume' ) }</p></div>
									<div className="fmu-f2">
										<div><label className="fmu-lab" htmlFor="fmu-from-n">{ __( 'From name', 'formume' ) }</label><input className="fmu-in" id="fmu-from-n" value={ s.fromName } onChange={ ( e ) => set( { fromName: e.target.value } ) } /></div>
										<div><label className="fmu-lab" htmlFor="fmu-from-e">{ __( 'From email', 'formume' ) }</label><input className="fmu-in" id="fmu-from-e" type="email" value={ s.fromEmail } placeholder={ loaded.adminEmail } onChange={ ( e ) => set( { fromEmail: e.target.value } ) } aria-describedby="fmu-from-h" /><p className="fmu-help" id="fmu-from-h">{ __( 'Empty: WordPress\'s own sender is used.', 'formume' ) }</p></div>
									</div>
								</section>

								<section className="fmu-card fmu-sec" aria-labelledby="fmu-s-smtp">
									<div className="fmu-togrow">
										<div><h3 id="fmu-s-smtp">{ __( 'Send through your mail server (SMTP)', 'formume' ) }</h3><p className="fmu-sub">{ __( 'More reliable than the server\'s own mail. Works with Brevo, Mailgun, Google Workspace, Microsoft 365 and others. Only Formume\'s emails use it.', 'formume' ) }</p></div>
										<Switch checked={ smtp.on } onChange={ ( v ) => setSmtp( { on: v } ) } label={ __( 'Send through SMTP', 'formume' ) } hideLabel />
									</div>
									{ smtp.on && (
										<>
											<div className="fmu-f3">
												<div><label className="fmu-lab" htmlFor="fmu-smtp-host">{ __( 'Server', 'formume' ) }</label><input className="fmu-in" id="fmu-smtp-host" value={ smtp.host } placeholder="smtp-relay.brevo.com" onChange={ ( e ) => setSmtp( { host: e.target.value.trim() } ) } /></div>
												<div><label className="fmu-lab" htmlFor="fmu-smtp-port">{ __( 'Port', 'formume' ) }</label><input className="fmu-in" id="fmu-smtp-port" type="number" min="1" max="65535" value={ smtp.port } onChange={ ( e ) => setSmtp( { port: Number( e.target.value ) } ) } /></div>
												<div><span className="fmu-lab">{ __( 'Security', 'formume' ) }</span><Seg label={ __( 'Security', 'formume' ) } value={ smtp.secure } onChange={ ( v ) => setSmtp( { secure: v, port: { tls: 587, ssl: 465, none: 25 }[ v ] } ) } options={ [ { value: 'tls', label: 'TLS' }, { value: 'ssl', label: 'SSL' }, { value: 'none', label: __( 'None', 'formume' ) } ] } /></div>
											</div>
											<div className="fmu-f2">
												<div><label className="fmu-lab" htmlFor="fmu-smtp-user">{ __( 'Username', 'formume' ) }</label><input className="fmu-in" id="fmu-smtp-user" autoComplete="off" value={ smtp.user } onChange={ ( e ) => setSmtp( { user: e.target.value } ) } /></div>
												<div>
													<label className="fmu-lab" htmlFor="fmu-smtp-pass">{ __( 'Password', 'formume' ) }</label>
													<input className="fmu-in" id="fmu-smtp-pass" type="password" autoComplete="new-password" disabled={ smtp.passwordConstant } value={ newPassword } onChange={ ( e ) => setNewPassword( e.target.value ) }
														placeholder={ smtp.passwordConstant ? __( 'Set in wp-config.php', 'formume' ) : smtp.passwordSet ? __( 'Saved — type to replace', 'formume' ) : '' } aria-describedby="fmu-smtp-pass-h" />
													<p className="fmu-help" id="fmu-smtp-pass-h">
														{ smtp.passwordConstant ? __( 'Read from FORMUME_SMTP_PASSWORD in wp-config.php.', 'formume' ) : __( 'Stored encrypted. Or set FORMUME_SMTP_PASSWORD in wp-config.php.', 'formume' ) }
														{ smtp.passwordSet && ! smtp.passwordConstant && <> <button type="button" className="fmu-linkbtn" onClick={ () => window.confirm( __( 'Remove the saved SMTP password?', 'formume' ) ) && save( { forgetPassword: true } ) }>{ __( 'Remove it', 'formume' ) }</button></> }
													</p>
													{ ! loaded.canEncrypt && <p className="fmu-callout warn"><Icon name="warning" />{ __( 'This server cannot encrypt (OpenSSL is missing). Set the password in wp-config.php instead.', 'formume' ) }</p> }
												</div>
											</div>
										</>
									) }
									<div className="fmu-row fmu-flexwrap">
										<label className="fmu-sr" htmlFor="fmu-test-to">{ __( 'Send the test to', 'formume' ) }</label>
										<input className="fmu-in fmu-test-to" id="fmu-test-to" type="email" value={ testTo } placeholder={ loaded.userEmail } onChange={ ( e ) => setTestTo( e.target.value ) } />
										<button type="button" className="fmu-btn" onClick={ sendTest } disabled={ dirty || ( test && test.busy ) }><Icon name="send" />{ test && test.busy ? __( 'Sending…', 'formume' ) : __( 'Send a test email', 'formume' ) }</button>
										{ dirty && <span className="fmu-help fmu-tight">{ __( 'Save your changes first.', 'formume' ) }</span> }
										{ test && ! test.busy && ( test.ok
											? <span className="fmu-pill ok" role="status"><Icon name="done" />{ sprintf( /* translators: 1: time, 2: address. */ __( 'Sent %1$s to %2$s · accepted by the mail server', 'formume' ), new Date( test.at ).toLocaleTimeString( [], { timeStyle: 'short' } ), test.to ) }</span>
											: <span className="fmu-pill bad" role="alert"><Icon name="warning" />{ test.error }</span> ) }
									</div>
								</section>

								<section className="fmu-card fmu-sec" aria-labelledby="fmu-s-log">
									<div className="fmu-togrow">
										<div><h3 id="fmu-s-log">{ __( 'Delivery log', 'formume' ) }</h3><p className="fmu-sub">{ s.mailLog.on ? sprintf( /* translators: %d: days. */ __( 'Every email your forms send, kept %d days. Failed emails can be sent again.', 'formume' ), s.mailLog.days ) : __( 'The log is off: nothing new is written. Failure alerts still work.', 'formume' ) }</p></div>
										<Seg label={ __( 'Log filter', 'formume' ) } value={ logView } onChange={ setLogView } options={ [ { value: 'all', label: __( 'All', 'formume' ) }, { value: 'sent', label: __( 'Sent', 'formume' ) }, { value: 'failed', label: __( 'Failed', 'formume' ) + ( log && log.failed ? ' ' + log.failed : '' ) } ] } />
									</div>
									<div className="fmu-logset">
										<ToggleRow label={ __( 'Keep a delivery log', 'formume' ) } hint={ __( 'Needed for "Send again". Turn off if you don\'t want email addresses stored twice.', 'formume' ) } checked={ s.mailLog.on } onChange={ ( v ) => set( { mailLog: { ...s.mailLog, on: v } } ) } />
										{ s.mailLog.on && (
											<div className="fmu-two">
												<div>
													<label className="fmu-lab" htmlFor="fmu-log-days">{ __( 'Delete log rows after', 'formume' ) }</label>
													<select id="fmu-log-days" className="fmu-in" value={ String( s.mailLog.days ) } onChange={ ( e ) => set( { mailLog: { ...s.mailLog, days: Number( e.target.value ) } } ) }>
														{ LOG_DAYS.map( ( d ) => <option key={ d } value={ d }>{ sprintf( /* translators: %d: days. */ __( '%d days', 'formume' ), d ) }</option> ) }
													</select>
												</div>
												<div>
													<label className="fmu-lab" htmlFor="fmu-log-failed">{ __( 'Keep failed emails', 'formume' ) }</label>
													<select id="fmu-log-failed" className="fmu-in" value={ String( s.mailLog.failedDays ) } onChange={ ( e ) => set( { mailLog: { ...s.mailLog, failedDays: Number( e.target.value ) } } ) }>
														<option value="0">{ __( 'Same as the rest', 'formume' ) }</option>
														{ LOG_DAYS.map( ( d ) => <option key={ d } value={ d }>{ sprintf( /* translators: %d: days. */ __( '%d days', 'formume' ), d ) }</option> ) }
													</select>
												</div>
											</div>
										) }
										<p className="fmu-help">{ __( 'Old rows are removed once a day. Save to apply.', 'formume' ) }</p>
									</div>
									<div className="fmu-row fmu-flexwrap fmu-logclear">
										{ clearAsk ? (
											<>
												<span className="fmu-help">{ clearAsk === 'all' ? __( 'Delete every row in the log? This cannot be undone.', 'formume' ) : clearAsk === 'sent' ? __( 'Delete all sent emails from the log?', 'formume' ) : __( 'Delete all failed emails from the log? They can no longer be sent again.', 'formume' ) }</span>
												<button type="button" className="fmu-btn sm danger" onClick={ () => clearLog( clearAsk ) }><Icon name="trash" />{ __( 'Yes, delete', 'formume' ) }</button>
												<button type="button" className="fmu-btn sm ghost" onClick={ () => setClearAsk( '' ) }>{ __( 'Cancel', 'formume' ) }</button>
											</>
										) : (
											<>
												<button type="button" className="fmu-btn sm ghost" disabled={ ! log || ! log.rows.length } onClick={ () => setClearAsk( 'all' ) }><Icon name="trash" />{ __( 'Clear the log', 'formume' ) }</button>
												<button type="button" className="fmu-btn sm ghost" disabled={ ! log || ! log.rows.length } onClick={ () => setClearAsk( 'sent' ) }>{ __( 'Clear sent only', 'formume' ) }</button>
												<button type="button" className="fmu-btn sm ghost" disabled={ ! log || ! log.failed } onClick={ () => setClearAsk( 'failed' ) }>{ __( 'Clear failed only', 'formume' ) }</button>
											</>
										) }
									</div>
									<div className="fmu-scrollx">
										<table className="fmu-tbl fmu-log">
											<thead><tr><th scope="col">{ __( 'When', 'formume' ) }</th><th scope="col">{ __( 'To', 'formume' ) }</th><th scope="col">{ __( 'Email', 'formume' ) }</th><th scope="col">{ __( 'Result', 'formume' ) }</th><th scope="col"><span className="fmu-sr">{ __( 'Actions', 'formume' ) }</span></th></tr></thead>
											<tbody>
												{ ! log && <tr><td colSpan="5" className="fmu-help">{ __( 'Loading…', 'formume' ) }</td></tr> }
												{ log && ! log.rows.length && <tr><td colSpan="5" className="fmu-help">{ __( 'No emails in the log.', 'formume' ) }</td></tr> }
												{ log && log.rows.map( ( r ) => (
													<tr key={ r.id }>
														<td className="fmu-nowrap">{ when( r.at ) }</td>
														<td>{ r.recipient }</td>
														<td>{ r.subject }<small className="fmu-block fmu-help fmu-tight">{ r.form }</small>{ r.status !== 'sent' && r.error && <small className="fmu-block fmu-help fmu-tight fmu-err-t">{ r.error }</small> }</td>
														<td>{ r.status === 'sent' ? <span className="fmu-pill ok">{ __( 'Sent', 'formume' ) }</span> : <span className="fmu-pill bad" title={ r.error }>{ __( 'Failed', 'formume' ) }</span> }</td>
														<td className="fmu-actions">{ r.status !== 'sent' && <button type="button" className="fmu-btn sm" onClick={ () => resend( r ) }>{ __( 'Send again', 'formume' ) }</button> }</td>
													</tr>
												) ) }
											</tbody>
										</table>
									</div>
								</section>

								<section className="fmu-card fmu-sec" aria-labelledby="fmu-s-test">
									<h3 id="fmu-s-test">{ __( 'Test mode', 'formume' ) }</h3>
									<ToggleRow label={ __( 'Don\'t save entries or send emails', 'formume' ) } hint={ __( 'Try a live form safely. Every check still runs. Shows a small "Test mode" note above your forms to people who manage forms only.', 'formume' ) } checked={ s.testMode } onChange={ ( v ) => set( { testMode: v } ) } />
								</section>
							</>
						) }

						{ section === 'spam' && (
							<>
								<section className="fmu-card fmu-sec" aria-labelledby="fmu-s-spam">
									<div><h3 id="fmu-s-spam">{ __( 'Built in, always on', 'formume' ) }</h3><p className="fmu-sub">{ __( 'Every form has a hidden trap field, a signed time check and a limit on repeat sends, with no puzzles for people. Throwaway email addresses can be blocked per form. Held entries go to Entries → Spam with the reason.', 'formume' ) }</p></div>
								</section>
								{ [
									[ 'turnstile', 'Cloudflare Turnstile', __( 'Free, and usually no puzzle at all. Get the keys in your Cloudflare dashboard → Turnstile.', 'formume' ) ],
									[ 'hcaptcha', 'hCaptcha', __( 'Privacy-friendly check. Get the keys at dashboard.hcaptcha.com.', 'formume' ) ],
									[ 'recaptcha', 'Google reCAPTCHA v3', __( 'Invisible: scores each send. Use v3 keys from google.com/recaptcha/admin.', 'formume' ) ],
								].map( ( [ k, name, help ] ) => {
									const c = s.spam[ k ];
									const setC = ( patch ) => set( { spam: { ...s.spam, [ k ]: { ...c, ...patch } } } );
									return (
										<section key={ k } className="fmu-card fmu-sec" aria-labelledby={ 'fmu-s-' + k }>
											<div className="fmu-togrow">
												<div><h3 id={ 'fmu-s-' + k }>{ name }</h3><p className="fmu-sub">{ help }</p></div>
												{ c.site && c.secretSet ? <span className="fmu-pill ok"><Icon name="done" />{ __( 'Ready', 'formume' ) }</span> : <span className="fmu-pill mute">{ __( 'Not set up', 'formume' ) }</span> }
											</div>
											<div className="fmu-f2">
												<div><label className="fmu-lab" htmlFor={ 'fmu-' + k + '-site' }>{ __( 'Site key', 'formume' ) }</label><input className="fmu-in" id={ 'fmu-' + k + '-site' } autoComplete="off" value={ c.site } onChange={ ( e ) => setC( { site: e.target.value.trim() } ) } /></div>
												<div>
													<label className="fmu-lab" htmlFor={ 'fmu-' + k + '-secret' }>{ __( 'Secret key', 'formume' ) }</label>
													<input className="fmu-in" id={ 'fmu-' + k + '-secret' } type="password" autoComplete="new-password" value={ secrets[ k ] } placeholder={ c.secretSet ? __( 'Saved — type to replace', 'formume' ) : '' } onChange={ ( e ) => setSecrets( { ...secrets, [ k ]: e.target.value } ) } />
													<p className="fmu-help">{ __( 'Stored encrypted, never shown again.', 'formume' ) }
														{ c.secretSet && <> <button type="button" className="fmu-linkbtn" onClick={ () => window.confirm( __( 'Remove the saved secret key?', 'formume' ) ) && save( {}, { [ k ]: { forgetSecret: true } } ) }>{ __( 'Remove it', 'formume' ) }</button></> }
													</p>
												</div>
											</div>
											{ k === 'recaptcha' && (
												<div>
													<label className="fmu-lab" htmlFor="fmu-rc-th">{ __( 'Lowest score that counts as a person', 'formume' ) }</label>
													<select id="fmu-rc-th" className="fmu-in fmu-narrow" value={ String( c.threshold ) } onChange={ ( e ) => setC( { threshold: Number( e.target.value ) } ) }>
														{ [ 0.3, 0.4, 0.5, 0.6, 0.7 ].map( ( v ) => <option key={ v } value={ v }>{ v }{ v === 0.5 ? ' ' + __( '(recommended)', 'formume' ) : '' }</option> ) }
													</select>
												</div>
											) }
											<p className="fmu-help fmu-tight">{ __( 'Then pick it per form in the builder: Form settings → Spam check.', 'formume' ) }</p>
										</section>
									);
								} ) }
								<section className="fmu-card fmu-sec" aria-labelledby="fmu-s-akismet">
									<h3 id="fmu-s-akismet">Akismet</h3>
									<ToggleRow label={ __( 'Check every entry with Akismet', 'formume' ) } hint={ loaded.settings.spam.akismetReady ? __( 'Uses your Akismet plugin and key. The sender\'s IP address and browser are sent to Akismet for the check; Formume still never stores the IP.', 'formume' ) : __( 'Install and connect the Akismet plugin first.', 'formume' ) } checked={ s.spam.akismet } onChange={ ( v ) => loaded.settings.spam.akismetReady && set( { spam: { ...s.spam, akismet: v } } ) } />
								</section>
							</>
						) }

						{ section === 'team' && (
							<section className="fmu-card fmu-sec" aria-labelledby="fmu-s-team">
								<div><h3 id="fmu-s-team">{ __( 'Team access', 'formume' ) }</h3><p className="fmu-sub">{ __( 'Choose which roles can build forms and which can read entries. Without "Read entries", a form builder cannot change a form\'s emails, how long entries are kept or its mailing list. Only administrators can change Settings and delete entries or forms for good.', 'formume' ) }</p></div>
								<div className="fmu-scrollx">
									<table className="fmu-tbl">
										<thead><tr><th scope="col">{ __( 'Role', 'formume' ) }</th><th scope="col">{ __( 'Build forms', 'formume' ) }</th><th scope="col">{ __( 'Read entries', 'formume' ) }</th></tr></thead>
										<tbody>
											{ loaded.roles.map( ( r ) => {
												const t = ( s.team || {} )[ r.id ] || { forms: false, entries: false };
												const put = ( patch ) => set( { team: { ...( s.team || {} ), [ r.id ]: { ...t, ...patch } } } );
												return (
													<tr key={ r.id }>
														<td><b>{ r.name }</b></td>
														<td><Switch checked={ t.forms } onChange={ ( v ) => put( { forms: v } ) } label={ sprintf( /* translators: %s: role name. */ __( '%s can build forms', 'formume' ), r.name ) } hideLabel /></td>
														<td><Switch checked={ t.entries } onChange={ ( v ) => put( { entries: v } ) } label={ sprintf( /* translators: %s: role name. */ __( '%s can read entries', 'formume' ), r.name ) } hideLabel /></td>
													</tr>
												);
											} ) }
										</tbody>
									</table>
								</div>
							</section>
						) }

						{ EXT.settingsSections.map( ( x ) => ( section === x.id ? <x.Component key={ x.id } /> : null ) ) }
						{ section === 'privacy' && (
							<section className="fmu-card fmu-sec" aria-labelledby="fmu-s-priv">
								<div><h3 id="fmu-s-priv">{ __( 'Data and privacy', 'formume' ) }</h3><p className="fmu-sub">{ __( 'Forms never store IP addresses and set no cookies. Answers stay in your own database.', 'formume' ) }</p></div>
								<ToggleRow label={ sprintf( /* translators: %s: product name (Formume, or the agency's name). */ __( 'Delete everything when %s is removed', 'formume' ), BRAND ) } hint={ __( 'Forms, entries, files, notes and the email log are deleted when you delete the plugin. Off: they stay, so reinstalling loses nothing.', 'formume' ) } checked={ s.deleteOnUninstall } onChange={ ( v ) => set( { deleteOnUninstall: v } ) } />
							</section>
						) }
					</div>
				</div>
			</main>
		</>
	);
}
