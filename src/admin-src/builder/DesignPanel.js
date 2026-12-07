import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { Icon } from '../Icon';
import { Seg, ToggleRow } from '../ui';
import { api } from '../api';
import { contrast, textOn } from './model';

const PRESETS = [
	{ id: 'formume', label: 'Formume', accent: '#4f46e5', radius: 12 },
	{ id: 'ink', label: __( 'Sharp ink', 'formume' ), accent: '#111827', radius: 2 },
	{ id: 'warm', label: __( 'Warm round', 'formume' ), accent: '#c2410c', radius: 18 },
	{ id: 'forest', label: __( 'Forest', 'formume' ), accent: '#047857', radius: 10 },
];
const SWATCHES = [ '#4f46e5', '#0e7490', '#047857', '#c2410c', '#be185d', '#111827' ];
const SPACING = [ 'compact', 'comfortable', 'roomy' ];

// Form designer 1:1 with mockup screen 03: one look per form, no free-text CSS (WordPress.org rule).
export default function DesignPanel( { config, setConfig } ) {
	const d = config.design;
	const set = ( patch ) => setConfig( { ...config, design: { ...d, ...patch } }, 'design' );
	const [ match, setMatch ] = useState( null );
	const accent = d.accent || '#4f46e5';
	const btn = contrast( accent, textOn( accent ) );
	const edge = contrast( accent, '#ffffff' );

	const matchSite = async () => {
		setMatch( { busy: true } );
		try {
			const site = await api.designSite();
			if ( site.accent ) {
				set( { accent: site.accent, ...( site.radius !== null ? { radius: site.radius } : {} ), themeFont: true } );
				setMatch( { found: site } );
			} else {
				setMatch( { none: true } );
			}
		} catch ( e ) {
			setMatch( { none: true } );
		}
	};

	return (
		<div className="fmu-ins-b" role="tabpanel">
			<button type="button" className="fmu-btn p fmu-center" onClick={ matchSite } disabled={ match && match.busy }><Icon name="pro" />{ match && match.busy ? __( 'Looking at your theme…', 'formume' ) : __( 'Match my site', 'formume' ) }</button>
			{ match && match.found && (
				<p className="fmu-help fmu-tight" role="status">{ sprintf( /* translators: 1: theme or Elementor, 2: colour, 3: corner radius. */ __( 'Found in %1$s: %2$s, corners %3$s.', 'formume' ), match.found.source, match.found.accent, match.found.radius === null ? __( 'unchanged', 'formume' ) : match.found.radius + ' px' ) }</p>
			) }
			{ match && match.none && <p className="fmu-help fmu-tight" role="status">{ __( 'Your theme does not name a brand colour. Pick one below.', 'formume' ) }</p> }
			<div>
				<span className="fmu-lab">{ __( 'Presets', 'formume' ) }</span>
				<div className="fmu-presets">
					{ PRESETS.map( ( p ) => (
						<button key={ p.id } type="button" className={ 'fmu-preset' + ( d.accent === p.accent && d.radius === p.radius ? ' on' : '' ) } aria-pressed={ d.accent === p.accent && d.radius === p.radius } onClick={ () => set( { accent: p.accent, radius: p.radius } ) }>
							<i style={ { background: p.accent, borderRadius: Math.min( 9, p.radius / 2 ) } } />{ p.label }
						</button>
					) ) }
				</div>
			</div>
			<div>
				<span className="fmu-lab" id="fmu-acc-l">{ __( 'Accent colour', 'formume' ) }</span>
				<div className="fmu-swatches" role="group" aria-labelledby="fmu-acc-l">
					{ SWATCHES.map( ( c ) => <button key={ c } type="button" className={ 'fmu-sw' + ( accent === c ? ' on' : '' ) } style={ { background: c } } aria-pressed={ accent === c } aria-label={ c } onClick={ () => set( { accent: c } ) } /> ) }
					<label className="fmu-sw fmu-sw-pick" title={ __( 'Any colour', 'formume' ) }>
						<span className="fmu-sr">{ __( 'Any colour', 'formume' ) }</span>
						<input type="color" value={ accent } onChange={ ( e ) => set( { accent: e.target.value } ) } />
					</label>
				</div>
			</div>
			<div>
				<label className="fmu-lab" htmlFor="fmu-ds-rad">{ sprintf( /* translators: %d: pixels. */ __( 'Corner radius · %d px', 'formume' ), d.radius ) }</label>
				<input className="fmu-range-in" id="fmu-ds-rad" type="range" min="0" max="24" value={ d.radius } onChange={ ( e ) => set( { radius: Number( e.target.value ) } ) } />
			</div>
			<div>
				<label className="fmu-lab" htmlFor="fmu-ds-sp">{ __( 'Spacing', 'formume' ) } · { { compact: __( 'Compact', 'formume' ), comfortable: __( 'Comfortable', 'formume' ), roomy: __( 'Roomy', 'formume' ) }[ d.spacing ] }</label>
				<input className="fmu-range-in" id="fmu-ds-sp" type="range" min="0" max="2" value={ SPACING.indexOf( d.spacing ) } onChange={ ( e ) => set( { spacing: SPACING[ Number( e.target.value ) ] } ) } />
			</div>
			<div>
				<span className="fmu-lab">{ __( 'Colours', 'formume' ) }</span>
				<Seg label={ __( 'Form theme', 'formume' ) } value={ d.theme } onChange={ ( v ) => set( { theme: v } ) } options={ [ { value: 'light', label: __( 'Light', 'formume' ) }, { value: 'dark', label: __( 'Dark', 'formume' ) }, { value: 'auto', label: __( 'Follow the visitor', 'formume' ) } ] } />
			</div>
			<ToggleRow label={ __( 'Full-width button', 'formume' ) } hint={ __( 'Stretches on every screen', 'formume' ) } checked={ d.fullButton } onChange={ ( v ) => set( { fullButton: v } ) } />
			<ToggleRow label={ __( 'Use the theme font', 'formume' ) } hint={ __( 'Recommended: no extra download', 'formume' ) } checked={ d.themeFont } onChange={ ( v ) => set( { themeFont: v } ) } />
			<p className={ 'fmu-callout ' + ( btn >= 4.5 ? 'ok' : 'warn' ) }><Icon name={ btn >= 4.5 ? 'done' : 'warning' } />{ sprintf( /* translators: %s: contrast ratio. */ __( 'Button text contrast %s : 1', 'formume' ), btn ) } { btn >= 4.5 ? __( '(AA passes).', 'formume' ) : __( '(below AA: pick a darker or brighter colour).', 'formume' ) }</p>
			{ edge < 3 && <p className="fmu-callout warn"><Icon name="warning" />{ sprintf( /* translators: %s: contrast ratio. */ __( 'This accent is pale on white (%s : 1): selected choices and focus rings will be hard to see. Pick a stronger colour.', 'formume' ), edge ) }</p> }
			<p className="fmu-help">{ __( 'Applies to this form only. See it with Preview.', 'formume' ) }</p>
		</div>
	);
}
