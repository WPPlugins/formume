/**
 * Formume form block (editor). Plain script on WordPress's own packages, no build step.
 * The page stores only the form's slug and the popup text; the server draws the form (so editing a form updates
 * every page that shows it).
 */
( function ( wp ) {
	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var __ = wp.i18n.__;
	var c = wp.components;
	var InspectorControls = ( wp.blockEditor || wp.editor ).InspectorControls;
	var useBlockProps = ( wp.blockEditor || wp.editor ).useBlockProps;
	var ServerSideRender = wp.serverSideRender;

	function Edit( props ) {
		var a = props.attributes;
		var set = props.setAttributes;
		var state = useState( null );
		var forms = state[ 0 ];
		var setForms = state[ 1 ];
		useEffect( function () {
			wp.apiFetch( { path: '/formume/v1/forms' } ).then( function ( list ) {
				setForms( list );
			}, function () {
				setForms( false );
			} );
		}, [] );

		var options = [ { value: '', label: __( 'Choose a form', 'formume' ) } ].concat( ( forms || [] ).map( function ( f ) {
			return { value: f.slug, label: f.title + ( f.status === 'published' ? '' : ' (' + __( 'draft', 'formume' ) + ')' ) };
		} ) );
		var picker = forms === false
			? el( c.TextControl, { label: __( 'Form slug', 'formume' ), value: a.formId, onChange: function ( v ) { set( { formId: v } ); } } )
			: el( c.SelectControl, { label: __( 'Form', 'formume' ), value: a.formId, options: options, onChange: function ( v ) { set( { formId: v } ); } } );

		var side = el( InspectorControls, null,
			el( c.PanelBody, { title: __( 'Form', 'formume' ) },
				picker,
				el( c.TextControl, {
					label: __( 'Open in a popup with this button', 'formume' ),
					help: __( 'Leave empty to show the form on the page. Type "link" for no button: any link to #formume-popup-<slug> opens it.', 'formume' ),
					value: a.popup,
					onChange: function ( v ) { set( { popup: v } ); },
				} )
			)
		);

		var body;
		if ( ! a.formId ) {
			body = el( c.Placeholder, { icon: 'feedback', label: __( 'Formume form', 'formume' ), instructions: __( 'Pick a form to show here.', 'formume' ) },
				forms === null ? el( c.Spinner ) : picker );
		} else {
			body = el( ServerSideRender, { block: 'formume/form', attributes: a, httpMethod: 'POST' } );
		}
		return el( 'div', useBlockProps(), side, body );
	}

	wp.blocks.registerBlockType( 'formume/form', {
		edit: Edit,
		save: function () {
			return null;
		},
	} );
}( window.wp ) );
