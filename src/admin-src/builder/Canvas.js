import { __, sprintf } from '@wordpress/i18n';
import { useState, useRef, useLayoutEffect } from '@wordpress/element';
import { Icon } from '../Icon';
import FieldPreview from './FieldPreview';

const DEVICE_WIDTH = { desktop: 680, tablet: 560, phone: 390 };

function reducedMotion() {
	return window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
}

/**
 * Centre column: steps, then the fields of the active step on the 12-column grid.
 * Drag a tile or a field to place it; drag the right edge of the selected field to resize it.
 */
export default function Canvas( props ) {
	const { config, step, setStep, selected, select, device, onDrop, onResize, onDuplicate, onRemove, onAddStep, flip } = props;
	const [ drop, setDrop ] = useState( null ); // { id, after } or { end: true }
	const [ resizing, setResizing ] = useState( null ); // { id, cols }
	const grid = useRef();

	const steps = config.steps;
	const stepIndex = Math.max( 0, steps.findIndex( ( s ) => s.id === step ) );
	const fields = config.fields.filter( ( f ) => f.step === steps[ stepIndex ].id );
	const last = stepIndex === steps.length - 1;

	// Auto-order: fields glide from where they were to their new place (FLIP, spring easing from the brand tokens).
	useLayoutEffect( () => {
		if ( ! flip.current || ! grid.current ) {
			return;
		}
		const before = flip.current;
		flip.current = null;
		if ( reducedMotion() ) {
			return;
		}
		const css = getComputedStyle( document.documentElement );
		const ease = css.getPropertyValue( '--fmu-ease-spring' ).trim() || 'cubic-bezier(.34,1.4,.64,1)';
		grid.current.querySelectorAll( '[data-fid]' ).forEach( ( el, i ) => {
			const was = before[ el.dataset.fid ];
			if ( ! was ) {
				return;
			}
			const now = el.getBoundingClientRect();
			const dx = was.left - now.left;
			const dy = was.top - now.top;
			if ( Math.abs( dx ) < 1 && Math.abs( dy ) < 1 && Math.abs( was.width - now.width ) < 1 ) {
				return;
			}
			el.animate(
				[ { transformOrigin: '0 0', transform: `translate(${ dx }px, ${ dy }px) scaleX(${ was.width / now.width })` }, { transformOrigin: '0 0', transform: 'none' } ],
				{ duration: 520, easing: ease, delay: Math.min( i, 8 ) * 30 }
			);
		} );
	} );

	const dragOver = ( e, id ) => {
		const types = [ ...e.dataTransfer.types ];
		if ( ! types.includes( 'application/x-formume-type' ) && ! types.includes( 'application/x-formume-field' ) ) {
			return;
		}
		e.preventDefault();
		e.stopPropagation();
		if ( ! id ) {
			setDrop( { end: true } );
			return;
		}
		const r = e.currentTarget.getBoundingClientRect();
		const after = r.width < grid.current.clientWidth * 0.75 ? e.clientX > r.left + r.width / 2 : e.clientY > r.top + r.height / 2;
		setDrop( { id, after } );
	};
	const doDrop = ( e ) => {
		e.preventDefault();
		const type = e.dataTransfer.getData( 'application/x-formume-type' );
		const fid = e.dataTransfer.getData( 'application/x-formume-field' );
		let before = null;
		if ( drop && drop.id ) {
			const at = fields.findIndex( ( f ) => f.id === drop.id );
			before = drop.after ? ( fields[ at + 1 ] || {} ).id || null : drop.id;
		}
		setDrop( null );
		onDrop( { type, fid, step: steps[ stepIndex ].id, before } );
	};

	const startResize = ( e, f ) => {
		e.preventDefault();
		e.stopPropagation();
		const card = e.currentTarget.parentNode;
		const colW = grid.current.clientWidth / 12;
		const left = card.getBoundingClientRect().left;
		const move = ( ev ) => setResizing( { id: f.id, cols: Math.max( 1, Math.min( 12, Math.round( ( ev.clientX - left ) / colW ) ) ) } );
		const up = ( ev ) => {
			window.removeEventListener( 'pointermove', move );
			window.removeEventListener( 'pointerup', up );
			setResizing( null );
			const cols = Math.max( 1, Math.min( 12, Math.round( ( ev.clientX - left ) / colW ) ) );
			if ( cols !== f.cols ) {
				onResize( f.id, cols );
			}
		};
		window.addEventListener( 'pointermove', move );
		window.addEventListener( 'pointerup', up );
	};

	return (
		<div className="fmu-canvas" onClick={ ( e ) => e.target === e.currentTarget && select( null ) } role="presentation">
			<div className="fmu-steps-tabs">
				<div className="fmu-steps-list" role="tablist" aria-label={ __( 'Steps', 'formume' ) }>
				{ steps.map( ( s, i ) => (
					<button
						key={ s.id }
						type="button"
						role="tab"
						aria-selected={ i === stepIndex }
						className={ i === stepIndex ? 'on' : '' }
						onClick={ () => {
							setStep( s.id );
							select( null );
						} }
						onDragOver={ ( e ) => {
							if ( [ ...e.dataTransfer.types ].includes( 'application/x-formume-field' ) ) {
								e.preventDefault();
							}
						} }
						onDrop={ ( e ) => {
							const fid = e.dataTransfer.getData( 'application/x-formume-field' );
							if ( fid ) {
								e.preventDefault();
								onDrop( { fid, step: s.id, before: null } );
								setStep( s.id );
							}
						} }
					>
						<b>{ i + 1 }</b>
						{ s.title || sprintf( /* translators: %d: step number. */ __( 'Step %d', 'formume' ), i + 1 ) }
					</button>
				) ) }
				</div>
				{ /* Outside the tab list: a tab list may only hold tabs. */ }
				<button type="button" onClick={ onAddStep } aria-label={ __( 'Add a step', 'formume' ) }><Icon name="add" /></button>
			</div>

			<div className={ 'fmu-paper is-' + device } style={ { maxWidth: DEVICE_WIDTH[ device ] } }>
				<div className="fmu-grid12" ref={ grid } onDragOver={ ( e ) => dragOver( e, null ) } onDrop={ doDrop } onDragLeave={ ( e ) => e.currentTarget === e.target && setDrop( null ) }>
					{ fields.map( ( f ) => {
						const cols = resizing && resizing.id === f.id ? resizing.cols : f.cols;
						const isSel = selected === f.id;
						const mark = drop && drop.id === f.id ? ( drop.after ? ' drop-after' : ' drop-before' ) : '';
						return (
							<div
								key={ f.id }
								data-fid={ f.id }
								className={ 'fmu-cf' + ( isSel ? ' sel' : '' ) + mark + ( f.mobileHalf ? ' mhalf' : '' ) }
								style={ { '--cols': cols } }
								draggable
								onDragStart={ ( e ) => {
									e.dataTransfer.setData( 'application/x-formume-field', f.id );
									e.dataTransfer.effectAllowed = 'move';
								} }
								onDragOver={ ( e ) => dragOver( e, f.id ) }
								onDrop={ doDrop }
								onClick={ ( e ) => {
									e.stopPropagation();
									select( f.id );
								} }
								role="presentation"
							>
								{ /* One real button per card for keyboard and screen readers (the card itself holds other buttons). */ }
								<button
									type="button"
									className="fmu-cf-hit"
									aria-pressed={ isSel }
									aria-label={ sprintf( /* translators: 1: field label, 2: width in columns. */ __( '%1$s, %2$d of 12 columns', 'formume' ), f.label || f.type, cols ) }
									onFocus={ () => select( f.id ) }
								/>
								{ isSel && (
									<div className="fmu-tools">
										<span className="fmu-tool-drag" title={ __( 'Drag to move (or Alt + arrow keys)', 'formume' ) }><Icon name="drag" /></span>
										<button type="button" aria-label={ __( 'Duplicate', 'formume' ) } onClick={ ( e ) => { e.stopPropagation(); onDuplicate( f.id ); } }><Icon name="duplicate" /></button>
										<button type="button" aria-label={ __( 'Delete', 'formume' ) } onClick={ ( e ) => { e.stopPropagation(); onRemove( f.id ); } }><Icon name="trash" /></button>
									</div>
								) }
								{ ( config.rules || [] ).some( ( r ) => r.target.kind === 'field' && r.target.id === f.id ) && <span className="fmu-rulebadge"><Icon name="logic" />{ __( 'Shown by a rule', 'formume' ) }</span> }
								<FieldPreview f={ f } />
								{ isSel && <span className="fmu-resize" onPointerDown={ ( e ) => startResize( e, f ) } title={ __( 'Drag to change the width', 'formume' ) } aria-hidden="true" /> }
								{ resizing && resizing.id === f.id && <span className="fmu-cols-badge">{ cols } / 12</span> }
							</div>
						);
					} ) }
					<div className={ 'fmu-drop' + ( drop && drop.end ? ' on' : '' ) }>
						{ fields.length ? __( 'Drop a field here, or click any field on the left', 'formume' ) : __( 'This step is empty. Drag a field here, or click one on the left.', 'formume' ) }
					</div>
				</div>
				<div className="fmu-paper-foot">
					<span className="fmu-help">{ steps.length > 1 ? sprintf( /* translators: 1: step number, 2: number of steps. */ __( 'Step %1$d of %2$d', 'formume' ), stepIndex + 1, steps.length ) : '' }</span>
					<span className="fmu-fake-btn">{ last ? config.options.submitLabel : config.options.nextLabel }</span>
				</div>
			</div>
		</div>
	);
}
