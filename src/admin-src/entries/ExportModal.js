import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { Icon } from '../Icon';
import { Modal } from '../ui';
import { STATUS } from './util';
import { EXT } from '../extensions';

// CSV export: one form at a time (each has its own columns), the inbox's status filter, an optional date range.
export default function ExportModal( { forms, form, status, search, exportUrl, onClose } ) {
	const [ pick, setPick ] = useState( form || forms[ 0 ].id );
	const [ st, setSt ] = useState( [ 'trash' ].includes( status ) ? 'all' : status );
	const [ from, setFrom ] = useState( '' );
	const [ to, setTo ] = useState( '' );
	// Add-on formats (Formume Pro: Excel, JSON) next to CSV.
	const formats = [ { value: 'csv', label: __( 'CSV', 'formume' ) }, ...EXT.exportFormats ];
	const [ format, setFormat ] = useState( 'csv' );
	const current = formats.find( ( x ) => x.value === format ) || formats[ 0 ];
	const href = exportUrl + '&' + new URLSearchParams( { form: pick, status: st, from, to, search, format } );

	return (
		<Modal onClose={ onClose } labelledBy="fmu-exp-title">
			<div className="fmu-modal-hero">
				<span className="fmu-hero-ic"><Icon name="export" /></span>
				<h2 id="fmu-exp-title">{ formats.length > 1 ? __( 'Export entries', 'formume' ) : __( 'Export entries as CSV', 'formume' ) }</h2>
				<p className="fmu-help">{ __( 'Opens in Excel, Numbers and Google Sheets. One column per question.', 'formume' ) }</p>
			</div>
			<div className="fmu-modal-b">
				<label className="fmu-lab" htmlFor="fmu-exp-form">{ __( 'Form', 'formume' ) }</label>
				<select id="fmu-exp-form" className="fmu-in" value={ pick } onChange={ ( e ) => setPick( Number( e.target.value ) ) }>
					{ forms.map( ( f ) => <option key={ f.id } value={ f.id }>{ f.title }</option> ) }
				</select>
				<label className="fmu-lab" htmlFor="fmu-exp-status">{ __( 'Entries', 'formume' ) }</label>
				<select id="fmu-exp-status" className="fmu-in" value={ st } onChange={ ( e ) => setSt( e.target.value ) }>
					<option value="all">{ __( 'All except spam', 'formume' ) }</option>
					<option value="starred">{ __( 'Starred', 'formume' ) }</option>
					{ [ 'new', 'reviewed', 'done', 'partial', 'spam' ].map( ( s ) => <option key={ s } value={ s }>{ STATUS[ s ].label }</option> ) }
				</select>
				<div className="fmu-two">
					<div>
						<label className="fmu-lab" htmlFor="fmu-exp-from">{ __( 'From', 'formume' ) }</label>
						<input id="fmu-exp-from" className="fmu-in" type="date" value={ from } max={ to || undefined } onChange={ ( e ) => setFrom( e.target.value ) } />
					</div>
					<div>
						<label className="fmu-lab" htmlFor="fmu-exp-to">{ __( 'To', 'formume' ) }</label>
						<input id="fmu-exp-to" className="fmu-in" type="date" value={ to } min={ from || undefined } onChange={ ( e ) => setTo( e.target.value ) } />
					</div>
				</div>
				{ formats.length > 1 && (
					<>
						<label className="fmu-lab" htmlFor="fmu-exp-format">{ __( 'File type', 'formume' ) }</label>
						<select id="fmu-exp-format" className="fmu-in" value={ format } onChange={ ( e ) => setFormat( e.target.value ) }>
							{ formats.map( ( x ) => <option key={ x.value } value={ x.value }>{ x.label }</option> ) }
						</select>
					</>
				) }
				{ search && <p className="fmu-help">{ __( 'Only entries that match your search are included.', 'formume' ) }</p> }
			</div>
			<div className="fmu-modal-f">
				<button type="button" className="fmu-btn" onClick={ onClose }>{ __( 'Cancel', 'formume' ) }</button>
				<a className="fmu-btn p" href={ href } onClick={ () => setTimeout( onClose, 300 ) }><Icon name="export" />{ format === 'csv' ? __( 'Download CSV', 'formume' ) : current.label }</a>
			</div>
		</Modal>
	);
}
