import { __, sprintf, _n } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import { Icon } from '../Icon';
import { Modal, ToggleRow, BRAND } from '../ui';
import { api } from '../api';

// Import: a Formume form file, or forms from another form plugin on this site (Contact Form 7, WPForms, Gravity Forms…)
// with a report of what could not come over. With Formume Pro, old entries can come along.
// start: 'file', 'auto' (the first plugin with forms here) or a source id.
export default function ImportModal( { formsUrl, onClose, start = 'file' } ) {
	const [ tab, setTab ] = useState( start === 'auto' ? '' : start );
	const [ data, setData ] = useState( null );
	const [ picked, setPicked ] = useState( [] );
	const [ entries, setEntries ] = useState( true );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ done, setDone ] = useState( null );

	useEffect( () => {
		api.importSources().then(
			( r ) => {
				setData( r );
				if ( start === 'auto' ) {
					const first = Object.keys( r.sources ).find( ( k ) => r.sources[ k ].forms.length );
					setTab( first || 'file' );
				}
			},
			( e ) => {
				setError( e.message );
				setTab( ( t ) => t || 'file' );
			}
		);
	}, [] );
	useEffect( () => {
		setPicked( [] );
		setError( '' );
		setDone( null );
	}, [ tab ] );

	const fromFile = async ( e ) => {
		const file = e.target.files[ 0 ];
		if ( ! file ) {
			return;
		}
		setBusy( true );
		setError( '' );
		try {
			const res = await api.importFile( await file.text() );
			window.location.assign( formsUrl + '&form=' + res.id );
		} catch ( err ) {
			setError( err.message );
			setBusy( false );
		}
	};
	const run = async () => {
		setBusy( true );
		setError( '' );
		try {
			setDone( ( await api.importRun( tab, picked, !! ( data && data.entries && entries ) ) ).imported );
		} catch ( err ) {
			setError( err.message );
		}
		setBusy( false );
	};

	const sources = data ? data.sources : {};
	const found = Object.keys( sources ).filter( ( k ) => sources[ k ].forms.length );
	const missing = Object.keys( sources ).filter( ( k ) => ! sources[ k ].forms.length ).map( ( k ) => sources[ k ].label );
	const src = sources[ tab ];
	const list = src ? src.forms : [];
	const plugin = src ? src.label : '';
	const all = list.length > 0 && picked.length === list.length;

	return (
		<Modal onClose={ onClose } labelledBy="fmu-imp-title" className="fmu-wide-modal">
			<div className="fmu-modal-hero">
				<span className="fmu-hero-ic"><Icon name="export" /></span>
				<h2 id="fmu-imp-title">{ __( 'Import a form', 'formume' ) }</h2>
				<label className="fmu-lab fmu-sr" htmlFor="fmu-imp-from">{ __( 'Import from', 'formume' ) }</label>
				<select id="fmu-imp-from" className="fmu-in fmu-imp-from" value={ tab } onChange={ ( e ) => setTab( e.target.value ) } disabled={ busy }>
					{ ! tab && <option value="">{ __( 'Looking for forms…', 'formume' ) }</option> }
					{ found.map( ( k ) => (
						<option key={ k } value={ k }>{ sprintf( /* translators: 1: plugin name, 2: number of forms. */ _n( '%1$s (%2$d form)', '%1$s (%2$d forms)', sources[ k ].forms.length, 'formume' ), sources[ k ].label, sources[ k ].forms.length ) }</option>
					) ) }
					<option value="file">{ sprintf( /* translators: %s: product name (Formume, or the agency's name). */ __( '%s file', 'formume' ), BRAND ) }</option>
				</select>
			</div>
			<div className="fmu-modal-b">
				{ error && <p className="fmu-callout warn" role="alert"><Icon name="warning" />{ error }</p> }
				{ tab === 'file' && (
					<>
						<p className="fmu-help fmu-tight">{ sprintf( /* translators: %s: product name (Formume, or the agency's name). */ __( 'Choose a .json file exported from %s on any site (Forms → Export). It opens as a new draft.', 'formume' ), BRAND ) }</p>
						<label className="fmu-btn fmu-filepick">
							<Icon name="add" />{ busy ? __( 'Importing…', 'formume' ) : __( 'Choose a form file', 'formume' ) }
							<input type="file" accept=".json,application/json" onChange={ fromFile } disabled={ busy } />
						</label>
						{ data && ! found.length && <p className="fmu-help">{ __( 'No forms from other form plugins were found on this site. The other plugin must be installed (and usually active) for its forms to show up here.', 'formume' ) }</p> }
					</>
				) }
				{ src && ! done && (
					<>
						<p className="fmu-help fmu-tight">{ sprintf( /* translators: %s: plugin name. */ __( 'Fields, choices, required fields, steps, emails and messages come over as new drafts. Nothing in %s is changed.', 'formume' ), plugin ) }</p>
						<label className="fmu-implist-all"><input type="checkbox" checked={ all } onChange={ () => setPicked( all ? [] : list.map( ( f ) => f.id ) ) } />{ __( 'Select all', 'formume' ) }</label>
						<ul className="fmu-implist">
							{ list.map( ( f ) => (
								<li key={ f.id }><label><input type="checkbox" checked={ picked.includes( f.id ) } onChange={ () => setPicked( picked.includes( f.id ) ? picked.filter( ( x ) => x !== f.id ) : [ ...picked, f.id ] ) } />{ f.title || '#' + f.id }</label></li>
							) ) }
						</ul>
						{ data.entries ? (
							<ToggleRow label={ __( 'Bring old entries too', 'formume' ) } hint={ __( 'Answers people already sent come over into Entries, with their dates.', 'formume' ) } checked={ entries } onChange={ setEntries } />
						) : (
							<p className="fmu-help">{ __( 'Old entries can come over too with Formume Pro.', 'formume' ) }</p>
						) }
					</>
				) }
				{ data && tab !== '' && missing.length > 0 && ! done && (
					<p className="fmu-help fmu-imp-also">{ sprintf( /* translators: %s: list of plugin names. */ __( 'Also imports from: %s (none found on this site).', 'formume' ), missing.join( ', ' ) ) }</p>
				) }
				{ done && (
					<div className="fmu-stack">
						{ ! done.length && <p className="fmu-help">{ __( 'Nothing was imported.', 'formume' ) }</p> }
						{ done.map( ( d ) => (
							<div key={ d.source } className="fmu-tip ok">
								<span className="fmu-ic"><Icon name="done" /></span>
								<div>
									<p><b>{ d.title }</b> { sprintf( /* translators: 1: fields, 2: steps, 3: emails. */ __( '%1$d fields, %2$d steps, %3$d emails.', 'formume' ), d.fields, d.steps, d.emails ) }{ typeof d.entries === 'number' && ' ' + sprintf( /* translators: %d: number of entries. */ _n( '%d entry.', '%d entries.', d.entries, 'formume' ), d.entries ) }</p>
									{ d.report.length > 0 && <ul className="fmu-report">{ d.report.map( ( r, i ) => <li key={ i }>{ r }</li> ) }</ul> }
								</div>
								<a className="fmu-btn sm soft" href={ formsUrl + '&form=' + d.id }>{ __( 'Open', 'formume' ) }</a>
							</div>
						) ) }
					</div>
				) }
			</div>
			<div className="fmu-modal-f">
				<button type="button" className="fmu-btn" onClick={ onClose }>{ done ? __( 'Close', 'formume' ) : __( 'Cancel', 'formume' ) }</button>
				{ src && ! done && (
					<button type="button" className="fmu-btn p" disabled={ ! picked.length || busy } onClick={ run }>
						{ busy ? __( 'Importing…', 'formume' ) : sprintf( /* translators: %d: number of forms. */ _n( 'Import %d form', 'Import %d forms', picked.length || 1, 'formume' ), picked.length || 1 ) }
					</button>
				) }
			</div>
		</Modal>
	);
}
