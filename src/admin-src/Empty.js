import { __ } from '@wordpress/i18n';
import { Icon } from './Icon';

// Designed empty states. Each screen fills in as its build step lands (BUILD.md D1–D9).
const STATES = {
	forms: {
		icon: 'forms',
		title: __( 'Build your first form', 'formume' ),
		text: __( 'Start from a template or a blank canvas. Auto-order keeps every field tidy.', 'formume' ),
		action: __( 'New form', 'formume' ),
	},
	entries: {
		icon: 'entries',
		title: __( 'No entries yet', 'formume' ),
		text: __( 'Answers people send through your forms land here, with notes and a status for each one.', 'formume' ),
	},
	insights: {
		icon: 'insights',
		title: __( 'Insights start with your first visitors', 'formume' ),
		text: __( 'See how many people start and finish each form, and the field where they stop. No cookies needed.', 'formume' ),
	},
	templates: {
		icon: 'templates',
		title: __( 'Templates are on their way', 'formume' ),
		text: __( 'Contact, quote, booking, job application and more, ready to edit.', 'formume' ),
	},
	integrations: {
		icon: 'integrations',
		title: __( 'Connect your tools', 'formume' ),
		text: __( 'Send new subscribers to Mailchimp or Brevo, and track leads in Google Analytics.', 'formume' ),
	},
	settings: {
		icon: 'settings',
		title: __( 'Settings', 'formume' ),
		text: __( 'Emails, spam protection, team access and data options will live here.', 'formume' ),
	},
};

export default function Empty( { screen, onAction } ) {
	const s = STATES[ screen ] || STATES.forms;
	return (
		<div className="fmu-empty">
			<span className="fmu-empty-ic"><Icon name={ s.icon } size={ 40 } /></span>
			<h2>{ s.title }</h2>
			<p>{ s.text }</p>
			{ s.action && (
				<button type="button" className="fmu-btn p" disabled={ ! onAction } onClick={ onAction }>
					<Icon name="add" />
					{ s.action }
				</button>
			) }
		</div>
	);
}
