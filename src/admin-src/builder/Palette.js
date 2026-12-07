import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { Icon } from '../Icon';
import { FIELD_TYPES } from '../icons.generated';
import { TYPE_LABEL, GROUP_LABEL } from './model';
import { EXT } from '../extensions';

// Shorter names for the one-line field pills (the full name is the tooltip and the screen-reader label).
const SHORT = { nps: __( 'NPS', 'formume' ), richtext: __( 'Rich text', 'formume' ), places: __( 'Find address', 'formume' ) };

// Left panel: every approved field, grouped. Click (or Enter) adds after the selected field; drag drops it anywhere.
export default function Palette( { onAdd, onAddStep, onPro } ) {
	const [ q, setQ ] = useState( '' );
	const groups = [ ...new Set( FIELD_TYPES.map( ( t ) => t.group ) ) ];
	const match = ( t ) => ! q || ( TYPE_LABEL[ t.id ] || t.label ).toLowerCase().includes( q.trim().toLowerCase() );
	let shown = 0;

	return (
		<div className="fmu-pal">
			<label className="fmu-sr" htmlFor="fmu-pal-q">{ __( 'Search fields', 'formume' ) }</label>
			<div className="fmu-pal-search">
				<Icon name="search" />
				<input id="fmu-pal-q" type="search" placeholder={ __( 'Search fields', 'formume' ) } value={ q } onChange={ ( e ) => setQ( e.target.value ) } />
			</div>
			{ groups.map( ( g ) => {
				const list = FIELD_TYPES.filter( ( t ) => t.group === g && match( t ) );
				if ( ! list.length ) {
					return null;
				}
				shown += list.length;
				const pro = list[ 0 ].tier === 'pro';
				return (
					<div className="fmu-pal-g" key={ g }>
						<h4>{ GROUP_LABEL[ g ] || g }{ pro && <span className="fmu-pro">Pro</span> }</h4>
						<div className="fmu-pal-tiles">
							{ list.map( ( t ) => {
								const label = TYPE_LABEL[ t.id ] || t.label;
								const isPro = t.tier === 'pro' && ! EXT.fields[ t.id ]; // With Formume Pro active its fields simply work.
								const add = () => ( isPro ? onPro( t.id ) : t.id === 'step' ? onAddStep() : onAdd( t.id ) );
								return (
									<button
										key={ t.id }
										type="button"
										className={ 'fmu-pal-t' + ( isPro ? ' is-pro' : '' ) }
										draggable={ ! isPro && t.id !== 'step' }
										onDragStart={ ( e ) => {
											e.dataTransfer.setData( 'application/x-formume-type', t.id );
											e.dataTransfer.effectAllowed = 'copy';
										} }
										onClick={ add }
										title={ label }
										aria-label={ isPro ? label + ' (Pro)' : /* translators: %s: field type. */ __( 'Add %s', 'formume' ).replace( '%s', label ) }
									>
										<span className="fmu-ic"><Icon name={ t.id } field /></span>
										<span className="fmu-pal-n">{ SHORT[ t.id ] || label }</span>
									</button>
								);
							} ) }
						</div>
					</div>
				);
			} ) }
			{ ! shown && <p className="fmu-help">{ __( 'No field matches that search.', 'formume' ) }</p> }
		</div>
	);
}
