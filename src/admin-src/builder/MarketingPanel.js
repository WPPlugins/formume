import { __, sprintf } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import { ToggleRow, BRAND } from '../ui';
import { api } from '../api';

// Form settings → Marketing: add people who send this form to a Mailchimp or Brevo list.
export default function MarketingPanel( { config, setOpt } ) {
	const m = { provider: '', list: '', consent: '', doubleOptIn: false, ...( config.options.marketing || {} ) };
	const set = ( patch ) => setOpt( { marketing: { ...m, ...patch } } );
	const [ lists, setLists ] = useState( null );
	const [ error, setError ] = useState( '' );
	const consents = config.fields.filter( ( f ) => f.type === 'consent' );
	const hasEmail = config.fields.some( ( f ) => f.type === 'email' );

	useEffect( () => {
		setLists( null );
		setError( '' );
		if ( m.provider ) {
			api.marketingLists( m.provider ).then( ( r ) => setLists( r.lists ), ( e ) => setError( e.message ) );
		}
	}, [ m.provider ] );

	return (
		<>
			<label className="fmu-lab" htmlFor="fmu-mk-provider">{ __( 'Add people to a mailing list', 'formume' ) }</label>
			<select id="fmu-mk-provider" className="fmu-in" value={ m.provider } onChange={ ( e ) => set( { provider: e.target.value, list: '' } ) }>
				<option value="">{ __( 'No', 'formume' ) }</option>
				<option value="mailchimp">Mailchimp</option>
				<option value="brevo">Brevo</option>
			</select>
			{ m.provider && (
				<>
					{ ! hasEmail && <p className="fmu-callout warn">{ __( 'Add an Email field: people are added by their email address.', 'formume' ) }</p> }
					{ error && <p className="fmu-callout warn" role="alert">{ error } { sprintf( /* translators: %s: product name (Formume, or the agency's name). */ __( 'Connect it in %s → Integrations.', 'formume' ), BRAND ) }</p> }
					{ ! error && (
						<div>
							<label className="fmu-lab" htmlFor="fmu-mk-list">{ __( 'List', 'formume' ) }</label>
							<select id="fmu-mk-list" className="fmu-in" value={ m.list } onChange={ ( e ) => set( { list: e.target.value } ) } disabled={ ! lists }>
								<option value="">{ lists ? __( 'Choose a list', 'formume' ) : __( 'Loading lists…', 'formume' ) }</option>
								{ ( lists || [] ).map( ( l ) => <option key={ l.id } value={ l.id }>{ l.name }</option> ) }
							</select>
						</div>
					) }
					<div>
						<label className="fmu-lab" htmlFor="fmu-mk-consent">{ __( 'Only when this box is ticked', 'formume' ) }</label>
						<select id="fmu-mk-consent" className="fmu-in" value={ m.consent } onChange={ ( e ) => set( { consent: e.target.value } ) } aria-describedby="fmu-mk-consent-h">
							<option value="">{ __( 'Everyone who sends the form', 'formume' ) }</option>
							{ consents.map( ( f ) => <option key={ f.id } value={ f.id }>{ f.label || f.id }</option> ) }
						</select>
						<p className="fmu-help" id="fmu-mk-consent-h">{ __( 'For newsletters, add a Consent field and pick it here, so only people who agreed are added.', 'formume' ) }</p>
					</div>
					{ m.provider === 'mailchimp' && (
						<ToggleRow label={ __( 'Ask them to confirm by email', 'formume' ) } hint={ __( 'Mailchimp sends a confirmation email first (double opt-in).', 'formume' ) } checked={ m.doubleOptIn } onChange={ ( v ) => set( { doubleOptIn: v } ) } />
					) }
				</>
			) }
		</>
	);
}
