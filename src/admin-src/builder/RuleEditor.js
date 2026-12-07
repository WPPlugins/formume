import { __, sprintf } from '@wordpress/i18n';
import { Icon } from '../Icon';
import { Seg } from '../ui';
import { OPS, NO_VALUE, opsFor, canTest, newId, hasOptions, KIND } from './model';

export function Cond( { c, onChange, onRemove, first, word, testable, byId, uid } ) {
	const f = byId( c.field ) || testable[ 0 ];
	const ops = opsFor( f );
	const idBase = 'fmu-c-' + uid;
	return (
		<div className="fmu-sent">
			<span className="fmu-word">{ first ? __( 'If', 'formume' ) : word }</span>
			<label className="fmu-sr" htmlFor={ idBase + 'f' }>{ __( 'Field', 'formume' ) }</label>
			<select
				id={ idBase + 'f' }
				className="fmu-tok f"
				value={ f.id }
				onChange={ ( e ) => {
					const nf = byId( e.target.value );
					onChange( { field: nf.id, op: opsFor( nf )[ 0 ], value: hasOptions( nf ) ? ( nf.options[ 0 ] || {} ).value || '' : '' } );
				} }
			>
				{ testable.map( ( x ) => <option key={ x.id } value={ x.id }>{ x.label || x.id }</option> ) }
			</select>
			<label className="fmu-sr" htmlFor={ idBase + 'o' }>{ __( 'Check', 'formume' ) }</label>
			<select id={ idBase + 'o' } className="fmu-tok o" value={ ops.includes( c.op ) ? c.op : ops[ 0 ] } onChange={ ( e ) => onChange( { ...c, op: e.target.value } ) }>
				{ ops.map( ( o ) => <option key={ o } value={ o }>{ OPS[ o ] }</option> ) }
			</select>
			{ ! NO_VALUE.includes( c.op ) && ( hasOptions( f ) ? (
				<>
					<label className="fmu-sr" htmlFor={ idBase + 'v' }>{ __( 'Answer', 'formume' ) }</label>
					<select id={ idBase + 'v' } className="fmu-tok v" value={ c.value } onChange={ ( e ) => onChange( { ...c, value: e.target.value } ) }>
						{ f.options.map( ( o ) => <option key={ o.value } value={ o.value }>{ o.label }</option> ) }
					</select>
				</>
			) : (
				<>
					<label className="fmu-sr" htmlFor={ idBase + 'v' }>{ __( 'Answer', 'formume' ) }</label>
					<input id={ idBase + 'v' } className="fmu-tok v" type={ [ 'number', 'rating' ].includes( KIND[ f.type ] ) ? 'number' : 'text' } value={ c.value } onChange={ ( e ) => onChange( { ...c, value: e.target.value } ) } placeholder={ __( 'answer', 'formume' ) } />
				</>
			) ) }
			<button type="button" className="fmu-btn icon ghost sm fmu-x" onClick={ onRemove } aria-label={ __( 'Remove this condition', 'formume' ) }><Icon name="close" /></button>
		</div>
	);
}

