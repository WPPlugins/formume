import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { Icon } from '../Icon';
import { api } from '../api';

// Apps Script the site owner pastes into their sheet. Columns follow the form; new questions add a column.
// A leading = + - @ is escaped, so an answer can never run as a spreadsheet formula.
const SCRIPT = `function doPost(e) {
  var sheet = SpreadsheetApp.getActiveSpreadsheet().getActiveSheet();
  var data = JSON.parse(e.postData.contents);
  if (sheet.getLastRow() === 0) sheet.appendRow(Object.keys(data));
  var head = sheet.getRange(1, 1, 1, sheet.getLastColumn()).getValues()[0];
  Object.keys(data).forEach(function (k) {
    if (head.indexOf(k) < 0) { head.push(k); sheet.getRange(1, head.length).setValue(k); }
  });
  sheet.appendRow(head.map(function (k) {
    var v = k in data ? data[k] : '';
    return typeof v === 'string' && /^[=+\\-@]/.test(v) ? "'" + v : v;
  }));
  return ContentService.createTextOutput('ok');
}`;

// Form settings → Connect: each new entry goes to Google Sheets (through the script above) or any webhook.
export default function ConnectPanel( { config, setOpt } ) {
	const [ state, setState ] = useState( '' );
	const [ msg, setMsg ] = useState( '' );
	const [ open, setOpen ] = useState( false );
	const [ copied, setCopied ] = useState( false );
	const url = config.options.webhook || '';

	const test = () => {
		setState( 'busy' );
		setMsg( '' );
		api.webhookTest( url ).then(
			() => {
				setState( 'ok' );
				setMsg( __( 'Sent. A test row should now be in your sheet.', 'formume' ) );
			},
			( e ) => {
				setState( 'bad' );
				setMsg( e.message );
			}
		);
	};

	return (
		<>
			<label className="fmu-lab" htmlFor="fmu-webhook">{ __( 'Send entries to Google Sheets or a webhook', 'formume' ) }</label>
			<input id="fmu-webhook" className="fmu-in" type="url" placeholder="https://script.google.com/macros/s/…/exec" value={ url } onChange={ ( e ) => setOpt( { webhook: e.target.value.trim() } ) } aria-describedby="fmu-webhook-h" />
			<p className="fmu-help" id="fmu-webhook-h">{ __( 'Every new entry is sent here as one row. Works with Zapier, Make and n8n too. Only people who can read entries can change this.', 'formume' ) }</p>
			<div className="fmu-row fmu-flexwrap">
				<button type="button" className="fmu-btn sm" disabled={ ! /^https:\/\//i.test( url ) || state === 'busy' } onClick={ test }><Icon name="send" />{ state === 'busy' ? __( 'Sending…', 'formume' ) : __( 'Send a test row', 'formume' ) }</button>
				<button type="button" className="fmu-btn sm ghost" aria-expanded={ open } onClick={ () => setOpen( ! open ) }><Icon name="help" />{ __( 'How to connect Google Sheets', 'formume' ) }</button>
			</div>
			{ msg && <p className={ 'fmu-callout ' + ( state === 'ok' ? 'ok' : 'warn' ) } role="status"><Icon name={ state === 'ok' ? 'done' : 'warning' } />{ msg }</p> }
			{ open && (
				<div className="fmu-card fmu-howto">
					<ol>
						<li>{ __( 'Open your Google Sheet, then Extensions → Apps Script.', 'formume' ) }</li>
						<li>{ __( 'Replace the code there with the code below and click Save.', 'formume' ) }</li>
						<li>{ __( 'Click Deploy → New deployment → Web app. Set "Who has access" to Anyone, then Deploy and allow access.', 'formume' ) }</li>
						<li>{ __( 'Copy the Web app URL and paste it above. Click "Send a test row".', 'formume' ) }</li>
					</ol>
					<pre className="fmu-script" tabIndex="0" aria-label={ __( 'Apps Script code', 'formume' ) }>{ SCRIPT }</pre>
					<button
						type="button"
						className="fmu-btn sm"
						onClick={ () => {
							navigator.clipboard.writeText( SCRIPT ).then( () => setCopied( true ), () => {} );
						} }
					>
						<Icon name="duplicate" />{ copied ? __( 'Copied', 'formume' ) : __( 'Copy the code', 'formume' ) }
					</button>
				</div>
			) }
		</>
	);
}
