import { __, sprintf, _n } from '@wordpress/i18n';
import { useState, useEffect, useRef, useCallback } from '@wordpress/element';
import { Icon } from '../Icon';
import { Picker } from '../ui';
import { api } from '../api';
import Empty from '../Empty';
import Detail from './Detail';
import ExportModal from './ExportModal';
import { STATUS, ago } from './util';

const PAGE = 40;

// Entries inbox 1:1 with the mockup: list on the left, the open entry on the right.
export default function Inbox( { data, themeButton, onUnread } ) {
	const [ form, setForm ] = useState( data.entryForm || 0 );
	const [ status, setStatus ] = useState( 'all' );
	const [ days, setDays ] = useState( 0 );
	const [ search, setSearch ] = useState( '' );
	const [ query, setQuery ] = useState( '' );
	const [ list, setList ] = useState( null );
	const [ page, setPage ] = useState( 1 );
	const [ open, setOpen ] = useState( data.entryId || 0 );
	const [ picked, setPicked ] = useState( [] );
	const [ forms, setForms ] = useState( [] );
	const [ exporting, setExporting ] = useState( false );
	const [ error, setError ] = useState( '' );
	const searchRef = useRef();

	useEffect( () => {
		api.forms().then( setForms, () => {} );
	}, [] );

	// Search waits for a short pause in typing.
	useEffect( () => {
		const t = setTimeout( () => setQuery( search.trim() ), 250 );
		return () => clearTimeout( t );
	}, [ search ] );

	const load = useCallback( ( p = 1 ) => {
		const q = { form, status, days, search: query, page: p };
		return api.entries( q ).then(
			( res ) => {
				setList( ( prev ) => ( p > 1 && prev ? { ...res, rows: [ ...prev.rows, ...res.rows ] } : res ) );
				setPage( p );
				onUnread( res.unread );
			},
			( e ) => setError( e.message )
		);
	}, [ form, status, days, query ] );

	useEffect( () => {
		setPicked( [] );
		load( 1 );
	}, [ load ] );

	// The address bar keeps the form and the open entry, so a link (or a reload) opens the same place.
	useEffect( () => {
		const url = new URL( window.location.href );
		url.searchParams[ form ? 'set' : 'delete' ]( 'form', form );
		url.searchParams[ open ? 'set' : 'delete' ]( 'entry', open );
		window.history.replaceState( null, '', url );
	}, [ form, open ] );

	// Ctrl K on this screen goes to the search box (App sends the event).
	useEffect( () => {
		const focus = () => searchRef.current && searchRef.current.focus();
		document.addEventListener( 'formume:search', focus );
		return () => document.removeEventListener( 'formume:search', focus );
	}, [] );

	// The open entry changed (status, star, edit): refresh its row and the counts quietly.
	const changed = () => load( 1 );

	const bulk = async ( action ) => {
		if ( action === 'delete' && ! window.confirm( sprintf( /* translators: %d: number of entries. */ _n( 'Delete %d entry for good, with its notes and files?', 'Delete %d entries for good, with their notes and files?', picked.length, 'formume' ), picked.length ) ) ) { // eslint-disable-line no-alert
			return;
		}
		try {
			await api.bulk( picked, action );
			if ( picked.includes( open ) && [ 'trash', 'delete', 'restore', 'spam', 'new' ].includes( action ) ) {
				setOpen( 0 );
			}
			setPicked( [] );
			load( 1 );
		} catch ( e ) {
			setError( e.message );
		}
	};

	const counts = list ? list.counts : {};
	const n = ( k ) => counts[ k ] || 0;
	const views = [
		{ value: 'all', label: __( 'All entries', 'formume' ), count: n( 'all' ), icon: 'entries' },
		{ value: 'new', label: STATUS.new.label, count: n( 'new' ), icon: 'bell' },
		{ value: 'reviewed', label: STATUS.reviewed.label, icon: 'preview' },
		{ value: 'done', label: STATUS.done.label, icon: 'done' },
		{ value: 'starred', label: __( 'Starred', 'formume' ), icon: 'star' },
		{ value: 'partial', label: STATUS.partial.label, count: n( 'partial' ), icon: 'partial' },
		{ value: 'spam', label: STATUS.spam.label, count: n( 'spam' ), icon: 'spam' },
		{ value: 'trash', label: STATUS.trash.label, icon: 'trash' },
	];
	const togglePick = ( id ) => setPicked( ( p ) => ( p.includes( id ) ? p.filter( ( x ) => x !== id ) : [ ...p, id ] ) );
	const rows = list ? list.rows : [];
	const nothingAtAll = list && ! list.total && status === 'all' && ! form && ! query && ! days;

	return (
		<>
			<header className="fmu-top">
				<h1>{ __( 'Entries', 'formume' ) }</h1>
				<label className="fmu-cmdk fmu-search">
					<Icon name="search" />
					<span className="fmu-sr">{ __( 'Search entries', 'formume' ) }</span>
					<input ref={ searchRef } id="fmu-entry-search" type="search" value={ search } onChange={ ( e ) => setSearch( e.target.value ) } placeholder={ __( 'Search name, email or answer', 'formume' ) } />
					{ ! search && <kbd className="fmu-kbd">Ctrl K</kbd> }
				</label>
				{ themeButton }
				<button type="button" className="fmu-btn" onClick={ () => setExporting( true ) } disabled={ ! forms.length }><Icon name="export" />{ __( 'Export CSV', 'formume' ) }</button>
			</header>
			{ nothingAtAll ? (
				<main className="fmu-view"><Empty screen="entries" /></main>
			) : (
				<main className={ 'fmu-inbox' + ( open ? ' has-open' : '' ) }>
					<section className="fmu-ilist" aria-label={ __( 'Entries list', 'formume' ) }>
						<div className="fmu-ifilters">
							<div className="fmu-row fmu-flexwrap">
								<Picker label={ __( 'Status', 'formume' ) } icon={ ( views.find( ( v ) => v.value === status ) || views[ 0 ] ).icon } value={ status } onChange={ setStatus } options={ views } />
								<Picker label={ __( 'Form', 'formume' ) } icon="filter" value={ form } onChange={ setForm } options={ [ { value: 0, label: __( 'All forms', 'formume' ) }, ...forms.map( ( f ) => ( { value: f.id, label: f.title } ) ) ] } />
								<Picker label={ __( 'Date', 'formume' ) } value={ days } onChange={ setDays } options={ [ [ 0, __( 'Any time', 'formume' ) ], [ 1, __( 'Today', 'formume' ) ], [ 7, __( 'Last 7 days', 'formume' ) ], [ 30, __( 'Last 30 days', 'formume' ) ], [ 90, __( 'Last 90 days', 'formume' ) ] ].map( ( [ v, l ] ) => ( { value: v, label: l } ) ) } />
							</div>
						</div>
						{ rows.length > 0 && (
							<label className="fmu-selall">
								<input
									type="checkbox"
									checked={ rows.every( ( r ) => picked.includes( r.id ) ) }
									ref={ ( el ) => {
										if ( el ) {
											el.indeterminate = picked.length > 0 && ! rows.every( ( r ) => picked.includes( r.id ) );
										}
									} }
									onChange={ ( e ) => setPicked( e.target.checked ? rows.map( ( r ) => r.id ) : [] ) }
								/>
								<span>{ sprintf( /* translators: %d: entries shown in the list. */ __( 'Select all %d shown', 'formume' ), rows.length ) }</span>
							</label>
						) }
						{ picked.length > 0 && (
							<div className="fmu-bulk" role="region" aria-label={ __( 'Selected entries', 'formume' ) }>
								<b>{ sprintf( /* translators: %d: number selected. */ __( '%d selected', 'formume' ), picked.length ) }</b>
								{ status === 'trash' ? (
									<>
										<button type="button" className="fmu-btn sm" onClick={ () => bulk( 'restore' ) }>{ __( 'Restore', 'formume' ) }</button>
										<button type="button" className="fmu-btn sm ghost" onClick={ () => bulk( 'delete' ) }>{ __( 'Delete for good', 'formume' ) }</button>
									</>
								) : status === 'spam' ? (
									<>
										<button type="button" className="fmu-btn sm" onClick={ () => bulk( 'new' ) }>{ __( 'Not spam', 'formume' ) }</button>
										<button type="button" className="fmu-btn sm ghost" onClick={ () => bulk( 'delete' ) }>{ __( 'Delete for good', 'formume' ) }</button>
									</>
								) : (
									<>
										<button type="button" className="fmu-btn sm" onClick={ () => bulk( 'reviewed' ) }>{ STATUS.reviewed.label }</button>
										<button type="button" className="fmu-btn sm" onClick={ () => bulk( 'done' ) }>{ STATUS.done.label }</button>
										<button type="button" className="fmu-btn icon sm ghost" onClick={ () => bulk( 'star' ) } aria-label={ __( 'Star', 'formume' ) }><Icon name="star" /></button>
										<button type="button" className="fmu-btn icon sm ghost" onClick={ () => bulk( 'spam' ) } aria-label={ __( 'Mark as spam', 'formume' ) }><Icon name="spam" /></button>
										<button type="button" className="fmu-btn icon sm ghost" onClick={ () => bulk( 'trash' ) } aria-label={ __( 'Move to trash', 'formume' ) }><Icon name="trash" /></button>
									</>
								) }
								<button type="button" className="fmu-btn icon sm ghost fmu-bulk-x" onClick={ () => setPicked( [] ) } aria-label={ __( 'Clear the selection', 'formume' ) }><Icon name="close" /></button>
							</div>
						) }
						{ error && <p className="fmu-callout warn" role="alert"><Icon name="warning" />{ error }</p> }
						<ul className={ 'fmu-irows' + ( picked.length ? ' is-picking' : '' ) }>
							{ ! list && <li className="fmu-help fmu-ipad">{ __( 'Loading…', 'formume' ) }</li> }
							{ list && ! rows.length && <li className="fmu-help fmu-ipad">{ query ? __( 'No entry matches this search.', 'formume' ) : __( 'Nothing here.', 'formume' ) }</li> }
							{ rows.map( ( r ) => {
								const st = STATUS[ r.status ] || STATUS.new;
								return (
									<li key={ r.id } className={ 'fmu-ient' + ( r.id === open ? ' on' : '' ) + ( r.status === 'new' ? ' unread' : '' ) + ( picked.includes( r.id ) ? ' picked' : '' ) }>
										<input type="checkbox" className="fmu-pick" checked={ picked.includes( r.id ) } onChange={ () => togglePick( r.id ) } aria-label={ sprintf( /* translators: %s: sender. */ __( 'Select the entry from %s', 'formume' ), r.title ) } />
										<button type="button" className="fmu-ient-open" onClick={ () => setOpen( r.id ) } aria-current={ r.id === open ? 'true' : undefined }>
											<span className="fmu-imid">
												<b>{ r.title }{ r.starred && <Icon name="star" /> }</b>
												<span>{ r.form }{ r.snippet ? ' · ' + r.snippet : '' }</span>
											</span>
											<span className="fmu-meta">
												{ ago( r.created_at ) }
												<span className={ 'fmu-pill ' + st.pill }>{ r.status === 'new' ? <span className="fmu-dot" /> : st.icon && <Icon name={ st.icon } /> }{ st.label }</span>
											</span>
										</button>
									</li>
								);
							} ) }
							{ list && rows.length < list.total && (
								<li className="fmu-ipad"><button type="button" className="fmu-btn sm" onClick={ () => load( page + 1 ) }>{ sprintf( /* translators: %d: entries not shown yet. */ __( 'Show more (%d left)', 'formume' ), list.total - rows.length ) }</button></li>
							) }
						</ul>
					</section>
					<section className="fmu-idetail" aria-label={ __( 'Entry', 'formume' ) }>
						{ open ? (
							<Detail key={ open } id={ open } onClose={ () => setOpen( 0 ) } onChanged={ changed } onGone={ () => {
								setOpen( 0 );
								load( 1 );
							} } />
						) : (
							<div className="fmu-dempty"><Icon name="entries" size={ 40 } /><p>{ list && list.total ? __( 'Choose an entry to read it.', 'formume' ) : __( 'Nothing to show here yet.', 'formume' ) }</p></div>
						) }
					</section>
				</main>
			) }
			{ exporting && <ExportModal forms={ forms } form={ form } status={ status } search={ query } exportUrl={ data.exportUrl } onClose={ () => setExporting( false ) } /> }
		</>
	);
}
