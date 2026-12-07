import { __, sprintf } from '@wordpress/i18n';
import { useState, useEffect, useRef } from '@wordpress/element';
import { Icon } from '../Icon';
import { Seg, Picker } from '../ui';
import { api } from '../api';
import Empty from '../Empty';

const fmt = ( n ) => ( n === null || n === undefined ? '—' : Number( n ).toLocaleString() );

function Delta( { v, points = false } ) {
	if ( v === null || v === undefined ) {
		return <span className="fmu-delta">{ __( 'no earlier data', 'formume' ) }</span>;
	}
	const sign = v > 0 ? '+' : v < 0 ? '−' : '±';
	const text = points
		? sprintf( /* translators: %s: change in percentage points. */ __( '%s points', 'formume' ), sign + Math.abs( v ) )
		: sign + Math.abs( v ) + '%';
	return <span className={ 'fmu-delta ' + ( v > 0 ? 'up' : v < 0 ? 'down' : '' ) }>{ text }</span>;
}

// Completed entries per day as an area chart (no chart library). Drawn at the real width, so text and dots
// never stretch; dates along the bottom, and the day's number on hover.
function Chart( { daily } ) {
	const box = useRef( null );
	const [ W, setW ] = useState( 600 );
	const [ at, setAt ] = useState( -1 );
	useEffect( () => {
		if ( ! box.current || ! window.ResizeObserver ) {
			return;
		}
		const ro = new window.ResizeObserver( ( list ) => setW( Math.max( 280, Math.round( list[ 0 ].contentRect.width ) ) ) );
		ro.observe( box.current );
		return () => ro.disconnect();
	}, [] );
	const H = 230;
	const L = 34;
	const R = 14;
	const T = 14;
	const B = H - 34;
	const max = Math.max( 4, ...daily.map( ( d ) => d.n ) );
	const top = Math.ceil( max / 4 ) * 4;
	const step = daily.length > 1 ? ( W - L - R ) / ( daily.length - 1 ) : 0;
	const x = ( i ) => L + i * step;
	const y = ( n ) => B - ( n / top ) * ( B - T );
	const line = daily.map( ( d, i ) => ( i ? 'L' : 'M' ) + x( i ).toFixed( 1 ) + ' ' + y( d.n ).toFixed( 1 ) ).join( ' ' );
	const total = daily.reduce( ( sum, d ) => sum + d.n, 0 );
	const lastI = daily.length - 1;
	const day = ( d, opts ) => new Date( d.day + 'T12:00:00' ).toLocaleDateString( undefined, opts );
	const ticks = [ ...new Set( [ 0, Math.round( lastI / 3 ), Math.round( ( lastI * 2 ) / 3 ), lastI ] ) ].filter( ( i ) => i >= 0 );
	const dot = at >= 0 ? at : lastI;
	return (
		<div className="fmu-chartbox" ref={ box } onMouseLeave={ () => setAt( -1 ) }>
			<svg className="fmu-chart" width={ W } height={ H } viewBox={ `0 0 ${ W } ${ H }` } role="img" aria-label={ sprintf( /* translators: 1: entries, 2: days, 3: busiest day count. */ __( '%1$d entries completed over %2$d days; the busiest day had %3$d.', 'formume' ), total, daily.length, Math.max( 0, ...daily.map( ( d ) => d.n ) ) ) }>
				<defs>
					<linearGradient id="fmu-area" x1="0" y1="0" x2="0" y2="1">
						<stop offset="0" className="fmu-area-a" />
						<stop offset="1" className="fmu-area-b" />
					</linearGradient>
				</defs>
				<g className="grid">
					{ [ 0, 1, 2, 3, 4 ].map( ( k ) => <line key={ k } x1={ L } y1={ y( ( top / 4 ) * k ) } x2={ W - R } y2={ y( ( top / 4 ) * k ) } /> ) }
				</g>
				{ [ 0, 1, 2, 3, 4 ].map( ( k ) => <text key={ k } className="yl" x={ L - 10 } y={ y( ( top / 4 ) * k ) + 4 } textAnchor="end">{ ( top / 4 ) * k }</text> ) }
				{ ticks.map( ( i ) => <text key={ i } className="xl" x={ x( i ) } y={ H - 10 } textAnchor={ i === 0 ? 'start' : i === lastI ? 'end' : 'middle' }>{ day( daily[ i ], { day: 'numeric', month: 'short' } ) }</text> ) }
				<path className="area" d={ line + ` L${ x( lastI ).toFixed( 1 ) } ${ B } L${ L } ${ B }z` } />
				<path className="ln" d={ line } />
				{ at >= 0 && <line className="cursor" x1={ x( at ) } y1={ T } x2={ x( at ) } y2={ B } /> }
				{ lastI >= 0 && <circle className="pt" cx={ x( dot ) } cy={ y( daily[ dot ].n ) } r="5" /> }
				{ daily.map( ( d, i ) => (
					<rect key={ d.day } className="hit" x={ x( i ) - step / 2 } y={ T } width={ Math.max( step, 1 ) } height={ B - T } onMouseEnter={ () => setAt( i ) } />
				) ) }
			</svg>
			{ at >= 0 && (
				<div className="fmu-ctip" style={ { left: Math.min( Math.max( x( at ), 70 ), W - 70 ), top: y( daily[ at ].n ) - 14 } }>
					<b>{ daily[ at ].n }</b> { day( daily[ at ], { weekday: 'short', day: 'numeric', month: 'short' } ) }
				</div>
			) }
		</div>
	);
}

