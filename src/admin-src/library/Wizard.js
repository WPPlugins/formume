import { __, sprintf } from '@wordpress/i18n';
import { useState, useRef, useEffect } from '@wordpress/element';
import { Icon } from '../Icon';
import { ToggleRow, BRAND } from '../ui';
import { api } from '../api';

const STARTS = [
	{ id: 'contact', icon: 'email', title: __( 'Get messages', 'formume' ), text: __( 'A contact form: name, email, message', 'formume' ), page: __( 'Contact', 'formume' ) },
	{ id: 'quote', icon: 'step', title: __( 'Get quotes', 'formume' ), text: __( 'A short multi-step form with budget and files', 'formume' ), page: __( 'Get a quote', 'formume' ) },
	{ id: 'booking', icon: 'date', title: __( 'Take bookings', 'formume' ), text: __( 'Date, time and people', 'formume' ), page: __( 'Book', 'formume' ) },
	{ id: 'job', icon: 'file', title: __( 'Hire people', 'formume' ), text: __( 'A job application with a CV upload', 'formume' ), page: __( 'Jobs', 'formume' ) },
	{ id: 'feedback', icon: 'rating', title: __( 'Ask for feedback', 'formume' ), text: __( 'Rating and a few questions', 'formume' ), page: __( 'Feedback', 'formume' ) },
	{ id: '', icon: 'add', ui: true, title: __( 'Start blank', 'formume' ), text: __( 'An empty canvas', 'formume' ), page: __( 'Form', 'formume' ) },
];

