import { __, sprintf, _n } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import { Icon } from '../Icon';
import { ProModal } from '../ui';
import { api } from '../api';
import ImportModal from './ImportModal';

// Pro templates are shown as information only (they open the Pro modal; nothing is locked in Free).
const PRO = [
	{ id: 'pro-order', title: __( 'Order with payment', 'formume' ), summary: __( 'Products, total, Stripe', 'formume' ), steps: 2, shape: [ 6, 6, 12 ], pro: true, category: 'leads' },
	{ id: 'pro-nps', title: __( 'Customer NPS survey', 'formume' ), summary: __( 'Score, reason, follow-up', 'formume' ), steps: 2, shape: [ 12, 12 ], pro: true, category: 'feedback' },
];

// The card's mini form at its natural size: every question of the first step, the button, and how many more
// steps follow. Cards grow with their form (masonry grid), so nothing is cut or shrunk.
// Pro templates and older data fall back to grey rows from `shape`.
function Sketch( { t } ) {
	if ( ! t.preview || ! t.preview.length ) {
		const rows = [];
		const shape = t.shape || [];
		for ( let i = 0; i < shape.length && rows.length < 3; i++ ) {
			if ( shape[ i ] <= 6 && shape[ i + 1 ] && shape[ i + 1 ] <= 6 ) {
				rows.push( 'two' );
				i++;
			} else {
				rows.push( 'one' );
			}
		}
		return (
			<div className="fmu-tprev" aria-hidden="true">
				{ t.pro && <span className="fmu-pro">Pro</span> }
				<i className="h" />
				{ rows.map( ( r, i ) => ( r === 'two' ? <div key={ i } className="two"><i className="box" /><i className="box" /></div> : <i key={ i } className="box" /> ) ) }
				<i className="btn" />
			</div>
		);
	}
	const field = ( f, i ) => {
		let body = <span className={ 'in' + ( f.kind === 'long' ? ' tall' : '' ) + ( [ 'select', 'country' ].includes( f.type ) ? ' chev' : '' ) } />;
		if ( f.kind === 'name' ) {
			body = <span className="pair"><span className="in" /><span className="in" /></span>;
		} else if ( [ 'radio', 'checkbox', 'imagechoice' ].includes( f.type ) && f.options.length ) {
			body = <span className="chips">{ f.options.map( ( o ) => <span key={ o }>{ o }</span> ) }</span>;
		} else if ( f.kind === 'consent' ) {
			return <span key={ i } className="f full consent"><span className="tick" />{ f.label }</span>;
		} else if ( f.kind === 'rating' ) {
			body = <span className="stars">★★★★★</span>;
		}
		return (
			<span key={ i } className={ 'f' + ( f.cols <= 6 ? '' : ' full' ) }>
				<span className="lb">{ f.label }</span>
				{ body }
			</span>
		);
	};
	return (
		<div className="fmu-tprev fmu-tmini" aria-hidden="true">
			<div className="grid">{ t.preview.map( field ) }</div>
			<span className="go">{ t.steps > 1 ? __( 'Next step', 'formume' ) : t.button || __( 'Send', 'formume' ) }</span>
			{ t.steps > 1 && <span className="more">{ sprintf( /* translators: %d: number of further steps. */ _n( '+ %d more step', '+ %d more steps', t.steps - 1, 'formume' ), t.steps - 1 ) }</span> }
		</div>
	);
}

export default function TemplatesScreen( { formsUrl, proUrl, themeButton } ) {
	const [ data, setData ] = useState( null );
	const [ cat, setCat ] = useState( 'all' );
	const [ q, setQ ] = useState( '' );
	const [ busy, setBusy ] = useState( '' );
	const [ pro, setPro ] = useState( null );
	const [ importing, setImporting ] = useState( false );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		api.templates().then( setData, ( e ) => setError( e.message ) );
	}, [] );

	const use = async ( t ) => {
		if ( t.pro ) {
			setPro( t );
			return;
		}
		setBusy( t.id );
		try {
			const res = await api.useTemplate( t.id );
			window.location.assign( formsUrl + '&form=' + res.id );
		} catch ( e ) {
			setError( e.message );
			setBusy( '' );
		}
	};

	// With Formume Pro the real Pro templates arrive from the server, so the two samples step aside.
	const all = data ? [ ...data.templates, ...( data.templates.some( ( t ) => t.id.startsWith( 'pro-' ) ) ? [] : PRO ) ] : [];
	const term = q.trim().toLowerCase();
	const shown = all.filter( ( t ) => ( cat === 'all' || t.category === cat ) && ( ! term || ( t.title + ' ' + t.summary ).toLowerCase().includes( term ) ) );

	return (
		<>
			<header className="fmu-top">
				<h1>{ __( 'Templates', 'formume' ) }</h1>
				<label className="fmu-cmdk fmu-search">
					<Icon name="search" />
					<span className="fmu-sr">{ __( 'Search templates', 'formume' ) }</span>
					<input type="search" value={ q } onChange={ ( e ) => setQ( e.target.value ) } placeholder={ data ? sprintf( /* translators: %d: number of templates. */ __( 'Search %d templates', 'formume' ), data.templates.length ) : '' } />
				</label>
				{ themeButton }
				<button type="button" className="fmu-btn" onClick={ () => setImporting( true ) }><Icon name="export" />{ __( 'Import a form', 'formume' ) }</button>
			</header>
			<main className="fmu-view fmu-stack">
				{ error && <p className="fmu-callout warn" role="alert"><Icon name="warning" />{ error }</p> }
				{ data && (
					<div className="fmu-catrow" role="group" aria-label={ __( 'Category', 'formume' ) }>
						{ [ [ 'all', __( 'All', 'formume' ) ], ...Object.entries( data.categories ) ].map( ( [ id, label ] ) => (
							<button key={ id } type="button" className={ 'fmu-cat' + ( cat === id ? ' on' : '' ) } aria-pressed={ cat === id } onClick={ () => setCat( id ) }>{ label }</button>
						) ) }
					</div>
				) }
				{ ! data && ! error && <p className="fmu-help">{ __( 'Loading…', 'formume' ) }</p> }
				{ data && ! shown.length && <p className="fmu-help">{ __( 'No template matches. Try another word, or start from a blank form.', 'formume' ) }</p> }
				<div className="fmu-tgrid">
					{ shown.map( ( t ) => (
						<button key={ t.id } type="button" className="fmu-card fmu-tcard" onClick={ () => use( t ) } disabled={ !! busy } aria-label={ t.pro ? sprintf( /* translators: %s: template name. */ __( '%s (Formume Pro)', 'formume' ), t.title ) : undefined }>
							<Sketch t={ t } />
							<span className="fmu-tbody">
								<b>{ busy === t.id ? __( 'Opening…', 'formume' ) : t.title }</b>
								<small>{ t.summary } · { sprintf( /* translators: %d: steps. */ t.steps === 1 ? __( '%d step', 'formume' ) : __( '%d steps', 'formume' ), t.steps ) }</small>
							</span>
						</button>
					) ) }
				</div>
			</main>
			{ pro && <ProModal title={ sprintf( /* translators: %s: template name. */ __( '%s is a Formume Pro template', 'formume' ), pro.title ) } icon="templates" onClose={ () => setPro( null ) } proUrl={ proUrl } /> }
			{ importing && <ImportModal formsUrl={ formsUrl } onClose={ () => setImporting( false ) } /> }
		</>
	);
}
