import { __, sprintf, _n } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { Icon } from '../Icon';
import { a11yIssues } from './model';

const TEXT = {
	label: __( 'This field has no label. Screen readers will not say what it asks.', 'formume' ),
	placeholder: __( 'Only a placeholder, no label: the hint disappears as people type. Add a label.', 'formume' ),
	same: __( 'The placeholder repeats the label. Use it for an example instead, like name@example.com.', 'formume' ),
	choices: __( 'A choice needs at least two options.', 'formume' ),
	alt: __( 'An image choice has no text. It is read out as the image\'s description.', 'formume' ),
	accent: __( 'The accent colour is pale on white: choices and focus rings will be hard to see.', 'formume' ),
};

// Accessibility check while building: a count in the top bar; each tip opens the field it is about.
export default function A11yCheck( { config, onPick } ) {
	const [ open, setOpen ] = useState( false );
	const issues = a11yIssues( config );
	const label = ( id ) => {
		const f = config.fields.find( ( x ) => x.id === id );
		return f ? f.label || f.placeholder || id : __( 'Design', 'formume' );
	};
	return (
		<div className="fmu-menu-wrap">
			<button type="button" className={ 'fmu-btn ghost fmu-a11y' + ( issues.length ? ' has' : '' ) } aria-expanded={ open } onClick={ () => setOpen( ! open ) }>
				<Icon name={ issues.length ? 'warning' : 'done' } />
				{ issues.length ? sprintf( /* translators: %d: number of tips. */ _n( '%d accessibility tip', '%d accessibility tips', issues.length, 'formume' ), issues.length ) : __( 'Accessible', 'formume' ) }
			</button>
			{ open && (
				<div className="fmu-menu fmu-a11y-list" role="dialog" aria-label={ __( 'Accessibility check', 'formume' ) } onKeyDown={ ( e ) => e.key === 'Escape' && setOpen( false ) }>
					{ ! issues.length && <p className="fmu-help fmu-tight">{ __( 'Every field has a label and the colours read well.', 'formume' ) }</p> }
					{ issues.map( ( i, n ) => (
						<button key={ n } type="button" onClick={ () => {
							setOpen( false );
							onPick( i.field );
						} }>
							<Icon name={ i.level === 'bad' ? 'warning' : 'info' } />
							<span><b>{ label( i.field ) }</b>{ TEXT[ i.key ] }</span>
						</button>
					) ) }
				</div>
			) }
		</div>
	);
}
