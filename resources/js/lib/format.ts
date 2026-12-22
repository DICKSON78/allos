export function formatDate(value: string | null | undefined): string {
    if (!value) {
        return '–';
    }

    // Plain dates are parsed as local so they never shift by a day.
    const date = new Date(value.length === 10 ? `${value}T00:00` : value);

    return date.toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

export function formatTime(value: string | null | undefined): string {
    return value
        ? new Date(value).toLocaleTimeString('en-GB', {
              hour: '2-digit',
              minute: '2-digit',
          })
        : '–';
}

export function formatDateTime(value: string | null | undefined): string {
    return value ? `${formatDate(value)}, ${formatTime(value)}` : '–';
}

/** Mirrors App\Support\Money: whole shillings for TZS, cents for the rest. */
export function currencyDecimals(currency: string): number {
    return currency === 'TZS' ? 0 : 2;
}

export function formatMoney(amount: number, currency: string): string {
    const d = currencyDecimals(currency);

    return `${currency} ${(amount / 10 ** d).toLocaleString('en-US', {
        minimumFractionDigits: d,
        maximumFractionDigits: d,
    })}`;
}

/** "2026-11-01" or "2026-11" -> "November 2026" */
export function formatMonth(value: string): string {
    const [y, m] = value.split('-').map(Number);

    return new Date(y, m - 1).toLocaleDateString('en-GB', {
        month: 'long',
        year: 'numeric',
    });
}

/** Local date as YYYY-MM-DD, optionally shifted by days. */
export function isoDate(shift = 0): string {
    const d = new Date();
    d.setDate(d.getDate() + shift);

    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

/** Value for a datetime-local input. */
export function toLocalInput(value: string | null | undefined): string {
    if (!value) {
        return '';
    }

    const d = new Date(value);
    d.setMinutes(d.getMinutes() - d.getTimezoneOffset());

    return d.toISOString().slice(0, 16);
}

/** Minutes as hours and minutes: 95 -> "1:35" */
export function formatMinutes(minutes: number): string {
    return `${Math.floor(minutes / 60)}:${String(minutes % 60).padStart(2, '0')}`;
}
