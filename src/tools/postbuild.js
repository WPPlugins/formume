/**
 * After `wp-scripts build`:
 * 1. adds the direct-access guard to index.asset.php and silence stubs to built folders (Plugin Check);
 * 2. copies the admin fonts (brand/) into the plugin, with their licences;
 * 3. copies the readable source of every built file into formume/src (WordPress.org rule).
 */
const fs = require( 'fs' );
const path = require( 'path' );

const root = path.join( __dirname, '..' );
const plugin = path.join( root, 'formume' );
const stub = '<?php // Silence is golden.\n';

const asset = path.join( plugin, 'assets', 'admin', 'index.asset.php' );
if ( ! fs.existsSync( asset ) ) {
	console.error( 'Build output missing: ' + asset );
	process.exit( 1 );
}
let a = fs.readFileSync( asset, 'utf8' );
if ( ! a.includes( "defined( 'ABSPATH' )" ) ) {
	a = a.replace( '<?php', "<?php\ndefined( 'ABSPATH' ) || exit;\n" );
	fs.writeFileSync( asset, a );
}
fs.writeFileSync( path.join( plugin, 'assets', 'admin', 'index.php' ), stub );

// The copy of this source inside the plugin has no fonts folder: the rebuilt files are ready, nothing else to copy.
if ( ! fs.existsSync( path.join( root, 'brand', 'fonts' ) ) ) {
	console.log( 'Built: formume/assets/admin' );
	process.exit( 0 );
}

// Fonts: brand/fonts.css points at fonts/<file>; in the plugin the css sits next to the files.
const fontsOut = path.join( plugin, 'assets', 'fonts' );
fs.rmSync( fontsOut, { recursive: true, force: true } );
fs.cpSync( path.join( root, 'brand', 'fonts' ), fontsOut, { recursive: true } );
fs.writeFileSync( path.join( fontsOut, 'fonts.css' ), fs.readFileSync( path.join( root, 'brand', 'fonts.css' ), 'utf8' ).replace( /url\(fonts\//g, 'url(' ) );
fs.writeFileSync( path.join( fontsOut, 'index.php' ), stub );
fs.writeFileSync( path.join( plugin, 'assets', 'index.php' ), stub );

// Readable source.
const srcOut = path.join( plugin, 'src' );
fs.rmSync( srcOut, { recursive: true, force: true } );
const copy = ( from, to ) => fs.cpSync( path.join( root, from ), path.join( srcOut, to || from ), { recursive: true } );
copy( 'admin-src' );
copy( 'brand/tokens.css' );
copy( 'field-icons/icons.js' );
copy( 'tools/gen-icons.js' );
copy( 'tools/postbuild.js' );
// Only what a rebuild needs, with the exact tool version used, so the result is the same.
const pkg = require( path.join( root, 'package.json' ) );
fs.writeFileSync(
	path.join( srcOut, 'package.json' ),
	JSON.stringify(
		{
			name: pkg.name,
			private: true,
			description: 'Readable source of the Formume admin app (assets/admin). Rebuild: npm install, then npm run build.',
			scripts: { build: pkg.scripts.build },
			devDependencies: { '@wordpress/scripts': require( '@wordpress/scripts/package.json' ).version },
		},
		null,
		2
	) + '\n'
);
for ( const dir of [ '', 'admin-src', 'brand', 'field-icons', 'tools' ] ) {
	fs.writeFileSync( path.join( srcOut, dir, 'index.php' ), stub );
}
// Right-to-left copy of the visitor stylesheet (WordPress loads it for RTL languages).
const rtlcss = require( 'rtlcss' );
const formCss = path.join( plugin, 'assets/form/form.css' );
fs.writeFileSync( path.join( plugin, 'assets/form/form-rtl.css' ), rtlcss.process( fs.readFileSync( formCss, 'utf8' ) ) );

console.log( 'postbuild: guard, fonts, src/, form-rtl done' );