// Smart rules as sentences: "This field is shown when … all/any of: If [field] [is] [value] …".
export default function RuleEditor( { config, setConfig, target, name } ) {
	const rules = config.rules || [];
	const rule = rules.find( ( r ) => r.target.kind === target.kind && ( target.kind === 'submit' || r.target.id === target.id ) );
	const testable = config.fields.filter( ( f ) => canTest( f ) && f.id !== target.id );
	const byId = ( id ) => config.fields.find( ( f ) => f.id === id );
	const key = 'rule-' + target.kind + target.id;

	const put = ( next ) => {
		const others = rules.filter( ( r ) => r !== rule );
		setConfig( { ...config, rules: next ? [ ...others, next ] : others }, key );
	};
	const blank = () => {
		const f = testable[ 0 ];
		return { field: f.id, op: opsFor( f )[ 0 ], value: hasOptions( f ) ? ( f.options[ 0 ] || {} ).value || '' : '' };
	};

	if ( ! testable.length ) {
		return <p className="fmu-preview-sent">{ __( 'Add another question first: rules look at the answers to other fields.', 'formume' ) }</p>;
	}
	if ( ! rule ) {
		return (
			<>
				<p className="fmu-preview-sent">{ sprintf( /* translators: %s: "This field", "This step" or "The send button". */ __( '%s is always shown. Add a rule to show or hide it depending on an answer.', 'formume' ), name ) }</p>
				<button
					type="button"
					className="fmu-btn soft"
					onClick={ () => put( { id: newId( 'r_', rules.map( ( r ) => r.id ) ), target: { kind: target.kind, id: target.id || '' }, action: 'show', when: { match: 'all', items: [ blank() ] } } ) }
				>
					<Icon name="add" />{ __( 'Add a rule', 'formume' ) }
				</button>
			</>
		);
	}

	const setWhen = ( when ) => put( { ...rule, when } );


	const joinWord = ( match ) => ( match === 'any' ? __( 'or', 'formume' ) : __( 'and', 'formume' ) );
	const items = rule.when.items;
	const setItem = ( i, v ) => {
		const next = items.map( ( x, j ) => ( j === i ? v : x ) ).filter( Boolean );
		return next.length ? setWhen( { ...rule.when, items: next } ) : put( null );
	};

	// Sentence preview.
	const say = ( c ) => {
		const f = byId( c.field );
		const val = hasOptions( f || {} ) ? ( ( f.options.find( ( o ) => o.value === c.value ) || {} ).label || c.value ) : c.value;
		return ( f ? f.label : '?' ) + ' ' + OPS[ c.op ] + ( NO_VALUE.includes( c.op ) ? '' : ' ' + val );
	};
	const sayGroup = ( g ) => g.items.map( ( it ) => ( it.items ? '(' + sayGroup( it ) + ')' : say( it ) ) ).join( ' ' + joinWord( g.match ) + ' ' );

	return (
		<>
			<div>
				<span className="fmu-lab">{ name }</span>
				<Seg label={ __( 'Rule action', 'formume' ) } value={ rule.action } onChange={ ( v ) => put( { ...rule, action: v } ) } options={ [ { value: 'show', label: __( 'is shown when', 'formume' ) }, { value: 'hide', label: __( 'is hidden when', 'formume' ) } ] } />
			</div>
			<div className="fmu-rule">
				<div className="fmu-row">
					<span className="fmu-caps">{ __( 'Match', 'formume' ) }</span>
					<Seg label={ __( 'Match', 'formume' ) } value={ rule.when.match } onChange={ ( v ) => setWhen( { ...rule.when, match: v } ) } options={ [ { value: 'all', label: __( 'All', 'formume' ) }, { value: 'any', label: __( 'Any', 'formume' ) } ] } />
					<span className="fmu-help" style={ { margin: 0 } }>{ __( 'of these', 'formume' ) }</span>
				</div>
				{ items.map( ( it, i ) =>
					it.items ? (
						<div className="fmu-grp-or" key={ i }>
							<div className="fmu-row">
								<span className="fmu-caps">{ joinWord( rule.when.match ) } </span>
								<Seg label={ __( 'Match in this group', 'formume' ) } value={ it.match } onChange={ ( v ) => setItem( i, { ...it, match: v } ) } options={ [ { value: 'any', label: __( 'any of', 'formume' ) }, { value: 'all', label: __( 'all of', 'formume' ) } ] } />
							</div>
							{ it.items.map( ( c, j ) => (
								<Cond
									key={ j }
									uid={ rule.id + '-' + i + '-' + j }
									testable={ testable }
									byId={ byId }
									c={ c }
									first={ false }
									word={ j ? joinWord( it.match ) : '·' }
									onChange={ ( v ) => setItem( i, { ...it, items: it.items.map( ( x, k ) => ( k === j ? v : x ) ) } ) }
									onRemove={ () => {
										const rest = it.items.filter( ( _, k ) => k !== j );
										setItem( i, rest.length ? { ...it, items: rest } : null );
									} }
								/>
							) ) }
							<button type="button" className="fmu-btn sm ghost" onClick={ () => setItem( i, { ...it, items: [ ...it.items, blank() ] } ) }><Icon name="add" />{ it.match === 'any' ? __( 'Or…', 'formume' ) : __( 'And…', 'formume' ) }</button>
						</div>
					) : (
						<Cond key={ i } uid={ rule.id + '-' + i } testable={ testable } byId={ byId } c={ it } first={ i === 0 } word={ joinWord( rule.when.match ) } onChange={ ( v ) => setItem( i, v ) } onRemove={ () => setItem( i, null ) } />
					)
				) }
				<div className="fmu-row">
					<button type="button" className="fmu-btn sm ghost" onClick={ () => setWhen( { ...rule.when, items: [ ...items, blank() ] } ) }><Icon name="add" />{ rule.when.match === 'any' ? __( 'Or…', 'formume' ) : __( 'And…', 'formume' ) }</button>
					<button type="button" className="fmu-btn sm ghost" onClick={ () => setWhen( { ...rule.when, items: [ ...items, { match: rule.when.match === 'any' ? 'all' : 'any', items: [ blank() ] } ] } ) }><Icon name="add" />{ __( 'Group', 'formume' ) }</button>
				</div>
			</div>
			<p className="fmu-preview-sent">
				{ __( 'Reads as:', 'formume' ) } <b>{ rule.action === 'show' ? __( 'Show', 'formume' ) : __( 'Hide', 'formume' ) } { name.toLowerCase() }</b> { __( 'if', 'formume' ) } { sayGroup( rule.when ) }.
			</p>
			<button type="button" className="fmu-btn sm ghost" onClick={ () => put( null ) }><Icon name="trash" />{ __( 'Remove this rule', 'formume' ) }</button>
		</>
	);
}
