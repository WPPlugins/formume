import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { Icon } from '../Icon';
import { ToggleRow, Seg } from '../ui';
import { KIND, WIDTHS, TYPE_LABEL, hasOptions, isLayout } from './model';
import RuleEditor from './RuleEditor';
import EmailsPanel from './EmailsPanel';
import MarketingPanel from './MarketingPanel';
import ConnectPanel from './ConnectPanel';
import { EXT } from '../extensions';
import DesignPanel from './DesignPanel';
import { Cond } from './RuleEditor';
import { canTest, opsFor, calc } from './model';

function Text( { id, label, value, onChange, help, multiline = false, type = 'text', ...rest } ) {
	const Tag = multiline ? 'textarea' : 'input';
	return (
		<div>
			<label className="fmu-lab" htmlFor={ id }>{ label }</label>
			<Tag className="fmu-in" id={ id } type={ multiline ? undefined : type } value={ value ?? '' } onChange={ ( e ) => onChange( e.target.value ) } aria-describedby={ help ? id + '-h' : undefined } { ...rest } />
			{ help && <p className="fmu-help" id={ id + '-h' }>{ help }</p> }
		</div>
	);
}

function Options( { f, set, rename } ) {
	const opts = f.options || [];
	const put = ( list ) => set( { options: list } );
	return (
		<div>
			<span className="fmu-lab">{ __( 'Choices', 'formume' ) }</span>
			<ol className="fmu-opts">
				{ opts.map( ( o, i ) => (
					<li key={ i }>
						<label className="fmu-sr" htmlFor={ `fmu-opt-${ f.id }-${ i }` }>{ sprintf( /* translators: %d: choice number. */ __( 'Choice %d', 'formume' ), i + 1 ) }</label>
						<input
							className="fmu-in"
							id={ `fmu-opt-${ f.id }-${ i }` }
							value={ o.label }
							onChange={ ( e ) => {
								const label = e.target.value;
								// The stored value follows the label; rules that test the old value follow too.
								rename( opts.map( ( x, j ) => ( j === i ? { ...x, label, value: label.trim() || x.value } : x ) ), o.value, label.trim() || o.value );
							} }
						/>
						<button type="button" className="fmu-btn icon ghost sm" disabled={ ! i } aria-label={ __( 'Move up', 'formume' ) } onClick={ () => put( opts.map( ( x, j ) => ( j === i - 1 ? opts[ i ] : j === i ? opts[ i - 1 ] : x ) ) ) }><span aria-hidden="true">↑</span></button>
						<button type="button" className="fmu-btn icon ghost sm" disabled={ opts.length < 2 } aria-label={ __( 'Remove choice', 'formume' ) } onClick={ () => put( opts.filter( ( _, j ) => j !== i ) ) }><Icon name="close" /></button>
						{ f.type === 'imagechoice' && (
							<div className="fmu-img-row">
								{ o.image ? <img src={ o.image } alt="" /> : <span className="fmu-img-ph"><Icon name="imagechoice" field /></span> }
								<label className="fmu-sr" htmlFor={ `fmu-opt-img-${ f.id }-${ i }` }>{ __( 'Image address', 'formume' ) }</label>
								<input className="fmu-in" id={ `fmu-opt-img-${ f.id }-${ i }` } type="url" placeholder="https://" value={ o.image || '' } onChange={ ( e ) => put( opts.map( ( x, j ) => ( j === i ? { ...x, image: e.target.value } : x ) ) ) } />
								{ window.wp && window.wp.media && (
									<button
										type="button"
										className="fmu-btn sm"
										onClick={ () => {
											const frame = window.wp.media( { title: __( 'Choose an image', 'formume' ), library: { type: 'image' }, multiple: false } );
											frame.on( 'select', () => {
												const a = frame.state().get( 'selection' ).first().toJSON();
												const url = ( a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url ) || '';
												put( opts.map( ( x, j ) => ( j === i ? { ...x, image: url } : x ) ) );
											} );
											frame.open();
										} }
									>
										{ __( 'Choose', 'formume' ) }
									</button>
								) }
							</div>
						) }
					</li>
				) ) }
			</ol>
			<button
				type="button"
				className="fmu-btn sm soft"
				onClick={ () => {
					const label = sprintf( /* translators: %d: choice number. */ __( 'Option %d', 'formume' ), opts.length + 1 );
					put( [ ...opts, { value: label, label } ] );
				} }
			>
				<Icon name="add" />{ __( 'Add a choice', 'formume' ) }
			</button>
		</div>
	);
}

