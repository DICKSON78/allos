export default function AlertError({
    errors,
    title = 'Something went wrong.',
}: {
    errors: string[];
    title?: string;
}) {
    return (
        <div
            role="alert"
            className="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700"
        >
            <p className="font-semibold">{title}</p>
            <ul className="mt-1 list-inside list-disc">
                {Array.from(new Set(errors)).map((error) => (
                    <li key={error}>{error}</li>
                ))}
            </ul>
        </div>
    );
}
