import { __, sprintf } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import { Icon } from '../Icon';
import { Seg, Switch } from '../ui';
import { api } from '../api';
import { STATUS, when, duration } from './util';
import { EXT } from '../extensions';

// One entry: answers, files, where the visitor came from, private notes. Answers can be edited (the change is logged as a note).
export default function Detail( { id, onClose, onChanged, onGone } ) {
	const [ e, setE ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ editing, setEditing ] = useState( false );
	const [ menu, setMenu ] = useState( false );
	const [ note, setNote ] = useState( '' );
	const [ copied, setCopied ] = useState( false );

	useEffect( () => {
		api.entry( id ).then( setE, ( err ) => setError( err.message ) );
	}, [ id ] );

	const patch = async ( data ) => {
		try {
			setE( await api.updateEntry( id, data ) );
			onChanged();
			return null;
		} catch ( err ) {
			if ( err.data && err.data.errors ) {
				return err.data.errors;
			}
			setError( err.message );
			return null;
		}
	};
	const trash = async ( force ) => {
		if ( force && ! window.confirm( __( 'Delete this entry for good, with its notes and files?', 'formume' ) ) ) { // eslint-disable-line no-alert
			return;
		}
		await api.trashEntry( id, force );
		onGone();
	};
	const restore = async () => {
		await api.bulk( [ id ], 'restore' );
		onGone();
	};
	const addNote = async () => {
		if ( ! note.trim() ) {
			return;
		}
		try {
			const notes = await api.addNote( id, note );
			setE( { ...e, notes } );
			setNote( '' );
		} catch ( err ) {
			setError( err.message );
		}
	};
	const removeNote = async ( nid ) => setE( { ...e, notes: await api.deleteNote( nid ) } );
	const copy = () => {
		const text = e.answers.map( ( a ) => a.label + ': ' + a.text ).join( '\n' );
		const done = () => {
			setCopied( true );
			setTimeout( () => setCopied( false ), 1800 );
		};
		( navigator.clipboard ? navigator.clipboard.writeText( text ) : Promise.reject() ).then( done, () => window.prompt( __( 'Copy the answers:', 'formume' ), text ) ); // eslint-disable-line no-alert
	};

	if ( error && ! e ) {
		return <p className="fmu-callout warn" role="alert"><Icon name="warning" />{ error }</p>;
	}
	if ( ! e ) {
		return <p className="fmu-help">{ __( 'Loading…', 'formume' ) }</p>;
	}

	const inbox = [ 'new', 'reviewed', 'done' ].includes( e.status );
	const st = STATUS[ e.status ] || STATUS.new;
	const m = e.meta;
	let path = m.page || '';
	try {
		path = m.page ? new URL( m.page ).pathname : '';
	} catch ( err ) {}

	return (
		<>
			<div className="fmu-dhead">
				<button type="button" className="fmu-btn icon ghost fmu-dback" onClick={ onClose } aria-label={ __( 'Back to the list', 'formume' ) }><Icon name="close" /></button>
				<div className="fmu-dtitle">
					<h2>{ e.title }</h2>
					<small>{ [ e.email, e.form, when( e.created_at ) ].filter( Boolean ).join( ' · ' ) }</small>
				</div>
				<div className="fmu-dacts">
				<button type="button" className={ 'fmu-btn icon ghost fmu-star' + ( e.starred ? ' on' : '' ) } aria-pressed={ e.starred } aria-label={ __( 'Star', 'formume' ) } onClick={ () => patch( { starred: ! e.starred } ) }><Icon name="star" /></button>
				{ inbox ? (
					<Seg label={ __( 'Entry status', 'formume' ) } value={ e.status } onChange={ ( v ) => patch( { status: v } ) } options={ [ 'new', 'reviewed', 'done' ].map( ( s ) => ( { value: s, label: STATUS[ s ].label } ) ) } />
				) : (
					<span className={ 'fmu-pill ' + st.pill }>{ st.icon && <Icon name={ st.icon } /> }{ st.label }</span>
				) }
				{ e.status === 'spam' && <button type="button" className="fmu-btn sm" onClick={ () => patch( { status: 'new' } ) }>{ __( 'Not spam', 'formume' ) }</button> }
				{ e.status === 'trash' && <button type="button" className="fmu-btn sm" onClick={ restore }>{ __( 'Restore', 'formume' ) }</button> }
				<div className="fmu-menu-wrap">
					<button type="button" className="fmu-btn icon ghost" aria-label={ __( 'More', 'formume' ) } aria-expanded={ menu } onClick={ () => setMenu( ! menu ) }><Icon name="more" /></button>
					{ menu && (
						<div className="fmu-menu" role="menu" onClick={ () => setMenu( false ) } onKeyDown={ ( ev ) => ev.key === 'Escape' && setMenu( false ) }>
							{ e.edit.length > 0 && <button type="button" role="menuitem" onClick={ () => setEditing( true ) }><Icon name="style" />{ __( 'Edit answers', 'formume' ) }</button> }
							{ EXT.entryActions.map( ( x ) => <a key={ x.label } role="menuitem" className="fmu-menu-a" href={ x.href( e ) }><Icon name={ x.icon || 'export' } />{ x.label }</a> ) }
							<button type="button" role="menuitem" onClick={ () => window.print() }><Icon name="preview" />{ __( 'Print', 'formume' ) }</button>
							{ inbox && <button type="button" role="menuitem" onClick={ () => patch( { status: 'spam' } ) }><Icon name="spam" />{ __( 'Mark as spam', 'formume' ) }</button> }
							{ e.status === 'partial' && <button type="button" role="menuitem" onClick={ () => patch( { status: 'new' } ) }><Icon name="done" />{ __( 'Move to the inbox as New', 'formume' ) }</button> }
							<button type="button" role="menuitem" className="bad" onClick={ () => trash( true ) }><Icon name="trash" />{ __( 'Delete for good', 'formume' ) }</button>
						</div>
					) }
				</div>
				</div>
			</div>
			{ error && <p className="fmu-callout warn" role="alert"><Icon name="warning" />{ error }</p> }
			<div className="fmu-dcols">
				<div className="fmu-stack">
					{ editing ? (
						<EditAnswers fields={ e.edit } onCancel={ () => setEditing( false ) } onSave={ async ( data ) => {
							const errors = await patch( { data } );
							if ( ! errors ) {
								setEditing( false );
							}
							return errors;
						} } />
					) : (
						<div className="fmu-card fmu-answers">
							{ ! e.answers.length && <div className="fmu-ans wide fmu-help">{ __( 'No answers were given.', 'formume' ) }</div> }
							{ e.answers.map( ( a ) => (
								<div key={ a.id } className={ 'fmu-ans' + ( a.wide ? ' wide' : '' ) }>
									<span className="fmu-caps">{ a.label }</span>
									{ a.files ? (
										<div className="fmu-row fmu-flexwrap">
											{ a.files.map( ( f ) => (
												<span key={ f.url } className="fmu-filechip"><Icon name="file" field />{ f.name } · { f.size }<a className="fmu-btn sm ghost" href={ f.url }><Icon name="export" />{ __( 'Download', 'formume' ) }</a></span>
											) ) }
										</div>
									) : <div className="fmu-ans-t">{ a.text }</div> }
								</div>
							) ) }
						</div>
					) }
					{ ! editing && (
						<div className="fmu-row fmu-flexwrap fmu-noprint">
							{ e.email && <a className="fmu-btn" href={ 'mailto:' + e.email }><Icon name="send" />{ __( 'Reply by email', 'formume' ) }</a> }
							<button type="button" className="fmu-btn" onClick={ copy }><Icon name="duplicate" />{ copied ? __( 'Copied', 'formume' ) : __( 'Copy answers', 'formume' ) }</button>
							{ e.status !== 'trash' && <button type="button" className="fmu-btn ghost" onClick={ () => trash( false ) }><Icon name="trash" />{ __( 'Move to trash', 'formume' ) }</button> }
						</div>
					) }
				</div>
				<div className="fmu-stack">
					<div className="fmu-card fmu-metal">
						<span className="fmu-caps">{ __( 'Where they came from', 'formume' ) }</span>
						{ path && <div><span>{ __( 'Page', 'formume' ) }</span><b title={ m.page }>{ path }</b></div> }
						<div><span>{ __( 'Referrer', 'formume' ) }</span><b>{ m.referrer || __( 'Direct', 'formume' ) }</b></div>
						{ m.campaign && <div><span>{ __( 'Campaign', 'formume' ) }</span><b>{ m.campaign }</b></div> }
						{ m.seconds !== undefined && <div><span>{ __( 'Time to finish', 'formume' ) }</span><b>{ duration( m.seconds ) }</b></div> }
						{ m.device && <div><span>{ __( 'Device', 'formume' ) }</span><b>{ { desktop: __( 'Desktop', 'formume' ), mobile: __( 'Phone', 'formume' ), tablet: __( 'Tablet', 'formume' ) }[ m.device ] || m.device }</b></div> }
						{ m.stopped && <div><span>{ __( 'Stopped at', 'formume' ) }</span><b>{ m.stopped }</b></div> }
						{ ( m.lines || [] ).map( ( l, i ) => <div key={ 'x' + i }><span>{ l.label }</span><b className={ l.tone ? 'fmu-tone-' + l.tone : undefined }>{ l.value }</b></div> ) }
						{ m.resume && <div><span>{ __( 'Saved for later', 'formume' ) }</span><b>{ __( 'They have a link to finish it', 'formume' ) }</b></div> }
						{ m.spam && <p className="fmu-callout warn"><Icon name="spam" />{ m.spam }</p> }
						{ m.webhook && <p className="fmu-callout warn"><Icon name="warning" />{ sprintf( /* translators: %s: reason. */ __( 'Not sent to the webhook: %s', 'formume' ), m.webhook ) }</p> }
					</div>
					<div className="fmu-card fmu-notes">
						<span className="fmu-caps"><Icon name="note" />{ __( 'Private notes', 'formume' ) }</span>
						{ e.notes.map( ( n ) => (
							<div key={ n.id } className="fmu-note-i">
								{ n.text }
								<small>{ n.user } · { when( n.at ) }
									{ n.mine && <button type="button" className="fmu-linkbtn" onClick={ () => removeNote( n.id ) } aria-label={ __( 'Remove this note', 'formume' ) }>{ __( 'Remove', 'formume' ) }</button> }
								</small>
							</div>
						) ) }
						<label className="fmu-sr" htmlFor={ 'fmu-note-' + id }>{ __( 'Add a note', 'formume' ) }</label>
						<textarea id={ 'fmu-note-' + id } className="fmu-in fmu-noprint" value={ note } onChange={ ( ev ) => setNote( ev.target.value ) } placeholder={ __( 'Add a note only your team can see', 'formume' ) }
							onKeyDown={ ( ev ) => ( ev.ctrlKey || ev.metaKey ) && ev.key === 'Enter' && addNote() } />
						{ note.trim() && <button type="button" className="fmu-btn sm p fmu-noprint" onClick={ addNote }>{ __( 'Add note', 'formume' ) }</button> }
					</div>
				</div>
			</div>
		</>
	);
}