// Right panel. With a field selected: Field / Logic / Style. With nothing selected: this step and the form's basics.
export default function Inspector( { field, setField, config, setConfig, step, onDeleteStep } ) {
	const [ tab, setTab ] = useState( 'field' );
	const [ formTab, setFormTab ] = useState( 'form' );

	if ( ! field ) {
		const s = config.steps.find( ( x ) => x.id === step ) || config.steps[ 0 ];
		const setStep = ( patch ) => setConfig( { ...config, steps: config.steps.map( ( x ) => ( x.id === s.id ? { ...x, ...patch } : x ) ) }, 'step-' + s.id );
		const setOpt = ( patch ) => setConfig( { ...config, options: { ...config.options, ...patch } }, 'options' );
		const setAfter = ( patch ) => setConfig( { ...config, after: { ...config.after, ...patch } }, 'after' );
		return (
			<div className="fmu-ins">
				<div className="fmu-ins-h"><span className="fmu-ic"><Icon name="forms" /></span><div><b>{ __( 'Form settings', 'formume' ) }</b><small>{ __( 'Click a field to edit it', 'formume' ) }</small></div></div>
				<div className="fmu-tabs" role="tablist">
					<button type="button" role="tab" aria-selected={ formTab === 'form' } onClick={ () => setFormTab( 'form' ) }>{ __( 'Form', 'formume' ) }</button>
					<button type="button" role="tab" aria-selected={ formTab === 'emails' } onClick={ () => setFormTab( 'emails' ) }><Icon name="send" />{ __( 'Emails', 'formume' ) }</button>
					<button type="button" role="tab" aria-selected={ formTab === 'design' } onClick={ () => setFormTab( 'design' ) }><Icon name="style" />{ __( 'Design', 'formume' ) }</button>
				</div>
				{ formTab === 'design' ? <DesignPanel config={ config } setConfig={ setConfig } /> : formTab === 'emails' ? <EmailsPanel config={ config } setConfig={ setConfig } /> : (
				<div className="fmu-ins-b" role="tabpanel">
					{ config.steps.length > 1 && (
						<>
							<Text id="fmu-step-title" label={ __( 'Step title', 'formume' ) } value={ s.title } onChange={ ( v ) => setStep( { title: v } ) } help={ __( 'Shown above the progress bar.', 'formume' ) } />
							<RuleEditor config={ config } setConfig={ setConfig } target={ { kind: 'step', id: s.id } } name={ __( 'This step', 'formume' ) } />
							<button type="button" className="fmu-btn sm ghost" onClick={ () => onDeleteStep( s.id ) }><Icon name="trash" />{ __( 'Remove this step', 'formume' ) }</button>
							<div className="fmu-divh" />
						</>
					) }
					<Text id="fmu-submit-label" label={ __( 'Send button', 'formume' ) } value={ config.options.submitLabel } onChange={ ( v ) => setOpt( { submitLabel: v } ) } />
					{ config.steps.length > 1 && (
						<div className="fmu-two">
							<Text id="fmu-next-label" label={ __( 'Next button', 'formume' ) } value={ config.options.nextLabel } onChange={ ( v ) => setOpt( { nextLabel: v } ) } />
							<Text id="fmu-back-label" label={ __( 'Back button', 'formume' ) } value={ config.options.backLabel } onChange={ ( v ) => setOpt( { backLabel: v } ) } />
						</div>
					) }
					<div className="fmu-divh" />
					<span className="fmu-lab">{ __( 'After sending', 'formume' ) }</span>
					<Seg label={ __( 'After sending', 'formume' ) } value={ config.after.type } onChange={ ( v ) => setAfter( { type: v } ) } options={ [ { value: 'message', label: __( 'Show a message', 'formume' ) }, { value: 'redirect', label: __( 'Go to a page', 'formume' ) } ] } />
					{ config.after.type === 'redirect' ? (
						<Text id="fmu-after-url" type="url" label={ __( 'Page address', 'formume' ) } value={ config.after.url } onChange={ ( v ) => setAfter( { url: v } ) } placeholder="https://" />
					) : (
						<>
							<Text id="fmu-after-msg" multiline label={ __( 'Thank-you message', 'formume' ) } value={ config.after.message } onChange={ ( v ) => setAfter( { message: v } ) } />
							<ByAnswer config={ config } setAfter={ setAfter } />
						</>
					) }
					<div className="fmu-divh" />
					<RuleEditor config={ config } setConfig={ setConfig } target={ { kind: 'submit', id: '' } } name={ __( 'The send button', 'formume' ) } />
					<div className="fmu-divh" />
					<span className="fmu-lab">{ __( 'Entries', 'formume' ) }</span>
					<ToggleRow
						label={ __( 'Save answers of people who leave', 'formume' ) }
						hint={ __( 'Shown as Partial in Entries and deleted after 30 days. No cookies. With a consent box on the form, nothing is kept until it is ticked.', 'formume' ) }
						checked={ config.options.partials }
						onChange={ ( v ) => setOpt( { partials: v } ) }
					/>
					<ToggleRow
						label={ __( 'Save and finish later', 'formume' ) }
						hint={ __( 'Adds a button that gives people a link to come back to their answers (also emailed when the form has an email field). Works for 30 days. Files are not kept.', 'formume' ) }
						checked={ !! config.options.saveResume }
						onChange={ ( v ) => setOpt( { saveResume: v } ) }
					/>
					<label className="fmu-lab" htmlFor="fmu-retention">{ __( 'Keep entries for', 'formume' ) }</label>
					<select id="fmu-retention" className="fmu-in" value={ String( config.options.retentionDays ) } onChange={ ( e ) => setOpt( { retentionDays: Number( e.target.value ) } ) } aria-describedby="fmu-retention-h">
						<option value="0">{ __( 'Until I delete them', 'formume' ) }</option>
						{ [ 30, 90, 180, 365, 730 ].map( ( d ) => <option key={ d } value={ d }>{ sprintf( /* translators: %d: days. */ __( '%d days', 'formume' ), d ) }</option> ) }
					</select>
					<p className="fmu-help" id="fmu-retention-h">{ __( 'Older entries and their files are deleted every day. Spam and the trash are emptied after 30 days.', 'formume' ) }</p>
					<div className="fmu-divh" />
					<span className="fmu-lab">{ __( 'Spam', 'formume' ) }</span>
					<ToggleRow
						label={ __( 'Block throwaway email addresses', 'formume' ) }
						hint={ __( 'Addresses from one-time mail services are refused with a friendly message.', 'formume' ) }
						checked={ config.options.blockDisposable }
						onChange={ ( v ) => setOpt( { blockDisposable: v } ) }
					/>
					<label className="fmu-lab" htmlFor="fmu-captcha">{ __( 'Spam check', 'formume' ) }</label>
					<select id="fmu-captcha" className="fmu-in" value={ config.options.captcha } onChange={ ( e ) => setOpt( { captcha: e.target.value } ) } aria-describedby="fmu-captcha-h">
						<option value="none">{ __( 'Built-in only (no puzzle)', 'formume' ) }</option>
						<option value="turnstile">Cloudflare Turnstile</option>
						<option value="hcaptcha">hCaptcha</option>
						<option value="recaptcha">Google reCAPTCHA v3</option>
					</select>
					<p className="fmu-help" id="fmu-captcha-h">{ __( 'Add the keys in Settings → Spam protection. Without keys the form uses the built-in checks only.', 'formume' ) }</p>
					<div className="fmu-divh" />
					<span className="fmu-lab">{ __( 'Marketing', 'formume' ) }</span>
					<MarketingPanel config={ config } setOpt={ setOpt } />
					<div className="fmu-divh" />
					<span className="fmu-lab">{ __( 'Connect', 'formume' ) }</span>
					<ConnectPanel config={ config } setOpt={ setOpt } />
					{ EXT.formPanels.map( ( p ) => (
						<div key={ p.id } className="fmu-stack">
							<div className="fmu-divh" />
							<span className="fmu-lab">{ p.title }</span>
							<p.Component config={ config } setOpt={ setOpt } setPro={ ( patch ) => setOpt( { pro: { ...( config.options.pro || {} ), ...patch } } ) } />
						</div>
					) ) }
				</div>
				) }
			</div>
		);
	}

	const kind = KIND[ field.type ];
	const set = ( patch ) => setField( field.id, patch );
	const fid = 'fmu-f-' + field.id;
	const numberish = ( v ) => ( v === '' ? null : Number( v ) );

	return (
		<div className="fmu-ins">
			<div className="fmu-ins-h">
				<span className="fmu-ic"><Icon name={ field.type } field /></span>
				<div><b>{ TYPE_LABEL[ field.type ] }</b><small>{ __( 'Field id', 'formume' ) } <code>{ field.id }</code></small></div>
			</div>
			<div className="fmu-tabs" role="tablist">
				<button type="button" role="tab" aria-selected={ tab === 'field' } onClick={ () => setTab( 'field' ) }>{ __( 'Field', 'formume' ) }</button>
				<button type="button" role="tab" aria-selected={ tab === 'logic' } onClick={ () => setTab( 'logic' ) }><Icon name="logic" />{ __( 'Logic', 'formume' ) }</button>
				<button type="button" role="tab" aria-selected={ tab === 'style' } onClick={ () => setTab( 'style' ) }><Icon name="style" />{ __( 'Style', 'formume' ) }</button>
			</div>

			{ tab === 'field' && (
				<div className="fmu-ins-b" role="tabpanel">
					{ field.type === 'content' ? (
						<Text id={ fid + '-html' } multiline rows="6" label={ __( 'Text', 'formume' ) } value={ field.html } onChange={ ( v ) => set( { html: v } ) } help={ __( 'Links, bold and lists are allowed.', 'formume' ) } />
					) : field.type !== 'divider' && (
						<Text id={ fid + '-label' } label={ field.type === 'heading' ? __( 'Heading text', 'formume' ) : __( 'Label', 'formume' ) } value={ field.label } onChange={ ( v ) => set( { label: v } ) } multiline={ kind === 'consent' } />
					) }
					{ field.type === 'heading' && (
						<div><span className="fmu-lab">{ __( 'Size', 'formume' ) }</span><Seg label={ __( 'Heading size', 'formume' ) } value={ field.level } onChange={ ( v ) => set( { level: v } ) } options={ [ { value: 2, label: __( 'Large', 'formume' ) }, { value: 3, label: __( 'Medium', 'formume' ) }, { value: 4, label: __( 'Small', 'formume' ) } ] } /></div>
					) }
					{ 'placeholder' in field && <Text id={ fid + '-ph' } label={ __( 'Placeholder', 'formume' ) } value={ field.placeholder } onChange={ ( v ) => set( { placeholder: v } ) } help={ __( 'An example answer, not the question.', 'formume' ) } /> }
					{ ! isLayout( field ) && field.type !== 'hidden' && <Text id={ fid + '-help' } label={ __( 'Help text', 'formume' ) } value={ field.help } onChange={ ( v ) => set( { help: v } ) } placeholder={ __( 'Shown under the field', 'formume' ) } /> }
					{ hasOptions( field ) && (
						<Options
							f={ field }
							set={ set }
							rename={ ( options, from, to ) => {
								const swap = ( g ) => ( { ...g, items: g.items.map( ( it ) => ( it.items ? swap( it ) : it.field === field.id && it.value === from ? { ...it, value: to } : it ) ) } );
								setConfig(
									{ ...config, fields: config.fields.map( ( x ) => ( x.id === field.id ? { ...x, options } : x ) ), rules: ( config.rules || [] ).map( ( r ) => ( { ...r, when: swap( r.when ) } ) ) },
									field.id + ':options'
								);
							} }
						/>
					) }
					{ kind === 'number' && (
						<div className="fmu-two">
							<Text id={ fid + '-min' } type="number" label={ __( 'Lowest', 'formume' ) } value={ field.min ?? '' } onChange={ ( v ) => set( { min: numberish( v ) } ) } />
							<Text id={ fid + '-max' } type="number" label={ __( 'Highest', 'formume' ) } value={ field.max ?? '' } onChange={ ( v ) => set( { max: numberish( v ) } ) } />
						</div>
					) }
					{ field.type === 'rating' && <Text id={ fid + '-stars' } type="number" min="3" max="10" label={ __( 'Number of stars', 'formume' ) } value={ field.max } onChange={ ( v ) => set( { max: Math.max( 3, Math.min( 10, Number( v ) || 5 ) ) } ) } /> }
					{ [ 'text', 'textarea' ].includes( field.type ) && <Text id={ fid + '-maxlen' } type="number" min="0" label={ __( 'Longest answer (characters)', 'formume' ) } value={ field.maxLength || '' } onChange={ ( v ) => set( { maxLength: Number( v ) || 0 } ) } help={ __( 'Leave empty for no limit.', 'formume' ) } /> }
					{ field.type === 'hidden' && (
						<>
							<div><span className="fmu-lab">{ __( 'Value comes from', 'formume' ) }</span><Seg label={ __( 'Value comes from', 'formume' ) } value={ field.source } onChange={ ( v ) => set( { source: v } ) } options={ [ { value: 'static', label: __( 'Fixed text', 'formume' ) }, { value: 'url', label: __( 'Link', 'formume' ) }, { value: 'page', label: __( 'Page', 'formume' ) } ] } /></div>
							{ field.source === 'url' && <Text id={ fid + '-key' } label={ __( 'Link parameter', 'formume' ) } value={ field.key } onChange={ ( v ) => set( { key: v } ) } placeholder="utm_source" /> }
							{ field.source === 'static' && <Text id={ fid + '-def' } label={ __( 'Value', 'formume' ) } value={ field.default } onChange={ ( v ) => set( { default: v } ) } /> }
						</>
					) }
					{ EXT.fields[ field.type ] && EXT.fields[ field.type ].Settings && ( () => {
						const Own = EXT.fields[ field.type ].Settings;
						return <Own field={ field } set={ set } config={ config } fid={ fid } />;
					} )() }
					{ kind === 'calc' && <CalcSettings field={ field } set={ set } config={ config } fid={ fid } /> }
					{ field.type === 'file' && (
						<>
							<div>
								<span className="fmu-lab">{ __( 'Allowed files', 'formume' ) }</span>
								<Seg label={ __( 'Allowed files', 'formume' ) } value={ field.accept } onChange={ ( v ) => set( { accept: v } ) } options={ [ { value: 'documents', label: __( 'Documents', 'formume' ) }, { value: 'images', label: __( 'Images', 'formume' ) }, { value: 'both', label: __( 'Both', 'formume' ) }, { value: 'any', label: __( 'Any safe type', 'formume' ) } ] } />
								<p className="fmu-help">{ __( 'Programs, scripts, web pages and SVG files are never accepted.', 'formume' ) }</p>
							</div>
							<div className="fmu-two">
								<Text id={ fid + '-mb' } type="number" min="1" max={ window.formumeAdmin && window.formumeAdmin.uploadCapMb } label={ __( 'Largest file (MB)', 'formume' ) } value={ field.maxMb } onChange={ ( v ) => set( { maxMb: Math.max( 1, Math.min( 50, Number( v ) || 1 ) ) } ) } />
								<Text id={ fid + '-max' } type="number" min="1" max="5" label={ __( 'Number of files', 'formume' ) } value={ field.max } onChange={ ( v ) => set( { max: Math.max( 1, Math.min( 5, Number( v ) || 1 ) ) } ) } />
							</div>
							{ window.formumeAdmin && field.maxMb > window.formumeAdmin.uploadCapMb && (
								<p className="fmu-callout warn"><Icon name="warning" />{ sprintf( /* translators: %d: megabytes. */ __( 'This server accepts files up to %d MB, so that is the real limit.', 'formume' ), window.formumeAdmin.uploadCapMb ) }</p>
							) }
						</>
					) }
					{ field.type !== 'hidden' && (
						<div>
							<span className="fmu-lab">{ __( 'Width', 'formume' ) }</span>
							<div className="fmu-widths" role="group" aria-label={ __( 'Width', 'formume' ) }>
								{ WIDTHS.map( ( [ cols, label ] ) => (
									<button key={ cols } type="button" aria-pressed={ field.cols === cols } onClick={ () => set( { cols } ) }>{ label }</button>
								) ) }
							</div>
							<p className="fmu-help">{ __( 'Or drag the field\'s right edge on the canvas.', 'formume' ) }</p>
						</div>
					) }
					<div className="fmu-divh" />
					{ ! isLayout( field ) && field.type !== 'hidden' && kind !== 'calc' && <ToggleRow label={ __( 'Required', 'formume' ) } hint={ __( 'Visitors must answer it', 'formume' ) } checked={ field.required } onChange={ ( v ) => set( { required: v } ) } /> }
					{ 'readonly' in field && field.type !== 'hidden' && <ToggleRow label={ __( 'Read only', 'formume' ) } hint={ __( 'Shows the starting value, cannot be changed', 'formume' ) } checked={ field.readonly } onChange={ ( v ) => set( { readonly: v } ) } /> }
					{ field.type !== 'hidden' && <ToggleRow label={ __( 'Side by side on phones', 'formume' ) } hint={ __( 'Keep half width on small screens', 'formume' ) } checked={ !! field.mobileHalf } onChange={ ( v ) => set( { mobileHalf: v } ) } /> }
					{ ! isLayout( field ) && field.type !== 'hidden' && ! field.label.trim() && (
						<p className="fmu-callout warn"><Icon name="warning" />{ __( 'Add a label: people using screen readers rely on it.', 'formume' ) }</p>
					) }
				</div>
			) }
			{ tab === 'logic' && (
				<div className="fmu-ins-b" role="tabpanel">
					<RuleEditor config={ config } setConfig={ setConfig } target={ { kind: 'field', id: field.id } } name={ __( 'This field', 'formume' ) } />
				</div>
			) }
			{ tab === 'style' && (
				<div className="fmu-ins-b" role="tabpanel">
					<p className="fmu-help">{ __( 'The look is set for the whole form: click an empty spot on the canvas, then Form settings → Design.', 'formume' ) }</p>
				</div>
			) }
		</div>
	);
}

