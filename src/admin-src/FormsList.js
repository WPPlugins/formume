import { __, sprintf } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import { Icon } from './Icon';
import { Switch, Seg } from './ui';
import { api } from './api';
import Empty from './Empty';

// Forms screen: the mockup's table. Completion and health columns fill in with Insights (D7).
export default function FormsList( { formsUrl, entriesUrl, onNew } ) {
	const [ view, setView ] = useState( 'all' );
	const [ forms, setForms ] = useState( null );
	const [ copied, setCopied ] = useState( '' );
	const [ error, setError ] = useState( '' );

	const load = () => api.forms( view === 'trash' ).then( setForms, ( e ) => setError( e.message ) );
	useEffect( () => {
		setForms( null );
		load();
	}, [ view ] );

	const open = ( id ) => window.location.assign( formsUrl + '&form=' + id );
	const toggleLive = async ( f, on ) => {
		try {
			if ( on ) {
				await api.publish( f.id, f.revision );
			} else {
				await api.unpublish( f.id );
			}
		} catch ( e ) {
			setError( e.message );
		}
		load();
	};
	// Form file: the form as JSON, to import on another site (Templates → Import a form).
	const exportForm = async ( f ) => {
		try {
			const file = await api.exportForm( f.id );
			const url = URL.createObjectURL( new Blob( [ JSON.stringify( file, null, 2 ) ], { type: 'application/json' } ) );
			const a = document.createElement( 'a' );
			a.href = url;
			a.download = f.slug + '.formume.json';
			document.body.appendChild( a );
			a.click();
			a.remove();
			setTimeout( () => URL.revokeObjectURL( url ), 1000 );
		} catch ( e ) {
			setError( e.message );
		}
	};
	const copy = ( slug ) => {
		const text = `[formume id="${ slug }"]`;
		const done = () => {
			setCopied( slug );
			setTimeout( () => setCopied( '' ), 1800 );
		};
		( navigator.clipboard ? navigator.clipboard.writeText( text ) : Promise.reject() ).then( done, () => window.prompt( __( 'Copy the shortcode:', 'formume' ), text ) ); // eslint-disable-line no-alert
	};

	if ( forms && ! forms.length && view === 'all' ) {
		return <Empty screen="forms" onAction={ onNew } />;
	}

	return (
		<div className="fmu-stack">
			<div className="fmu-row">
				<Seg label={ __( 'Show', 'formume' ) } value={ view } onChange={ setView } options={ [ { value: 'all', label: __( 'All forms', 'formume' ) }, { value: 'trash', label: __( 'Trash', 'formume' ) } ] } />
			</div>
			{ error && <p className="fmu-callout warn" role="alert"><Icon name="warning" />{ error }</p> }
			<div className="fmu-card">
				<table className="fmu-tbl">
					<thead>
						<tr>
							<th scope="col">{ __( 'Form', 'formume' ) }</th>
							<th scope="col">{ __( 'Live', 'formume' ) }</th>
							<th scope="col">{ __( 'Entries', 'formume' ) }</th>
							<th scope="col">{ __( 'Shortcode', 'formume' ) }</th>
							<th scope="col">{ __( 'Last change', 'formume' ) }</th>
							<th scope="col"><span className="fmu-sr">{ __( 'Actions', 'formume' ) }</span></th>
						</tr>
					</thead>
					<tbody>
						{ ! forms && <tr><td colSpan="6" className="fmu-help">{ __( 'Loading…', 'formume' ) }</td></tr> }
						{ forms && ! forms.length && <tr><td colSpan="6" className="fmu-help">{ __( 'The trash is empty.', 'formume' ) }</td></tr> }
						{ forms && forms.map( ( f ) => (
							<tr key={ f.id }>
								<td>
									<div className="fmu-fname">
										<span className="fmu-ic"><Icon name="forms" /></span>
										<div>
											{ view === 'trash' ? <b>{ f.title }</b> : <a href={ formsUrl + '&form=' + f.id }><b>{ f.title }</b></a> }
											<small>{ f.status === 'published' ? ( f.has_draft ? __( 'Published · has unpublished changes', 'formume' ) : __( 'Published', 'formume' ) ) : f.status === 'trash' ? __( 'In the trash', 'formume' ) : __( 'Draft', 'formume' ) }</small>
										</div>
									</div>
								</td>
								<td>{ view !== 'trash' && <Switch checked={ f.status === 'published' } onChange={ ( on ) => toggleLive( f, on ) } label={ sprintf( /* translators: %s: form name. */ __( '%s is live', 'formume' ), f.title ) } hideLabel /> }</td>
								<td>{ entriesUrl && view !== 'trash' ? <a className="fmu-count" href={ entriesUrl + '&form=' + f.id }>{ f.entries }</a> : f.entries }</td>
								<td>
									<button type="button" className="fmu-code" onClick={ () => copy( f.slug ) } aria-label={ __( 'Copy the shortcode', 'formume' ) }>
										<Icon name="code" />[formume id=&quot;{ f.slug }&quot;]
										{ copied === f.slug && <span className="fmu-copied" role="status">{ __( 'Copied', 'formume' ) }</span> }
									</button>
								</td>
								<td className="fmu-help">{ new Date( f.updated_at.replace( ' ', 'T' ) + 'Z' ).toLocaleString( [], { dateStyle: 'medium', timeStyle: 'short' } ) }</td>
								<td className="fmu-actions">
									{ view === 'trash' ? (
										<>
											<button type="button" className="fmu-btn sm" onClick={ () => api.restore( f.id ).then( load ) }>{ __( 'Restore', 'formume' ) }</button>
											<button type="button" className="fmu-btn sm ghost" onClick={ () => window.confirm( f.entries ? sprintf( /* translators: %d: number of entries. */ __( 'Delete this form for good, with its %d entries and their files?', 'formume' ), f.entries ) : __( 'Delete this form for good?', 'formume' ) ) && api.trash( f.id, true ).then( load ) }>{ __( 'Delete for good', 'formume' ) }</button>
										</>
									) : (
										<>
											<button type="button" className="fmu-btn sm" onClick={ () => open( f.id ) }>{ __( 'Edit', 'formume' ) }</button>
											<button type="button" className="fmu-btn icon ghost sm" aria-label={ sprintf( /* translators: %s: form name. */ __( 'Export %s as a file', 'formume' ), f.title ) } title={ __( 'Export as a file', 'formume' ) } onClick={ () => exportForm( f ) }><Icon name="export" /></button>
											<button type="button" className="fmu-btn icon ghost sm" aria-label={ sprintf( /* translators: %s: form name. */ __( 'Move %s to the trash', 'formume' ), f.title ) } onClick={ () => api.trash( f.id ).then( load ) }><Icon name="trash" /></button>
										</>
									) }
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			</div>
		</div>
	);
}
