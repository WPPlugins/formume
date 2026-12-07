import { __ } from '@wordpress/i18n';
import { Icon } from '../Icon';
import { KIND } from './model';
import { EXT } from '../extensions';

// What a field looks like on the canvas (a calm sketch; Preview shows the real form).
const HINT = {
	email: 'name@example.com', phone: '+44 20 7946 0000', url: 'example.com', number: '0', date: __( 'dd / mm / yyyy', 'formume' ), time: '14:30',
};

export default function FieldPreview( { f } ) {
	const kind = KIND[ f.type ];
	const star = f.required ? <span className="fmu-req" aria-hidden="true"> *</span> : null;
	const label = <span className="fmu-lab">{ f.label || <em>{ __( 'No label yet', 'formume' ) }</em> }{ star }</span>;

	const Own = EXT.fields[ f.type ] && EXT.fields[ f.type ].Preview;
	if ( Own ) {
		return <Own f={ f } />;
	}
	if ( f.type === 'heading' ) {
		return <div className={ 'fmu-fp-h fmu-fp-h' + f.level }>{ f.label || __( 'Heading', 'formume' ) }</div>;
	}
	if ( f.type === 'content' ) {
		return <div className="fmu-fp-content">{ ( f.html || '' ).replace( /<[^>]+>/g, ' ' ).trim() || __( 'Content block', 'formume' ) }</div>;
	}
	if ( f.type === 'divider' ) {
		return <hr className="fmu-fp-hr" />;
	}
	if ( f.type === 'hidden' ) {
		return <div className="fmu-fp-hidden"><Icon name="hidden" field />{ f.label || __( 'Hidden value', 'formume' ) }<small>{ __( 'Not shown to visitors', 'formume' ) }</small></div>;
	}
	if ( kind === 'consent' ) {
		return <div className="fmu-fp-consent"><span className="fmu-fp-box" />{ f.label }{ star }</div>;
	}

	let body;
	if ( kind === 'name' ) {
		body = <div className="fmu-fp-two"><span className="fmu-fake">{ __( 'First name', 'formume' ) }</span><span className="fmu-fake">{ __( 'Last name', 'formume' ) }</span></div>;
	} else if ( kind === 'address' ) {
		body = <><span className="fmu-fake">{ __( 'Street and number', 'formume' ) }</span><div className="fmu-fp-two"><span className="fmu-fake">{ __( 'Town or city', 'formume' ) }</span><span className="fmu-fake">{ __( 'Postcode', 'formume' ) }</span></div></>;
	} else if ( kind === 'long' ) {
		body = <span className="fmu-fake tall">{ f.placeholder }</span>;
	} else if ( [ 'select', 'country', 'multiselect' ].includes( f.type ) ) {
		body = <span className="fmu-fake chev">{ f.type === 'country' ? __( 'United Kingdom', 'formume' ) : f.placeholder || __( 'Choose…', 'formume' ) }</span>;
	} else if ( f.type === 'imagechoice' ) {
		body = <div className="fmu-fp-images">{ ( f.options || [] ).slice( 0, 4 ).map( ( o ) => <span key={ o.value }><i />{ o.label }</span> ) }</div>;
	} else if ( kind === 'one' || kind === 'many' ) {
		body = <div className="fmu-chips">{ ( f.options || [] ).slice( 0, 6 ).map( ( o ) => <span key={ o.value }>{ o.label }</span> ) }</div>;
	} else if ( kind === 'rating' ) {
		body = <div className="fmu-fp-stars">{ Array.from( { length: f.max || 5 }, ( _, i ) => <Icon key={ i } name="star" /> ) }</div>;
	} else if ( f.type === 'slider' ) {
		body = <div className="fmu-fp-slider"><i /><b>{ f.min ?? 0 } – { f.max ?? 100 }</b></div>;
	} else if ( kind === 'calc' ) {
		body = <span className="fmu-fake calc">{ ( f.prefix || '' ) + ( 0 ).toFixed( f.decimals ?? 2 ) + ( f.suffix || '' ) }<small>{ f.formula ? '= ' + f.formula : __( 'Add a formula', 'formume' ) }</small></span>;
	} else if ( f.type === 'color' ) {
		body = <span className="fmu-fp-swatch" />;
	} else if ( kind === 'file' ) {
		body = <span className="fmu-fake drop"><Icon name="file" field />{ __( 'Drop files here or choose files', 'formume' ) }</span>;
	} else {
		body = <span className="fmu-fake">{ f.placeholder || HINT[ f.type ] || '' }</span>;
	}
	return (
		<>
			{ label }
			{ body }
			{ f.help && <span className="fmu-fp-help">{ f.help }</span> }
		</>
	);
}