// Calculation: a formula over other answers. Click a field to add it; choices count as the number in their text.
function CalcSettings( { field, set, config, fid } ) {
	const usable = config.fields.filter( ( f ) => f.id !== field.id && [ 'number', 'one', 'many', 'rating', 'consent', 'calc' ].includes( KIND[ f.type ] ) && f.type !== 'country' );
	const ok = ! field.formula || calc( field.formula, {} ) !== null;
	return (
		<>
			<div>
				<label className="fmu-lab" htmlFor={ fid + '-formula' }>{ __( 'Formula', 'formume' ) }</label>
				<textarea className="fmu-in" id={ fid + '-formula' } rows="3" value={ field.formula } placeholder="{f_qty} * 25" onChange={ ( e ) => set( { formula: e.target.value } ) } aria-describedby={ fid + '-formula-h' } aria-invalid={ ! ok } />
				<p className="fmu-help" id={ fid + '-formula-h' }>{ __( 'Use + − × ÷ as + - * / and brackets. Choices count as the number in their text, like "Logo (50)" → 50. Ticked checkboxes add up.', 'formume' ) }</p>
				{ ! ok && <p className="fmu-callout warn"><Icon name="warning" />{ __( 'This formula has a mistake: check the brackets and signs.', 'formume' ) }</p> }
				{ usable.length > 0 && (
					<div className="fmu-chips-add" role="group" aria-label={ __( 'Add a field to the formula', 'formume' ) }>
						{ usable.map( ( f ) => (
							<button key={ f.id } type="button" className="fmu-btn sm soft" onClick={ () => set( { formula: ( ( field.formula || '' ).trim() + ' {' + f.id + '}' ).trim() } ) }>
								<Icon name="add" />{ f.label || f.id }
							</button>
						) ) }
					</div>
				) }
				{ usable.length === 0 && <p className="fmu-help">{ __( 'Add a number, choice or rating field first: the formula uses their answers.', 'formume' ) }</p> }
			</div>
			<div className="fmu-two">
				<Text id={ fid + '-prefix' } label={ __( 'Before the number', 'formume' ) } value={ field.prefix } onChange={ ( v ) => set( { prefix: v } ) } placeholder="£" maxLength="10" />
				<Text id={ fid + '-suffix' } label={ __( 'After the number', 'formume' ) } value={ field.suffix } onChange={ ( v ) => set( { suffix: v } ) } placeholder={ __( 'kg', 'formume' ) } maxLength="10" />
			</div>
			<label className="fmu-lab" htmlFor={ fid + '-dec' }>{ __( 'Decimal places', 'formume' ) }</label>
			<select id={ fid + '-dec' } className="fmu-in" value={ String( field.decimals ?? 2 ) } onChange={ ( e ) => set( { decimals: Number( e.target.value ) } ) }>
				{ [ 0, 1, 2, 3, 4 ].map( ( n ) => <option key={ n } value={ n }>{ n }</option> ) }
			</select>
		</>
	);
}

