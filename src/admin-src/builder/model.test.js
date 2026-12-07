import { autoOrder, moveField, makeField, pruneRules, KIND } from './model';
import { FIELD_TYPES } from '../icons.generated';

const steps = [ { id: 's_1' }, { id: 's_2' } ];
const f = ( id, type, step = 's_1', extra = {} ) => ( { id, type, step, cols: 12, ...extra } );

describe( 'autoOrder', () => {
	it( 'pairs short fields and keeps long ones full width', () => {
		const out = autoOrder( [ f( 'a', 'text' ), f( 'b', 'textarea' ), f( 'c', 'email' ) ], steps );
		expect( out.map( ( x ) => [ x.id, x.cols ] ) ).toEqual( [ [ 'a', 6 ], [ 'c', 6 ], [ 'b', 12 ] ] );
	} );
	it( 'never moves fields across steps or past a heading', () => {
		const out = autoOrder( [ f( 'a', 'text' ), f( 'h', 'heading' ), f( 'b', 'text' ), f( 'c', 'text', 's_2' ) ], steps );
		expect( out.map( ( x ) => [ x.id, x.cols ] ) ).toEqual( [ [ 'a', 12 ], [ 'h', 12 ], [ 'b', 12 ], [ 'c', 12 ] ] );
	} );
	it( 'keeps the chosen order when nothing needs pairing', () => {
		const out = autoOrder( [ f( 'a', 'radio' ), f( 'b', 'text' ), f( 'c', 'phone' ), f( 'd', 'consent' ) ], steps );
		expect( out.map( ( x ) => x.id ) ).toEqual( [ 'a', 'b', 'c', 'd' ] );
		expect( out.find( ( x ) => x.id === 'b' ).cols ).toBe( 6 );
	} );
	it( 'is stable: running it twice changes nothing', () => {
		const once = autoOrder( [ f( 'a', 'text' ), f( 'b', 'textarea' ), f( 'c', 'email' ), f( 'd', 'date' ) ], steps );
		expect( autoOrder( once, steps ) ).toEqual( once );
	} );
} );

describe( 'moveField', () => {
	it( 'moves before another field and into another step', () => {
		const list = [ f( 'a', 'text' ), f( 'b', 'text' ), f( 'c', 'text', 's_2' ) ];
		expect( moveField( list, 'b', 's_1', 'a' ).map( ( x ) => x.id ) ).toEqual( [ 'b', 'a', 'c' ] );
		const moved = moveField( list, 'a', 's_2', null );
		expect( moved.map( ( x ) => x.id ) ).toEqual( [ 'b', 'c', 'a' ] );
		expect( moved[ 2 ].step ).toBe( 's_2' );
	} );
} );

describe( 'pruneRules', () => {
	it( 'drops conditions on deleted fields, then empty groups and rules, and rules on deleted targets', () => {
		const rules = [
			{ id: 'r_1', target: { kind: 'field', id: 'b' }, action: 'show', when: { match: 'all', items: [ { field: 'a', op: 'is', value: 'x' }, { match: 'any', items: [ { field: 'gone', op: 'empty' } ] } ] } },
			{ id: 'r_2', target: { kind: 'field', id: 'gone' }, action: 'show', when: { match: 'all', items: [ { field: 'a', op: 'empty' } ] } },
			{ id: 'r_3', target: { kind: 'submit', id: '' }, action: 'hide', when: { match: 'all', items: [ { field: 'gone', op: 'empty' } ] } },
		];
		const out = pruneRules( rules, [ 'a', 'b' ], [ 's_1' ] );
		expect( out.map( ( r ) => r.id ) ).toEqual( [ 'r_1' ] );
		expect( out[ 0 ].when.items ).toEqual( [ { field: 'a', op: 'is', value: 'x' } ] );
	} );
} );

describe( 'field types', () => {
	it( 'every approved free icon has a builder type and back', () => {
		const free = FIELD_TYPES.filter( ( t ) => t.tier === 'free' && t.id !== 'step' ).map( ( t ) => t.id ).sort();
		expect( Object.keys( KIND ).sort() ).toEqual( free );
	} );
	it( 'new fields get unique ids and options where needed', () => {
		const a = makeField( 'radio', 'Need', 's_1', [] );
		const b = makeField( 'radio', 'Need', 's_1', [ a.id ] );
		expect( a.id ).not.toBe( b.id );
		expect( a.options ).toHaveLength( 3 );
		expect( makeField( 'email', 'Email', 's_1', [] ).cols ).toBe( 6 );
	} );
} );

describe( 'design + accessibility', () => {
	const { contrast, textOn, a11yIssues } = require( './model' );
	it( 'computes WCAG contrast and picks readable button text', () => {
		expect( contrast( '#000000', '#ffffff' ) ).toBe( 21 );
		expect( contrast( '#4f46e5', '#ffffff' ) ).toBeGreaterThan( 4.5 );
		expect( textOn( '#4f46e5' ) ).toBe( '#ffffff' );
		expect( textOn( '#fde047' ) ).toBe( '#0b1020' );
	} );
	it( 'flags missing labels, placeholder-as-label, thin choices, image alt, pale accent', () => {
		const cfg = {
			design: { accent: '#fef08a' },
			fields: [
				{ id: 'f_a', type: 'text', label: '', placeholder: 'Your name' },
				{ id: 'f_b', type: 'email', label: 'Email', placeholder: 'email' },
				{ id: 'f_c', type: 'radio', label: 'Pick', options: [ { value: 'x', label: 'X' } ] },
				{ id: 'f_d', type: 'imagechoice', label: 'Style', options: [ { value: 'a', label: '' }, { value: 'b', label: 'B' } ] },
				{ id: 'f_e', type: 'heading', label: '' },
				{ id: 'f_f', type: 'hidden', label: '' },
			],
		};
		expect( a11yIssues( cfg ).map( ( i ) => i.field + ':' + i.key ) ).toEqual( [ 'f_a:placeholder', 'f_b:same', 'f_c:choices', 'f_d:alt', ':accent' ] );
	} );
} );
