import apiFetch from '@wordpress/api-fetch';

const base = '/formume/v1';

// Thin wrappers over the Formume REST routes (WordPress adds the REST nonce for logged-in users).
export const api = {
	forms: ( trash = false ) => apiFetch( { path: `${ base }/forms${ trash ? '?trash=1' : '' }` } ),
	form: ( id ) => apiFetch( { path: `${ base }/forms/${ id }` } ),
	create: ( title, config ) => apiFetch( { path: `${ base }/forms`, method: 'POST', data: { title, config } } ),
	save: ( id, revision, data ) => apiFetch( { path: `${ base }/forms/${ id }`, method: 'PATCH', data: { revision, ...data } } ),
	publish: ( id, revision ) => apiFetch( { path: `${ base }/forms/${ id }/publish`, method: 'POST', data: { revision } } ),
	unpublish: ( id ) => apiFetch( { path: `${ base }/forms/${ id }/unpublish`, method: 'POST' } ),
	restore: ( id ) => apiFetch( { path: `${ base }/forms/${ id }/restore`, method: 'POST' } ),
	trash: ( id, force = false ) => apiFetch( { path: `${ base }/forms/${ id }${ force ? '?force=1' : '' }`, method: 'DELETE' } ),
	render: ( title, config ) => apiFetch( { path: `${ base }/render`, method: 'POST', data: { title, config } } ),

	// Entries inbox.
	entries: ( q ) => apiFetch( { path: `${ base }/entries?${ new URLSearchParams( q ) }` } ),
	entry: ( id ) => apiFetch( { path: `${ base }/entries/${ id }` } ),
	updateEntry: ( id, data ) => apiFetch( { path: `${ base }/entries/${ id }`, method: 'PATCH', data } ),
	trashEntry: ( id, force = false ) => apiFetch( { path: `${ base }/entries/${ id }${ force ? '?force=1' : '' }`, method: 'DELETE' } ),
	bulk: ( ids, action ) => apiFetch( { path: `${ base }/entries/bulk`, method: 'POST', data: { ids, action } } ),
	addNote: ( id, note ) => apiFetch( { path: `${ base }/entries/${ id }/notes`, method: 'POST', data: { note } } ),
	deleteNote: ( id ) => apiFetch( { path: `${ base }/notes/${ id }`, method: 'DELETE' } ),

	// Settings and the delivery log.
	settings: () => apiFetch( { path: `${ base }/settings` } ),
	saveSettings: ( data ) => apiFetch( { path: `${ base }/settings`, method: 'PATCH', data } ),
	testEmail: ( to ) => apiFetch( { path: `${ base }/settings/test-email`, method: 'POST', data: { to } } ),
	clearLog: ( which ) => apiFetch( { path: `${ base }/mail-log/clear`, method: 'POST', data: { which } } ),
	webhookTest: ( url ) => apiFetch( { path: `${ base }/webhook-test`, method: 'POST', data: { url } } ),
	mailLog: ( status ) => apiFetch( { path: `${ base }/mail-log?status=${ status }` } ),
	insights: ( form, days ) => apiFetch( { path: `${ base }/insights?form=${ form }&days=${ days }` } ),

	// Templates, wizard, form files, importers, marketing lists.
	templates: () => apiFetch( { path: `${ base }/templates` } ),
	useTemplate: ( id ) => apiFetch( { path: `${ base }/templates/${ id }/use`, method: 'POST' } ),
	wizard: ( data ) => apiFetch( { path: `${ base }/wizard`, method: 'POST', data } ),
	exportForm: ( id ) => apiFetch( { path: `${ base }/forms/${ id }/export` } ),
	importFile: ( file ) => apiFetch( { path: `${ base }/forms/import`, method: 'POST', data: { file } } ),
	importSources: () => apiFetch( { path: `${ base }/import/sources` } ),
	importRun: ( source, ids, entries = false ) => apiFetch( { path: `${ base }/import/run`, method: 'POST', data: { source, ids, entries } } ),
	marketingLists: ( provider ) => apiFetch( { path: `${ base }/marketing/lists?provider=${ provider }` } ),
	designSite: () => apiFetch( { path: `${ base }/design/site` } ),
	resend: ( id ) => apiFetch( { path: `${ base }/mail-log/${ id }/resend`, method: 'POST' } ),
};