// Edit answers: one control per field, checked on the server like a visitor's answer (nothing is required here).
function EditAnswers( { fields, onSave, onCancel } ) {
	const [ values, setValues ] = useState( () => Object.fromEntries( fields.map( ( f ) => [ f.id, f.value ] ) ) );
	const [ errors, setErrors ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const set = ( fid, v ) => setValues( { ...values, [ fid ]: v } );
	const save = async () => {
		setBusy( true );
		const changed = {};
		fields.forEach( ( f ) => {
			if ( JSON.stringify( values[ f.id ] ) !== JSON.stringify( f.value ) ) {
				changed[ f.id ] = values[ f.id ] === null || values[ f.id ] === undefined ? '' : values[ f.id ];
			}
		} );
		const errs = Object.keys( changed ).length ? await onSave( changed ) : ( onCancel(), null );
		setErrors( errs || {} );
		setBusy( false );
	};
	const TYPE = { email: 'email', url: 'url', phone: 'tel', date: 'date', time: 'time' };

	return (
		<div className="fmu-card fmu-edit">
			{ fields.map( ( f ) => {
				const fid = 'fmu-ed-' + f.id;
				const v = values[ f.id ];
				const err = errors[ f.id ];
				const desc = err ? { 'aria-describedby': fid + '-e', 'aria-invalid': true } : {};
				let control;
				if ( f.kind === 'name' || f.kind === 'address' ) {
					const parts = f.kind === 'name'
						? [ [ 'first', __( 'First name', 'formume' ) ], [ 'last', __( 'Last name', 'formume' ) ] ]
						: [ [ 'line1', __( 'Street', 'formume' ) ], [ 'line2', __( 'Apartment, suite', 'formume' ) ], [ 'city', __( 'Town or city', 'formume' ) ], [ 'region', __( 'Region', 'formume' ) ], [ 'postcode', __( 'Postcode', 'formume' ) ], [ 'country', __( 'Country', 'formume' ) ] ];
					control = (
						<fieldset className="fmu-ed-parts" { ...desc }>
							<legend className="fmu-lab">{ f.label }</legend>
							{ parts.map( ( [ k, l ] ) => (
								<input key={ k } className="fmu-in" aria-label={ l } placeholder={ l } value={ ( v && v[ k ] ) || '' } onChange={ ( ev ) => set( f.id, { ...( v || {} ), [ k ]: ev.target.value } ) } />
							) ) }
						</fieldset>
					);
				} else if ( f.kind === 'one' ) {
					control = (
						<select id={ fid } className="fmu-in" value={ v || '' } onChange={ ( ev ) => set( f.id, ev.target.value || null ) } { ...desc }>
							<option value="">{ __( '— No answer —', 'formume' ) }</option>
							{ f.options.map( ( o ) => <option key={ o.value } value={ o.value }>{ o.label }</option> ) }
						</select>
					);
				} else if ( f.kind === 'many' ) {
					const list = Array.isArray( v ) ? v : [];
					control = (
						<fieldset className="fmu-ed-many" { ...desc }>
							<legend className="fmu-lab">{ f.label }</legend>
							{ f.options.map( ( o ) => (
								<label key={ o.value }><input type="checkbox" checked={ list.includes( o.value ) } onChange={ () => set( f.id, list.includes( o.value ) ? list.filter( ( x ) => x !== o.value ) : [ ...list, o.value ] ) } />{ o.label }</label>
							) ) }
						</fieldset>
					);
				} else if ( f.kind === 'consent' ) {
					control = <Switch checked={ !! v } onChange={ ( on ) => set( f.id, on ? '1' : '' ) } label={ f.label } />;
				} else if ( f.kind === 'long' ) {
					control = <textarea id={ fid } className="fmu-in" value={ v || '' } onChange={ ( ev ) => set( f.id, ev.target.value ) } { ...desc } />;
				} else {
					const numeric = [ 'number', 'rating' ].includes( f.kind );
					control = <input id={ fid } className="fmu-in" type={ numeric ? 'number' : TYPE[ f.type ] || 'text' } value={ v === null || v === undefined ? '' : v } onChange={ ( ev ) => set( f.id, ev.target.value ) } { ...desc } />;
				}
				const grouped = [ 'name', 'address', 'many', 'consent' ].includes( f.kind );
				return (
					<div key={ f.id } className="fmu-ed-f">
						{ ! grouped && <label className="fmu-lab" htmlFor={ fid }>{ f.label }</label> }
						{ control }
						{ err && <p className="fmu-err" id={ fid + '-e' }>{ err }</p> }
					</div>
				);
			} ) }
			<div className="fmu-row">
				<button type="button" className="fmu-btn p" onClick={ save } disabled={ busy }>{ busy ? __( 'Saving…', 'formume' ) : __( 'Save answers', 'formume' ) }</button>
				<button type="button" className="fmu-btn ghost" onClick={ onCancel }>{ __( 'Cancel', 'formume' ) }</button>
				<p className="fmu-help">{ sprintf( /* translators: %s: Private notes. */ __( 'Changes are listed in %s.', 'formume' ), __( 'Private notes', 'formume' ) ) }</p>
			</div>
		</div>
	);
}
