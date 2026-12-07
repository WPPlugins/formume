import { __, sprintf } from '@wordpress/i18n';
import { useRef, useState } from '@wordpress/element';
import { Icon } from '../Icon';
import { Seg, ToggleRow, BRAND } from '../ui';
import { Cond } from './RuleEditor';
import { newId, canTest, opsFor, hasOptions, isLayout } from './model';

const MAX = 10;

// Emails tab in Form settings: up to 10 notifications (each with an optional condition) and the auto-reply.
// Merge tags are inserted at the cursor of the last box you typed in.
export default function EmailsPanel( { config, setConfig } ) {
	const emails = config.emails;
	const [ open, setOpen ] = useState( emails.notify.length ? emails.notify[ 0 ].id : '' );
	const last = useRef( null );
	const put = ( next, key = 'emails' ) => setConfig( { ...config, emails: { ...emails, ...next } }, key );
	const setN = ( id, patch ) => put( { notify: emails.notify.map( ( n ) => ( n.id === id ? { ...n, ...patch } : n ) ) }, 'email-' + id );
	const setAR = ( patch ) => put( { autoReply: { ...emails.autoReply, ...patch } }, 'autoreply' );
	const answerFields = config.fields.filter( ( f ) => ! isLayout( f ) );
	const emailFields = config.fields.filter( ( f ) => f.type === 'email' );
	const testable = config.fields.filter( canTest );
	const byId = ( id ) => config.fields.find( ( f ) => f.id === id );
	const blank = () => {
		const f = testable[ 0 ];
		return { field: f.id, op: opsFor( f )[ 0 ], value: hasOptions( f ) ? ( f.options[ 0 ] || {} ).value || '' : '' };
	};

	// A text box that remembers itself as the place where a merge tag goes.
	const box = ( id, label, value, onChange, multiline = false, help = '' ) => {
		const Tag = multiline ? 'textarea' : 'input';
		return (
			<div>
				<label className="fmu-lab" htmlFor={ id }>{ label }</label>
				<Tag
					id={ id }
					className="fmu-in"
					value={ value || '' }
					rows={ multiline ? 5 : undefined }
					onChange={ ( e ) => onChange( e.target.value ) }
					onFocus={ ( e ) => {
						last.current = { el: e.target, set: onChange };
					} }
					aria-describedby={ help ? id + '-h' : undefined }
				/>
				{ help && <p className="fmu-help" id={ id + '-h' }>{ help }</p> }
			</div>
		);
	};
	const insert = ( tag ) => {
		const t = last.current;
		if ( ! t || ! document.body.contains( t.el ) ) {
			return;
		}
		const el = t.el;
		const a = el.selectionStart ?? el.value.length;
		const b = el.selectionEnd ?? a;
		t.set( el.value.slice( 0, a ) + tag + el.value.slice( b ) );
		requestAnimationFrame( () => {
			el.focus();
			el.setSelectionRange( a + tag.length, a + tag.length );
		} );
	};
	const tagBar = (
		<div className="fmu-tagbar" role="group" aria-label={ __( 'Insert an answer or detail', 'formume' ) }>
			<span className="fmu-caps">{ __( 'Insert', 'formume' ) }</span>
			{ [ [ '{all_fields}', __( 'All answers', 'formume' ) ], ...answerFields.map( ( f ) => [ '{' + f.id + '}', f.label || f.id ] ), [ '{form}', __( 'Form name', 'formume' ) ], [ '{page_url}', __( 'Page', 'formume' ) ], [ '{entry_url}', __( 'Link to the entry', 'formume' ) ], [ '{date}', __( 'Date', 'formume' ) ] ].map( ( [ tag, label ] ) => (
				<button key={ tag } type="button" className="fmu-chip" title={ tag } onMouseDown={ ( e ) => e.preventDefault() } onClick={ () => insert( tag ) }>{ label }</button>
			) ) }
		</div>
	);

	const add = () => {
		const id = newId( 'n_', emails.notify.map( ( n ) => n.id ) );
		put( { notify: [ ...emails.notify, { id, to: '{admin_email}', subject: __( 'New entry: {form}', 'formume' ), body: '{all_fields}', when: null } ] } );
		setOpen( id );
	};

	return (
		<div className="fmu-ins-b" role="tabpanel">
			<p className="fmu-help fmu-tight">{ __( 'Click a box, then a button below to insert an answer.', 'formume' ) }</p>
			{ tagBar }
			<div className="fmu-row fmu-between">
				<span className="fmu-lab">{ __( 'Notifications', 'formume' ) }</span>
				<span className="fmu-help fmu-tight">{ emails.notify.length } / { MAX }</span>
			</div>
			{ ! emails.notify.length && <p className="fmu-preview-sent">{ __( 'No one is told about new entries. Add a notification to get an email for each one.', 'formume' ) }</p> }
			{ emails.notify.map( ( n, i ) => {
				const on = open === n.id;
				const when = n.when;
				const items = when ? when.items : [];
				const setWhen = ( w ) => setN( n.id, { when: w && w.items.length ? w : null } );
				return (
					<div key={ n.id } className={ 'fmu-mailcard' + ( on ? ' open' : '' ) }>
						<button type="button" className="fmu-mailcard-h" aria-expanded={ on } onClick={ () => setOpen( on ? '' : n.id ) }>
							<Icon name="send" />
							<span><b>{ n.subject || __( 'New entry: {form}', 'formume' ) }</b><small>{ n.to || '{admin_email}' }{ when ? ' · ' + __( 'with a condition', 'formume' ) : '' }</small></span>
						</button>
						{ on && (
							<div className="fmu-mailcard-b">
								{ box( 'fmu-n-to-' + n.id, __( 'Send to', 'formume' ), n.to, ( v ) => setN( n.id, { to: v } ), false, __( 'Separate addresses with commas. {admin_email} is the site admin; an email field like {f_email} works too.', 'formume' ) ) }
								{ box( 'fmu-n-subj-' + n.id, __( 'Subject', 'formume' ), n.subject, ( v ) => setN( n.id, { subject: v } ) ) }
								{ box( 'fmu-n-body-' + n.id, __( 'Message', 'formume' ), n.body, ( v ) => setN( n.id, { body: v } ), true ) }
								{ testable.length > 0 && (
									<ToggleRow
										label={ __( 'Only send when answers match', 'formume' ) }
										checked={ !! when }
										onChange={ ( v ) => setWhen( v ? { match: 'all', items: [ blank() ] } : null ) }
									/>
								) }
								{ when && (
									<div className="fmu-rule">
										<div className="fmu-row">
											<span className="fmu-caps">{ __( 'Match', 'formume' ) }</span>
											<Seg label={ __( 'Match', 'formume' ) } value={ when.match } onChange={ ( v ) => setWhen( { ...when, match: v } ) } options={ [ { value: 'all', label: __( 'All', 'formume' ) }, { value: 'any', label: __( 'Any', 'formume' ) } ] } />
										</div>
										{ items.map( ( c, j ) => ( c.items ? null : (
											<Cond
												key={ j }
												uid={ n.id + '-' + j }
												testable={ testable }
												byId={ byId }
												c={ c }
												first={ j === 0 }
												word={ when.match === 'any' ? __( 'or', 'formume' ) : __( 'and', 'formume' ) }
												onChange={ ( v ) => setWhen( { ...when, items: items.map( ( x, k ) => ( k === j ? v : x ) ) } ) }
												onRemove={ () => setWhen( { ...when, items: items.filter( ( _, k ) => k !== j ) } ) }
											/>
										) ) ) }
										<button type="button" className="fmu-btn sm ghost" onClick={ () => setWhen( { ...when, items: [ ...items, blank() ] } ) }><Icon name="add" />{ when.match === 'any' ? __( 'Or…', 'formume' ) : __( 'And…', 'formume' ) }</button>
									</div>
								) }
								<button type="button" className="fmu-btn sm ghost" onClick={ () => put( { notify: emails.notify.filter( ( x ) => x.id !== n.id ) } ) }>
									<Icon name="trash" />{ sprintf( /* translators: %d: notification number. */ __( 'Remove notification %d', 'formume' ), i + 1 ) }
								</button>
							</div>
						) }
					</div>
				);
			} ) }
			{ emails.notify.length < MAX && <button type="button" className="fmu-btn soft" onClick={ add }><Icon name="add" />{ __( 'Add a notification', 'formume' ) }</button> }

			<div className="fmu-divh" />
			<span className="fmu-lab">{ __( 'Auto-reply', 'formume' ) }</span>
			{ emailFields.length ? (
				<>
					<ToggleRow
						label={ __( 'Send the visitor a copy', 'formume' ) }
						hint={ __( 'Goes to the address they typed, right after they send the form.', 'formume' ) }
						checked={ emails.autoReply.on }
						onChange={ ( v ) => setAR( { on: v, to: emails.autoReply.to || emailFields[ 0 ].id } ) }
					/>
					{ emails.autoReply.on && (
						<>
							{ emailFields.length > 1 && (
								<div>
									<label className="fmu-lab" htmlFor="fmu-ar-to">{ __( 'Email field', 'formume' ) }</label>
									<select id="fmu-ar-to" className="fmu-in" value={ emails.autoReply.to } onChange={ ( e ) => setAR( { to: e.target.value } ) }>
										{ emailFields.map( ( f ) => <option key={ f.id } value={ f.id }>{ f.label || f.id }</option> ) }
									</select>
								</div>
							) }
							{ box( 'fmu-ar-subj', __( 'Subject', 'formume' ), emails.autoReply.subject, ( v ) => setAR( { subject: v } ), false, __( 'Empty: "Thanks, we got your message".', 'formume' ) ) }
							{ box( 'fmu-ar-body', __( 'Message', 'formume' ), emails.autoReply.body, ( v ) => setAR( { body: v } ), true, __( 'Empty: a short thank-you with a copy of their answers.', 'formume' ) ) }
						</>
					) }
				</>
			) : (
				<p className="fmu-preview-sent">{ __( 'Add an Email field to the form to send visitors an automatic reply.', 'formume' ) }</p>
			) }
			<p className="fmu-help">{ sprintf( /* translators: %s: product name (Formume, or the agency's name). */ __( 'Sender, SMTP and the delivery log are in %s → Settings → Emails.', 'formume' ), BRAND ) }</p>
		</div>
	);
}