// Insights 1:1 with mockup screen 06.
export default function InsightsScreen( { themeButton, formsUrl } ) {
	const [ forms, setForms ] = useState( null );
	const [ form, setForm ] = useState( () => Number( new URLSearchParams( window.location.search ).get( 'form' ) ) || 0 );
	const [ days, setDays ] = useState( 30 );
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		api.forms().then( ( list ) => {
			setForms( list );
			if ( list.length && ! list.some( ( f ) => f.id === form ) ) {
				setForm( ( list.find( ( f ) => f.status === 'published' ) || list[ 0 ] ).id );
			}
		}, ( e ) => setError( e.message ) );
	}, [] );
	useEffect( () => {
		if ( ! form ) {
			return;
		}
		setData( null );
		api.insights( form, days ).then( setData, ( e ) => setError( e.message ) );
		const url = new URL( window.location.href );
		url.searchParams.set( 'form', form );
		window.history.replaceState( null, '', url );
	}, [ form, days ] );

	const header = (
		<header className="fmu-top">
			<h1>{ __( 'Insights', 'formume' ) }</h1>
			{ forms && forms.length > 0 && (
				<Picker label={ __( 'Form', 'formume' ) } icon="forms" value={ form } onChange={ setForm } options={ forms.map( ( f ) => ( { value: f.id, label: f.title } ) ) } />
			) }
			<div className="fmu-grow" />
			<Seg label={ __( 'Period', 'formume' ) } value={ days } onChange={ setDays } options={ [ 7, 30, 90 ].map( ( d ) => ( { value: d, label: sprintf( /* translators: %d: days. */ __( '%d days', 'formume' ), d ) } ) ) } />
			{ themeButton }
		</header>
	);

	if ( forms && ! forms.length ) {
		return <>{ header }<main className="fmu-view"><Empty screen="insights" /></main></>;
	}
	if ( error ) {
		return <>{ header }<main className="fmu-view"><p className="fmu-callout warn" role="alert"><Icon name="warning" />{ error }</p></main></>;
	}
	if ( ! data ) {
		return <>{ header }<main className="fmu-view"><p className="fmu-help">{ __( 'Loading…', 'formume' ) }</p></main></>;
	}

	const t = data.totals;
	const c = data.change;
	const top = Math.max( 1, data.funnel[ 0 ].n, ...data.funnel.map( ( r ) => r.n ) );
	const maxShare = Math.max( 1, ...data.drop.map( ( d ) => d.share ) );
	const builder = formsUrl + '&form=' + form;

	return (
		<>
			{ header }
			<main className="fmu-view fmu-stack">
				{ ! data.hasData && (
					<p className="fmu-callout info"><Icon name="info" />{ data.form.live ? __( 'No visits counted in this period yet. Numbers appear as soon as people see the form. Your own visits as a form manager are not counted.', 'formume' ) : __( 'This form is not published yet, so nobody can see it. Publish it to start counting.', 'formume' ) }</p>
				) }
				<div className="fmu-stats">
					<div className="fmu-card fmu-stat"><span className="fmu-caps">{ __( 'Views', 'formume' ) }</span><div className="fmu-big">{ fmt( t.views ) }</div><Delta v={ c.views } /></div>
					<div className="fmu-card fmu-stat"><span className="fmu-caps">{ __( 'Started', 'formume' ) }</span><div className="fmu-big">{ fmt( t.starts ) }</div><Delta v={ c.starts } /></div>
					<div className="fmu-card fmu-stat"><span className="fmu-caps">{ __( 'Completed', 'formume' ) }</span><div className="fmu-big">{ fmt( t.completes ) }</div><Delta v={ c.completes } /></div>
					<div className="fmu-card fmu-stat"><span className="fmu-caps">{ __( 'Completion rate', 'formume' ) }</span><div className="fmu-big">{ t.rate === null ? '—' : t.rate + '%' }</div><Delta v={ c.rate } points /></div>
				</div>
				<div className="fmu-ins-grid">
					<section className="fmu-card fmu-panel" aria-labelledby="fmu-p-day">
						<h3 id="fmu-p-day"><Icon name="insights" />{ __( 'Completed per day', 'formume' ) }<small>{ sprintf( /* translators: %d: days. */ __( 'last %d days', 'formume' ), data.days ) }</small></h3>
						<Chart daily={ data.daily } />
					</section>
					<section className="fmu-card fmu-panel" aria-labelledby="fmu-p-fun">
						<h3 id="fmu-p-fun"><Icon name="filter" />{ __( 'Funnel', 'formume' ) }</h3>
						<div className="fmu-funnel">
							{ data.funnel.map( ( r, i ) => (
								<div key={ i } className="fmu-fun-r">
									<span>{ r.label }</span>
									<div className="fmu-bar" aria-hidden="true"><i style={ { width: Math.max( r.n ? 1.5 : 0, ( 100 * r.n ) / top ) + '%' } } /></div>
									<b>{ fmt( r.n ) }</b>
								</div>
							) ) }
						</div>
					</section>
					<section className="fmu-card fmu-panel" aria-labelledby="fmu-p-drop">
						<h3 id="fmu-p-drop"><Icon name="warning" />{ __( 'Where people stop', 'formume' ) }<small>{ __( 'share of starters lost at the field', 'formume' ) }</small></h3>
						{ ! data.drop.length && <p className="fmu-help fmu-tight">{ __( 'Nobody has left this form part-way in this period.', 'formume' ) }</p> }
						<div>
							{ data.drop.map( ( d ) => (
								<div key={ d.id } className="fmu-drop-r">
									<span className="fmu-ic"><Icon name={ d.type } field /></span>
									<div>{ d.label }<div className="fmu-bar" aria-hidden="true"><i style={ { width: ( 100 * d.share ) / maxShare + '%' } } /></div></div>
									<b>{ d.share }%</b>
								</div>
							) ) }
						</div>
					</section>
					<section className="fmu-card fmu-panel" aria-labelledby="fmu-p-health">
						<h3 id="fmu-p-health"><Icon name="health" />{ __( 'Form health', 'formume' ) }<small>{ sprintf( /* translators: %d: score. */ __( 'score %d of 100', 'formume' ), data.health.score ) }</small></h3>
						{ data.health.tips.map( ( tip, i ) => {
							const f = tip.field && data.fields.find( ( x ) => x.id === tip.field );
							return (
								<div key={ i } className={ 'fmu-tip ' + tip.level }>
									<span className="fmu-ic">{ f ? <Icon name={ f.type } field /> : <Icon name={ tip.level === 'ok' ? 'done' : 'warning' } /> }</span>
									<div><p><b>{ tip.title }</b> { tip.text }</p></div>
									{ tip.level !== 'ok' && <a className="fmu-btn sm soft" href={ builder }>{ __( 'Fix', 'formume' ) }</a> }
								</div>
							);
						} ) }
					</section>
				</div>
				{ data.pages.length > 0 && (
					<section className="fmu-card fmu-panel" aria-labelledby="fmu-p-pages">
						<h3 id="fmu-p-pages"><Icon name="link" />{ __( 'Pages with this form', 'formume' ) }</h3>
						<div className="fmu-scrollx">
							<table className="fmu-tbl">
								<thead><tr><th scope="col">{ __( 'Page', 'formume' ) }</th><th scope="col">{ __( 'Views', 'formume' ) }</th><th scope="col">{ __( 'Entries', 'formume' ) }</th><th scope="col">{ __( 'Converts', 'formume' ) }</th></tr></thead>
								<tbody>
									{ data.pages.map( ( pg ) => (
										<tr key={ pg.path }><td><code>{ pg.path }</code></td><td>{ fmt( pg.views ) }</td><td>{ fmt( pg.completes ) }</td><td>{ pg.rate === null ? '—' : pg.rate + '%' }</td></tr>
									) ) }
								</tbody>
							</table>
						</div>
					</section>
				) }
				<p className="fmu-help">{ __( 'Counted without cookies or IP addresses, as daily totals. Visits by people who manage forms are not counted.', 'formume' ) }</p>
			</main>
		</>
	);
}
