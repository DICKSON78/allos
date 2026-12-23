/** Small JSON client for the chat, which updates without a page visit. */
export async function api<T>(
    url: string,
    method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE' = 'GET',
    body?: FormData | Record<string, unknown>,
): Promise<T> {
    const token = document.cookie
        .split('; ')
        .find((c) => c.startsWith('XSRF-TOKEN='))
        ?.split('=')[1];
    const isForm = body instanceof FormData;
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}),
            ...(body && !isForm ? { 'Content-Type': 'application/json' } : {}),
        },
        // Lets a last request finish while the page is closing.
        keepalive: method !== 'GET' && !isForm,
        body: isForm ? body : body ? JSON.stringify(body) : undefined,
    });

    if (!response.ok) {
        const data = (await response.json().catch(() => null)) as {
            message?: string;
        } | null;

        throw new Error(
            data?.message || `The request failed (${response.status}).`,
        );
    }

    return (await response.json()) as T;
}