// Setup wizard 1:1 with mockup screen 09: 1 pick a start, 2 where to show it, 3 where emails go.
export default function Wizard( { formsUrl, adminEmail } ) {
	const [ step, setStep ] = useState( 1 );
	const [ start, setStart ] = useState( 'contact' );
	const [ where, setWhere ] = useState( 'page' );
	const [ page, setPage ] = useState( STARTS[ 0 ].page );
	const [ to, setTo ] = useState( adminEmail || '' );
	const [ reply, setReply ] = useState( true );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const heading = useRef();
	const chosen = STARTS.find( ( s ) => s.id === start );

	useEffect( () => {
		if ( heading.current ) {
			heading.current.focus();
		}
	}, [ step ] );

	const pick = ( s ) => {
		setStart( s.id );
		setPage( s.page );
	};
	const finish = async () => {
		setBusy( true );
		setError( '' );
		try {
			const res = await api.wizard( { template: start, notifyTo: to, autoReply: reply && ! [ '', 'feedback' ].includes( start ), page: where === 'page' ? page : '' } );
			window.location.assign( formsUrl + '&form=' + res.id );
		} catch ( e ) {
			setError( e.message );
			setBusy( false );
		}
	};
	const skip = async () => {
		const f = await api.create( __( 'Untitled form', 'formume' ), null );
		window.location.assign( formsUrl + '&form=' + f.id );
	};
	const steps = [ __( 'Start', 'formume' ), __( 'Show it', 'formume' ), __( 'Emails', 'formume' ) ];

	return (
		<div className="fmu-wz">
			<div className="fmu-card fmu-wz-card">
				<ol className="fmu-wz-steps">
					{ steps.map( ( s, i ) => (
						<li key={ s } className={ i + 1 === step ? 'on' : i + 1 < step ? 'done' : '' } aria-current={ i + 1 === step ? 'step' : undefined }>
							<b>{ i + 1 < step ? <Icon name="done" /> : i + 1 }</b>{ s }
						</li>
					) ) }
				</ol>
				{ step === 1 && (
					<>
						<div><h2 ref={ heading } tabIndex="-1">{ __( 'What should this form do?', 'formume' ) }</h2><p className="fmu-help">{ __( 'Pick a start. You can change every field later.', 'formume' ) }</p></div>
						<div className="fmu-choose" role="group" aria-label={ __( 'Start', 'formume' ) }>
							{ STARTS.map( ( s ) => (
								<button key={ s.id || 'blank' } type="button" aria-pressed={ start === s.id } onClick={ () => pick( s ) }>
									<span className="fmu-ic"><Icon name={ s.icon } field={ ! s.ui } /></span><b>{ s.title }</b><small>{ s.text }</small>
								</button>
							) ) }
						</div>
					</>
				) }
				{ step === 2 && (
					<>
						<div><h2 ref={ heading } tabIndex="-1">{ __( 'Where should people find it?', 'formume' ) }</h2><p className="fmu-help">{ sprintf( /* translators: %s: product name (Formume, or the agency's name). */ __( 'You can also add it to any page later with the %s block or its shortcode.', 'formume' ), BRAND ) }</p></div>
						<div className="fmu-choose two" role="group" aria-label={ __( 'Where', 'formume' ) }>
							<button type="button" aria-pressed={ where === 'page' } onClick={ () => setWhere( 'page' ) }><span className="fmu-ic"><Icon name="add" /></span><b>{ __( 'On a new page', 'formume' ) }</b><small>{ __( 'A new page is made with the form live on it.', 'formume' ) }</small></button>
							<button type="button" aria-pressed={ where === 'later' } onClick={ () => setWhere( 'later' ) }><span className="fmu-ic"><Icon name="code" /></span><b>{ __( 'I will add it myself', 'formume' ) }</b><small>{ __( 'The form stays a draft until you publish it in the builder.', 'formume' ) }</small></button>
						</div>
						{ where === 'page' && (
							<div><label className="fmu-lab" htmlFor="fmu-wz-page">{ __( 'Page title', 'formume' ) }</label><input id="fmu-wz-page" className="fmu-in" value={ page } onChange={ ( e ) => setPage( e.target.value ) } /></div>
						) }
					</>
				) }
				{ step === 3 && (
					<>
						<div><h2 ref={ heading } tabIndex="-1">{ __( 'Where should new entries go?', 'formume' ) }</h2><p className="fmu-help">{ sprintf( /* translators: %s: product name (Formume, or the agency's name). */ __( 'Every entry is also kept in %s → Entries.', 'formume' ), BRAND ) }</p></div>
						<div><label className="fmu-lab" htmlFor="fmu-wz-to">{ __( 'Email me each new entry at', 'formume' ) }</label><input id="fmu-wz-to" className="fmu-in" type="email" value={ to } onChange={ ( e ) => setTo( e.target.value ) } aria-describedby="fmu-wz-to-h" /><p className="fmu-help" id="fmu-wz-to-h">{ __( 'Leave empty for no emails. Separate more addresses with commas.', 'formume' ) }</p></div>
						{ ! [ '', 'feedback' ].includes( start ) && <ToggleRow label={ __( 'Send the visitor a thank-you copy', 'formume' ) } hint={ __( 'An automatic reply with their answers.', 'formume' ) } checked={ reply } onChange={ setReply } /> }
						{ error && <p className="fmu-callout warn" role="alert"><Icon name="warning" />{ error }</p> }
					</>
				) }
				<div className="fmu-row">
					{ step === 1 ? <button type="button" className="fmu-btn ghost" onClick={ skip }>{ __( 'Skip setup', 'formume' ) }</button> : <button type="button" className="fmu-btn ghost" onClick={ () => setStep( step - 1 ) }>{ __( 'Back', 'formume' ) }</button> }
					<div className="fmu-grow" />
					{ step < 3 ? (
						<button type="button" className="fmu-btn p" onClick={ () => setStep( step + 1 ) } disabled={ step === 2 && where === 'page' && ! page.trim() }>{ __( 'Continue', 'formume' ) }</button>
					) : (
						<button type="button" className="fmu-btn p" onClick={ finish } disabled={ busy }>{ busy ? __( 'Making your form…', 'formume' ) : sprintfFinish( chosen ) }</button>
					) }
				</div>
			</div>
		</div>
	);
}

function sprintfFinish( chosen ) {
	return chosen && chosen.id ? __( 'Make my form', 'formume' ) : __( 'Open the builder', 'formume' );
}
