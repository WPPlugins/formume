/**
 * The browser's smart-rule evaluator (assets/form/form.js) against the same fixtures the PHP self-checks use.
 */
const fixtures = require( '../formume/test/fixtures/rules.json' );
require( '../formume/assets/form/form.js' );

const sorted = ( a ) => [ ...a ].sort();

describe( 'smart rules in the browser match the server', () => {
	const spec = { rules: fixtures.rules, steps: fixtures.steps, fields: fixtures.fields };
	fixtures.cases.forEach( ( c ) => {
		it( c.name, () => {
			const h = window.formume.rules.hidden( spec, c.values );
			expect( sorted( h.fields ) ).toEqual( sorted( c.hidden ) );
			expect( sorted( h.steps ) ).toEqual( sorted( c.hiddenSteps ) );
			expect( h.submit ).toBe( c.submitHidden );
		} );
	} );
} );
