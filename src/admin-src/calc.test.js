/**
 * Calculation formulas in the browser (assets/form/form.js) and the builder (model.js) against the fixtures
 * the PHP self-checks use for Fields\Calc.
 */
import { calc } from './builder/model';

const fixtures = require( '../formume/test/fixtures/calc.json' );
require( '../formume/assets/form/form.js' );

describe( 'calculation formulas match the server', () => {
	fixtures.cases.forEach( ( c ) => {
		it( c.name, () => {
			expect( window.formume.calc( c.formula, c.values ) ).toBe( c.expect );
			expect( calc( c.formula, c.values ) ).toBe( c.expect );
		} );
	} );
} );
