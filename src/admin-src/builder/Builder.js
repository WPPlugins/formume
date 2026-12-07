import { __, sprintf } from '@wordpress/i18n';
import { useState, useEffect, useRef, useCallback } from '@wordpress/element';
import { Icon } from '../Icon';
import { Seg, ProModal } from '../ui';
import { api } from '../api';
import CommandPalette from '../CommandPalette';
import Palette from './Palette';
import Canvas from './Canvas';
import Inspector from './Inspector';
import A11yCheck from './A11yCheck';
import { makeField, newId, autoOrder, moveField, pruneRules, TYPE_LABEL, KIND } from './model';
import { FIELD_TYPES } from '../icons.generated';

const HISTORY = 60;

/**
 * The full-screen builder. Every change goes into undo history and is autosaved to the draft;
 * visitors see nothing until Publish.
 */
export default function Builder( { formId, formsUrl, proUrl } ) {
	const [ meta, setMeta ] = useState( null ); // id, title, slug, status, revision, live (has a published version)
	const [ config, setConfigRaw ] = useState( null );
	const [ past, setPast ] = useState( [] );
	const [ future, setFuture ] = useState( [] );
	const [ selected, setSelected ] = useState( null );
	const [ step, setStep ] = useState( 's_1' );
	const [ device, setDevice ] = useState( 'desktop' );
	const [ mode, setMode ] = useState( 'edit' );
	const [ preview, setPreview ] = useState( '' );
	const previewRef = useRef( null );
	const [ save, setSave ] = useState( { state: 'saved', at: null } );
	const [ dirtyLive, setDirtyLive ] = useState( false ); // the draft differs from what visitors see
	const [ palette, setPalette ] = useState( false );
	const [ pro, setPro ] = useState( null );
	const [ notice, setNotice ] = useState( '' );
	const [ error, setError ] = useState( '' );

	const flip = useRef( null );
	const lastKey = useRef( { key: null, at: 0 } );
	const saving = useRef( Promise.resolve() );
	const pending = useRef( false );
	const metaRef = useRef( null );
	const configRef = useRef( null );
	if ( ! metaRef.current || ! meta || meta.revision >= metaRef.current.revision ) {
		metaRef.current = meta; // never step back to an older revision than a save already returned
	}
	configRef.current = config;

	// Load.
	useEffect( () => {
		api.form( formId ).then(
			( f ) => {
				setMeta( { id: f.id, title: f.title, slug: f.slug, status: f.status, revision: f.revision, live: f.status === 'published' } );
				setConfigRaw( f.editing );
				setStep( f.editing.steps[ 0 ].id );
				setDirtyLive( null !== f.draft && f.status === 'published' );
			},
			( e ) => setError( e.message || __( 'This form could not be loaded.', 'formume' ) )
		);
	}, [ formId ] );

	// Every change: one undo step (typing in the same box within a second counts as one step).
	const setConfig = useCallback( ( next, key = null ) => {
		const prev = configRef.current;
		const now = Date.now();
		const coalesce = key && lastKey.current.key === key && now - lastKey.current.at < 1000;
		lastKey.current = { key, at: now };
		if ( ! coalesce ) {
			setPast( ( p ) => [ ...p.slice( -HISTORY + 1 ), prev ] );
		}
		setFuture( [] );
		setConfigRaw( next );
		pending.current = true;
	}, [] );

	const undo = () => {
		if ( ! past.length ) {
			return;
		}
		setFuture( ( f ) => [ config, ...f ] );
		setConfigRaw( past[ past.length - 1 ] );
		setPast( past.slice( 0, -1 ) );
		pending.current = true;
		lastKey.current = { key: null, at: 0 };
	};
	const redo = () => {
		if ( ! future.length ) {
			return;
		}
		setPast( ( p ) => [ ...p, config ] );
		setConfigRaw( future[ 0 ] );
		setFuture( future.slice( 1 ) );
		pending.current = true;
	};

	// Autosave to the draft, one save at a time; 409 means another tab or person saved first.
	const saveNow = useCallback( ( titleOnly = false ) => {
		saving.current = saving.current.then( () => {
			const m = metaRef.current;
			if ( ! m || ( ! pending.current && ! titleOnly ) ) {
				return;
			}
			pending.current = false;
			setSave( { state: 'saving', at: null } );
			return api.save( m.id, m.revision, { config: configRef.current, title: m.title } ).then(
				( f ) => {
					// The ref is updated at once: Publish (or the next save) may run before React re-renders.
					metaRef.current = { ...metaRef.current, revision: f.revision, slug: f.slug };
					setMeta( ( x ) => ( { ...x, revision: f.revision, slug: f.slug } ) );
					setSave( { state: 'saved', at: new Date() } );
					setDirtyLive( x => x || metaRef.current.live );
				},
				( e ) => {
					pending.current = true;
					setSave( { state: e && e.code === 'formume_stale' ? 'stale' : 'error', at: null } );
				}
			);
		} );
		return saving.current;
	}, [] );
	useEffect( () => {
		if ( ! config || ! pending.current ) {
			return undefined;
		}
		setSave( ( s ) => ( s.state === 'stale' ? s : { state: 'dirty', at: null } ) );
		const t = setTimeout( () => saveNow(), 1200 );
		return () => clearTimeout( t );
	}, [ config, saveNow ] );

	const publish = async () => {
		await saveNow();
		const m = metaRef.current;
		try {
			const f = await api.publish( m.id, m.revision );
			metaRef.current = { ...metaRef.current, revision: f.revision, status: 'published', live: true };
			setMeta( ( x ) => ( { ...x, revision: f.revision, status: 'published', live: true } ) );
			setDirtyLive( false );
			setNotice( __( 'Published. Visitors now see this version.', 'formume' ) );
		} catch ( e ) {
			setSave( { state: e && e.code === 'formume_stale' ? 'stale' : 'error', at: null } );
		}
	};

	// Field helpers.
	const fields = config ? config.fields : [];
	const field = fields.find( ( f ) => f.id === selected ) || null;
	const ids = fields.map( ( f ) => f.id );
	const setField = ( id, patch ) => setConfig( { ...config, fields: fields.map( ( f ) => ( f.id === id ? { ...f, ...patch } : f ) ) }, id + ':' + Object.keys( patch ).join() );

	const addField = ( type, at = {} ) => {
		const target = at.step || step;
		const f = makeField( type, TYPE_LABEL[ type ], target, ids );
		let before = at.before !== undefined ? at.before : null;
		if ( at.before === undefined && field && field.step === target ) {
			const i = fields.findIndex( ( x ) => x.id === field.id );
			const next = fields.slice( i + 1 ).find( ( x ) => x.step === target );
			before = next ? next.id : null;
		}
		const list = moveField( [ ...fields, f ], f.id, target, before );
		setConfig( { ...config, fields: list } );
		setSelected( f.id );
		setStep( target );
	};
	const duplicate = ( id ) => {
		const f = fields.find( ( x ) => x.id === id );
		const copy = { ...f, id: newId( 'f_', ids ) };
		const i = fields.indexOf( f );
		const list = [ ...fields.slice( 0, i + 1 ), copy, ...fields.slice( i + 1 ) ];
		setConfig( { ...config, fields: list } );
		setSelected( copy.id );
	};
	const remove = ( id ) => {
		const f = fields.find( ( x ) => x.id === id );
		const rest = fields.filter( ( x ) => x.id !== id );
		setConfig( { ...config, fields: rest, rules: pruneRules( config.rules, rest.map( ( x ) => x.id ), config.steps.map( ( x ) => x.id ) ) } );
		setSelected( null );
		setNotice( sprintf( /* translators: %s: field label. */ __( '"%s" removed. Press Ctrl+Z to bring it back.', 'formume' ), f.label || TYPE_LABEL[ f.type ] ) );
	};
	const addStep = () => {
		const s = { id: newId( 's_', config.steps.map( ( x ) => x.id ) ), title: '' };
		setConfig( { ...config, steps: [ ...config.steps, s ] } );
		setStep( s.id );
		setSelected( null );
	};
	const deleteStep = ( id ) => {
		const i = config.steps.findIndex( ( s ) => s.id === id );
		const into = config.steps[ i ? i - 1 : 1 ].id;
		const steps = config.steps.filter( ( s ) => s.id !== id );
		setConfig( { ...config, steps, fields: fields.map( ( f ) => ( f.step === id ? { ...f, step: into } : f ) ), rules: pruneRules( config.rules, ids, steps.map( ( s ) => s.id ) ) } );
		setStep( into );
	};
	const runAutoOrder = () => {
		const rects = {};
		document.querySelectorAll( '.fmu-grid12 [data-fid]' ).forEach( ( el ) => {
			rects[ el.dataset.fid ] = el.getBoundingClientRect();
		} );
		flip.current = rects;
		setConfig( { ...config, fields: autoOrder( fields, config.steps ) } );
		setNotice( __( 'Fields snapped into a tidy grid. Press Ctrl+Z to undo.', 'formume' ) );
	};
	const onDrop = ( { type, fid, step: target, before } ) => {
		if ( type ) {
			addField( type, { step: target, before } );
		} else if ( fid && fid !== before ) {
			setConfig( { ...config, fields: moveField( fields, fid, target, before ) } );
			setSelected( fid );
		}
	};
	const nudge = ( id, dir ) => {
		const f = fields.find( ( x ) => x.id === id );
		const same = fields.filter( ( x ) => x.step === f.step );
		const i = same.indexOf( f );
		const other = same[ i + dir ];
		if ( ! other ) {
			return;
		}
		const before = dir < 0 ? other.id : ( same[ i + 2 ] || {} ).id || null;
		setConfig( { ...config, fields: moveField( fields, id, f.step, before ) } );
	};
	const widen = ( id, dir ) => {
		const steps = [ 3, 4, 6, 8, 9, 12 ];
		const f = fields.find( ( x ) => x.id === id );
		const at = steps.findIndex( ( s ) => s >= f.cols );
		const next = steps[ Math.max( 0, Math.min( steps.length - 1, ( at === -1 ? steps.length - 1 : at ) + dir ) ) ];
		setField( id, { cols: next } );
	};

	// Preview with the real renderer and visitor CSS.
	useEffect( () => {
		if ( mode !== 'preview' || ! config ) {
			return;
		}
		api.render( meta.title, config ).then( ( r ) => setPreview( r.html ), () => setPreview( '' ) );
	}, [ mode, config ] );

	// The real date and time pickers in the preview (the visitor script is loaded on this screen).
	useEffect( () => {
		if ( preview && previewRef.current && window.formume && window.formume.enhancePickers ) {
			window.formume.enhancePickers( previewRef.current );
		}
	}, [ preview, device ] );

	// Keyboard.
	useEffect( () => {
		const onKey = ( e ) => {
			const mod = e.ctrlKey || e.metaKey;
			const typing = /^(INPUT|TEXTAREA|SELECT)$/.test( e.target.tagName ) || e.target.isContentEditable;
			if ( mod && e.key.toLowerCase() === 'k' ) {
				// Caught first (capture phase) so WordPress's own command menu does not open on top of ours.
				e.preventDefault();
				e.stopPropagation();
				setPalette( true );
				return;
			}
			if ( typing || palette || pro ) {
				return;
			}
			if ( mod && e.key.toLowerCase() === 'z' ) {
				e.preventDefault();
				return e.shiftKey ? redo() : undo();
			}
			if ( mod && e.key.toLowerCase() === 'y' ) {
				e.preventDefault();
				return redo();
			}
			if ( ! selected ) {
				return;
			}
			if ( mod && e.key.toLowerCase() === 'd' ) {
				e.preventDefault();
				duplicate( selected );
			} else if ( e.key === 'Delete' || e.key === 'Backspace' ) {
				e.preventDefault();
				remove( selected );
			} else if ( e.altKey && ( e.key === 'ArrowUp' || e.key === 'ArrowDown' ) ) {
				e.preventDefault();
				nudge( selected, e.key === 'ArrowUp' ? -1 : 1 );
			} else if ( e.altKey && ( e.key === 'ArrowLeft' || e.key === 'ArrowRight' ) ) {
				e.preventDefault();
				widen( selected, e.key === 'ArrowLeft' ? -1 : 1 );
			} else if ( e.key === 'Escape' ) {
				setSelected( null );
			}
		};
		window.addEventListener( 'keydown', onKey, true );
		return () => window.removeEventListener( 'keydown', onKey, true );
	} );

	// Leaving with unsaved changes asks first.
	useEffect( () => {
		const warn = ( e ) => {
			if ( pending.current ) {
				e.preventDefault();
				e.returnValue = '';
			}
		};
		window.addEventListener( 'beforeunload', warn );
		return () => window.removeEventListener( 'beforeunload', warn );
	}, [] );

	useEffect( () => {
		if ( ! notice ) {
			return undefined;
		}
		const t = setTimeout( () => setNotice( '' ), 3200 );
		return () => clearTimeout( t );
	}, [ notice ] );

	if ( error ) {
		return <div className="fmu-bld-error"><p>{ error }</p><a className="fmu-btn" href={ formsUrl }>{ __( 'Back to forms', 'formume' ) }</a></div>;
	}
	if ( ! config ) {
		return <div className="fmu-bld-loading" role="status">{ __( 'Opening the builder…', 'formume' ) }</div>;
	}

	const commands = [
		{ id: 'auto', label: __( 'Auto-order fields', 'formume' ), icon: 'autoorder', run: runAutoOrder },
		{ id: 'publish', label: __( 'Publish', 'formume' ), icon: 'done', run: publish },
		{ id: 'preview', label: mode === 'preview' ? __( 'Back to editing', 'formume' ) : __( 'Preview the form', 'formume' ), icon: 'preview', run: () => setMode( mode === 'preview' ? 'edit' : 'preview' ) },
		{ id: 'undo', label: __( 'Undo', 'formume' ), icon: 'undo', hint: 'Ctrl Z', run: undo },
		{ id: 'redo', label: __( 'Redo', 'formume' ), icon: 'redo', hint: 'Ctrl Shift Z', run: redo },
		{ id: 'step', label: __( 'Add a step', 'formume' ), icon: 'add', run: addStep },
		{ id: 'forms', label: __( 'Go to all forms', 'formume' ), icon: 'forms', run: () => window.location.assign( formsUrl ) },
		...FIELD_TYPES.filter( ( t ) => t.tier === 'free' && KIND[ t.id ] ).map( ( t ) => ( {
			id: 'add-' + t.id,
			/* translators: %s: field type. */
			label: sprintf( __( 'Add %s', 'formume' ), TYPE_LABEL[ t.id ] ),
			icon: t.id,
			field: true,
			run: () => addField( t.id ),
		} ) ),
	];

	const status = {
		saving: __( 'Saving…', 'formume' ),
		dirty: __( 'Unsaved changes', 'formume' ),
		saved: save.at ? sprintf( /* translators: %s: time. */ __( 'Draft saved %s', 'formume' ), save.at.toLocaleTimeString( [], { hour: '2-digit', minute: '2-digit' } ) ) : __( 'All changes saved', 'formume' ),
		error: __( 'Not saved. Check your connection; we will try again.', 'formume' ),
		stale: __( 'Changed in another tab. Reload to continue.', 'formume' ),
	}[ save.state ];

	return (
		<div className="fmu-bld">
			<header className="fmu-bbar">
				<a className="fmu-btn icon ghost" href={ formsUrl } aria-label={ __( 'Close the builder', 'formume' ) }><Icon name="close" /></a>
				<div className="fmu-title">
					<label className="fmu-sr" htmlFor="fmu-form-title">{ __( 'Form name', 'formume' ) }</label>
					<input
						id="fmu-form-title"
						value={ meta.title }
						onChange={ ( e ) => setMeta( { ...meta, title: e.target.value } ) }
						onBlur={ () => saveNow( true ) }
					/>
					<small className={ 'fmu-save is-' + save.state } role="status">
						{ save.state === 'saved' && <Icon name="done" /> }
						{ status }
						{ meta.live && dirtyLive && save.state === 'saved' && <> · { __( 'not live yet', 'formume' ) }</> }
					</small>
				</div>
				<div className="fmu-mid">
					<Seg icons label={ __( 'Preview size', 'formume' ) } value={ device } onChange={ setDevice } options={ [ { value: 'desktop', label: __( 'Desktop', 'formume' ), icon: 'desktop' }, { value: 'tablet', label: __( 'Tablet', 'formume' ), icon: 'tablet' }, { value: 'phone', label: __( 'Phone', 'formume' ), icon: 'mobile' } ] } />
					<button type="button" className="fmu-btn icon ghost" onClick={ undo } disabled={ ! past.length } aria-label={ __( 'Undo', 'formume' ) }><Icon name="undo" /></button>
					<button type="button" className="fmu-btn icon ghost" onClick={ redo } disabled={ ! future.length } aria-label={ __( 'Redo', 'formume' ) }><Icon name="redo" /></button>
					<button type="button" className="fmu-btn soft" onClick={ runAutoOrder } disabled={ ! fields.length || mode === 'preview' }><Icon name="autoorder" />{ __( 'Auto-order', 'formume' ) }</button>
					<A11yCheck config={ config } onPick={ ( id ) => {
						const f = config.fields.find( ( x ) => x.id === id );
						setMode( 'edit' );
						if ( f ) {
							setStep( f.step );
						}
						setSelected( f ? id : null );
					} } />
				</div>
				<button type="button" className="fmu-cmdk-mini" onClick={ () => setPalette( true ) } aria-label={ __( 'Search actions (Ctrl K)', 'formume' ) }><Icon name="command" /><kbd className="fmu-kbd">Ctrl K</kbd></button>
				<button type="button" className="fmu-btn" aria-pressed={ mode === 'preview' } onClick={ () => setMode( mode === 'preview' ? 'edit' : 'preview' ) }><Icon name="preview" />{ mode === 'preview' ? __( 'Edit', 'formume' ) : __( 'Preview', 'formume' ) }</button>
				<button type="button" className="fmu-btn p" onClick={ publish } disabled={ save.state === 'stale' || ( meta.live && ! dirtyLive && save.state === 'saved' ) }>
					{ meta.live && ! dirtyLive && save.state === 'saved' ? __( 'Published', 'formume' ) : __( 'Publish', 'formume' ) }
				</button>
			</header>

			{ save.state === 'stale' && (
				<div className="fmu-banner warn" role="alert"><Icon name="warning" />{ __( 'This form was saved in another tab or by someone else. Reload to see the latest version; changes made here since then are not saved.', 'formume' ) }<button type="button" className="fmu-btn sm" onClick={ () => window.location.reload() }>{ __( 'Reload', 'formume' ) }</button></div>
			) }

			<div className="fmu-bcols">
				<Palette onAdd={ ( t ) => addField( t ) } onAddStep={ addStep } onPro={ ( t ) => setPro( t ) } />
				{ mode === 'preview' ? (
					<div className="fmu-canvas fmu-preview-wrap">
						<p className="fmu-help fmu-preview-note">{ __( 'Preview: the form as visitors will see it, with its real styles. Sending is switched off here.', 'formume' ) }</p>
						{ /* Server-rendered by Formume's own renderer (escaped, no scripts). */ }
						<div ref={ previewRef } className={ 'fmu-preview is-' + device } onSubmitCapture={ ( e ) => e.preventDefault() } dangerouslySetInnerHTML={ { __html: preview } } />
					</div>
				) : (
					<Canvas config={ config } step={ step } setStep={ setStep } selected={ selected } select={ setSelected } device={ device } onDrop={ onDrop } onResize={ ( id, cols ) => setField( id, { cols } ) } onDuplicate={ duplicate } onRemove={ remove } onAddStep={ addStep } flip={ flip } />
				) }
				<Inspector field={ field } setField={ setField } config={ config } setConfig={ setConfig } step={ step } onDeleteStep={ deleteStep } />
			</div>

			<div className="fmu-toast-region" aria-live="polite">{ notice && <div className="fmu-toast"><Icon name="done" />{ notice }</div> }</div>
			{ palette && <CommandPalette commands={ commands } onClose={ () => setPalette( false ) } /> }
			{ pro && <ProModal title={ sprintf( /* translators: %s: field type. */ __( '%s is part of Formume Pro', 'formume' ), TYPE_LABEL[ pro ] ) } icon={ pro } field onClose={ () => setPro( null ) } proUrl={ proUrl } /> }
		</div>
	);
}