// A different thank-you message for some answers (first match wins), e.g. "Online shop" → shop next steps.
function ByAnswer( { config, setAfter } ) {
	const list = config.after.byAnswer || [];
	const testable = config.fields.filter( canTest );
	const byId = ( id ) => config.fields.find( ( f ) => f.id === id );
	const put = ( next ) => setAfter( { byAnswer: next } );
	if ( ! testable.length ) {
		return null;
	}
	const blank = () => {
		const f = testable[ 0 ];
		return { field: f.id, op: opsFor( f )[ 0 ], value: hasOptions( f ) ? ( f.options[ 0 ] || {} ).value || '' : '' };
	};
	return (
		<div className="fmu-stack">
			{ list.map( ( b, i ) => (
				<div key={ i } className="fmu-rule">
					<span className="fmu-caps">{ sprintf( /* translators: %d: number. */ __( 'Message %d instead, when', 'formume' ), i + 1 ) }</span>
					{ b.when.items.map( ( c, j ) => ( c.items ? null : (
						<Cond key={ j } uid={ 'ba' + i + '-' + j } testable={ testable } byId={ byId } c={ c } first={ j === 0 } word={ __( 'and', 'formume' ) }
							onChange={ ( v ) => put( list.map( ( x, k ) => ( k === i ? { ...x, when: { ...x.when, items: x.when.items.map( ( y, m ) => ( m === j ? v : y ) ) } } : x ) ) ) }
							onRemove={ () => put( list.map( ( x, k ) => ( k === i ? { ...x, when: { ...x.when, items: x.when.items.filter( ( _, m ) => m !== j ) } } : x ) ).filter( ( x ) => x.when.items.length ) ) } />
					) ) ) }
					<label className="fmu-sr" htmlFor={ 'fmu-ba-' + i }>{ __( 'Message', 'formume' ) }</label>
					<textarea id={ 'fmu-ba-' + i } className="fmu-in" value={ b.message } placeholder={ __( 'Thank-you message for these answers', 'formume' ) } onChange={ ( e ) => put( list.map( ( x, k ) => ( k === i ? { ...x, message: e.target.value } : x ) ) ) } />
					<button type="button" className="fmu-btn sm ghost" onClick={ () => put( list.filter( ( _, k ) => k !== i ) ) }><Icon name="trash" />{ __( 'Remove', 'formume' ) }</button>
				</div>
			) ) }
			{ list.length < 10 && <button type="button" className="fmu-btn sm soft" onClick={ () => put( [ ...list, { when: { match: 'all', items: [ blank() ] }, message: '' } ] ) }><Icon name="add" />{ __( 'Another message for some answers', 'formume' ) }</button> }
		</div>
	);
}
