import { FIELD_ICONS, UI_ICONS } from './icons.generated';

// Approved duotone icons (A1 + A2). `s` = outline, `a` = gradient accent (see admin.css). The markup is our own static data.
export function Icon( { name, field = false, size } ) {
	const icon = ( field ? FIELD_ICONS : UI_ICONS )[ name ];
	if ( ! icon ) {
		return null;
	}
	return (
		<svg
			className="fi"
			viewBox="0 0 24 24"
			aria-hidden="true"
			focusable="false"
			style={ size ? { width: size, height: size } : undefined }
			dangerouslySetInnerHTML={ { __html: `<g class="a">${ icon.a }</g><g class="s">${ icon.s }</g>` } }
		/>
	);
}

// Brand mark (logo symbol). The gradient lives in the app's shared <defs>.
export function Mark() {
	return (
		<svg width="30" height="30" viewBox="0 0 64 64" aria-hidden="true" focusable="false">
			<rect width="64" height="64" rx="16" fill="#0f172a" />
			<g transform="translate(8.6 7.9) scale(.72)">
				<rect x="8" y="8" width="48" height="12" rx="6" fill="url(#fmu-grad)" />
				<rect x="8" y="26" width="34" height="12" rx="6" fill="url(#fmu-grad)" opacity=".8" />
				<rect x="8" y="44" width="16" height="12" rx="6" fill="url(#fmu-grad)" opacity=".6" />
				<circle cx="46" cy="48" r="11" fill="#06b6d4" />
				<path d="M40.5 48.5l4 4 7.5-8.5" fill="none" stroke="#fff" strokeWidth="3.6" strokeLinecap="round" strokeLinejoin="round" />
			</g>
		</svg>
	);
}
