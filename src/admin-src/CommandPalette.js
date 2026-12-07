import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { Icon } from './Icon';
import { Modal } from './ui';

// Ctrl K: type to find any action, arrows to move, Enter to run.
export default function CommandPalette( { commands, onClose } ) {
	const [ q, setQ ] = useState( '' );
	const [ at, setAt ] = useState( 0 );
	const list = commands.filter( ( c ) => ! q || c.label.toLowerCase().includes( q.trim().toLowerCase() ) ).slice( 0, 12 );
	const run = ( c ) => {
		onClose();
		c.run();
	};
	return (
		<Modal onClose={ onClose } labelledBy="fmu-cmd-label" className="fmu-cmd">
			<label id="fmu-cmd-label" className="fmu-sr" htmlFor="fmu-cmd-q">{ __( 'Search for an action', 'formume' ) }</label>
			<div className="fmu-cmd-in">
				<Icon name="search" />
				<input
					id="fmu-cmd-q"
					value={ q }
					placeholder={ __( 'Add a field, publish, open entries…', 'formume' ) }
					role="combobox"
					aria-expanded="true"
					aria-controls="fmu-cmd-list"
					aria-activedescendant={ list[ at ] ? 'fmu-cmd-' + at : undefined }
					onChange={ ( e ) => {
						setQ( e.target.value );
						setAt( 0 );
					} }
					onKeyDown={ ( e ) => {
						if ( e.key === 'ArrowDown' ) {
							e.preventDefault();
							setAt( Math.min( at + 1, list.length - 1 ) );
						} else if ( e.key === 'ArrowUp' ) {
							e.preventDefault();
							setAt( Math.max( at - 1, 0 ) );
						} else if ( e.key === 'Enter' && list[ at ] ) {
							e.preventDefault();
							run( list[ at ] );
						}
					} }
				/>
				<kbd className="fmu-kbd">Esc</kbd>
			</div>
			<ul id="fmu-cmd-list" role="listbox" aria-label={ __( 'Actions', 'formume' ) }>
				{ list.map( ( c, i ) => (
					// eslint-disable-next-line jsx-a11y/click-events-have-key-events -- keyboard handled on the input (combobox pattern).
					<li key={ c.id } id={ 'fmu-cmd-' + i } role="option" aria-selected={ i === at } className={ i === at ? 'on' : '' } onMouseEnter={ () => setAt( i ) } onClick={ () => run( c ) }>
						<Icon name={ c.icon } field={ !! c.field } />
						<span>{ c.label }</span>
						{ c.hint && <kbd className="fmu-kbd">{ c.hint }</kbd> }
					</li>
				) ) }
				{ ! list.length && <li className="fmu-cmd-none">{ __( 'Nothing matches that.', 'formume' ) }</li> }
			</ul>
		</Modal>
	);
}
