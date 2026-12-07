// Add-ons (Formume Pro) register here before the admin app starts. Their script is a dependency of the admin
// script (PHP filter formume_admin_script_deps) and does:
//   ( window.formumeExtensions = window.formumeExtensions || [] ).push( {
//     fields: { nps: { kind: 'number', label: 'NPS', make: () => ( {…} ), Preview, Settings } },
//     formPanels: [ { id: 'followup', title: 'Follow-up email', Component } ],
//   } );
// Preview gets { f }, Settings gets { field, set, config, fid }, a form panel gets { config, setOpt, setPro }.
// settingsSections: [ { id, label, icon, Component } ] add a section to Formume → Settings (it saves itself).
// exportFormats: [ { value, label } ] (served by the PHP action formume_export_format); entryActions: [ { label, icon, href( entry ) } ] in an entry's More menu.
const list = Array.isArray( window.formumeExtensions ) ? window.formumeExtensions : [];

export const EXT = { fields: {}, formPanels: [], settingsSections: [], exportFormats: [], entryActions: [] };
list.forEach( ( e ) => {
	if ( e && typeof e === 'object' ) {
		Object.assign( EXT.fields, e.fields || {} );
		EXT.formPanels.push( ...( Array.isArray( e.formPanels ) ? e.formPanels : [] ) );
		EXT.settingsSections.push( ...( Array.isArray( e.settingsSections ) ? e.settingsSections : [] ) );
		EXT.exportFormats.push( ...( Array.isArray( e.exportFormats ) ? e.exportFormats : [] ) );
		EXT.entryActions.push( ...( Array.isArray( e.entryActions ) ? e.entryActions : [] ) );
	}
} );
