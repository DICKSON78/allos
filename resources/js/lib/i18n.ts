type Dictionary = Record<string, string>;

/**
 * English text is the key, as in Laravel's lang/*.json files. To translate the office,
 * fill in lang/sw.json and set APP_LOCALE=sw. Missing entries fall back to English.
 */
const files = import.meta.glob<Dictionary>('../../../lang/*.json', {
    eager: true,
    import: 'default',
});

const dictionary =
    files[`../../../lang/${document.documentElement.lang}.json`] ?? {};

export function t(
    text: string,
    values: Record<string, string | number> = {},
): string {
    return Object.entries(values).reduce(
        (out, [key, value]) => out.replaceAll(`:${key}`, String(value)),
        dictionary[text] ?? text,
    );
}

/** "in_progress" -> "In progress", translated. */
export function label(value: string): string {
    const text = value.replaceAll('_', ' ');

    return t(text.charAt(0).toUpperCase() + text.slice(1));
}
