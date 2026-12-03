const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

const timeZone = 'Asia/Dhaka';
const isoDay = /^\d{4}-\d{2}-\d{2}$/;
const dateFormatter = new Intl.DateTimeFormat('en-CA', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit' });
const hourFormatter = new Intl.DateTimeFormat('en-GB', { timeZone, hour: '2-digit', hourCycle: 'h23' });

export function bdToday(now = new Date()): string {
    const parts = Object.fromEntries(dateFormatter.formatToParts(now).map(({ type, value }) => [type, value]));
    return `${parts.year}-${parts.month}-${parts.day}`;
}

export function bdHour(now = new Date()): number {
    return Number(hourFormatter.format(now));
}

// Calendar arithmetic uses UTC fields so a device's offset or daylight-saving rules cannot change the day.
export function calendarDate(year: number, month: number, day: number): string {
    return new Date(Date.UTC(year, month - 1, day)).toISOString().slice(0, 10);
}

export function calendarParts(value = bdToday()) {
    const [year, month, day] = value.split('-').map(Number);
    return { year, month, day };
}

export function addCalendarDays(value: string, days: number): string {
    const { year, month, day } = calendarParts(value);
    return calendarDate(year, month, day + days);
}

export function addCalendarMonths(value: string, months: number): string {
    const { year, month, day } = calendarParts(value);
    return calendarDate(year, month + months, day);
}

export function calendarDaysBetween(from: string, to: string): number {
    return (Date.parse(to) - Date.parse(from)) / 86_400_000;
}

export function parseDisplayDate(value?: string | null): Date | null {
    if (!value) return null;
    let text = value.trim();
    const numeric = text.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
    if (numeric) text = `${numeric[3]}-${numeric[2]}-${numeric[1]}`;
    const named = text.match(/^(?:[A-Za-z]+,\s*)?(\d{1,2})\s+([A-Za-z]{3,9}),?\s+(\d{4})$/);
    if (named) {
        const month = MONTHS.findIndex((name) => named[2].toLowerCase().startsWith(name.toLowerCase()));
        if (month < 0) return null;
        text = calendarDate(Number(named[3]), month + 1, Number(named[1]));
    }
    if (isoDay.test(text)) {
        text += 'T00:00:00Z';
    } else if (/^[A-Za-z]{3,9} \d{1,2}, \d{4}$/.test(text)) {
        text += ' GMT';
    }
    const date = new Date(text);
    return Number.isNaN(date.getTime()) ? null : date;
}

// SQL dates and unzoned wall times already contain Bangladesh calendar fields.
// Anchor those fields in UTC for formatting. Only timestamps with an offset need conversion.
function displayValue(value: string | Date) {
    if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?$/.test(value)) {
        return { date: new Date(value.replace(' ', 'T') + 'Z'), zone: 'UTC' };
    }
    // Some portal responses include an English month and a preformatted local clock.
    if (typeof value === 'string' && /^\d{1,2} [A-Za-z]+,? \d{4},? \d{1,2}:\d{2} [AP]M$/i.test(value)) {
        return { date: new Date(value.replaceAll(',', '') + ' GMT'), zone: 'UTC' };
    }
    const date = typeof value === 'string' ? parseDisplayDate(value) : value;
    return { date, zone: timeZone };
}

export function bdDateInput(value?: string | null): string {
    if (!value) return '';
    if (isoDay.test(value)) return value;
    const { date, zone } = displayValue(value);
    if (!date || Number.isNaN(date.getTime())) return '';
    return zone === 'UTC' ? date.toISOString().slice(0, 10) : bdToday(date);
}

export function bdDateLabel(value: string | Date | null | undefined, locale = 'en-GB', options?: Intl.DateTimeFormatOptions): string {
    if (!value) return '—';
    const { date, zone } = displayValue(value);
    return date?.toLocaleDateString(locale, { ...options, timeZone: zone }) ?? String(value);
}

export function bdTimeLabel(value: string | Date, locale = 'en-GB', options?: Intl.DateTimeFormatOptions): string {
    const { date, zone } = displayValue(value);
    return date?.toLocaleTimeString(locale, { ...options, timeZone: zone }) ?? String(value);
}

export function bdDateTimeLabel(value: string | Date, locale = 'en-GB', options?: Intl.DateTimeFormatOptions): string {
    const { date, zone } = displayValue(value);
    return date?.toLocaleString(locale, { ...options, timeZone: zone }) ?? String(value);
}

export function formatWhen(value?: string | null): string {
    return value ? bdDateLabel(value, 'en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '—';
}

export function dateBadge(value?: string | null): { month: string; day: string } {
    const day = bdDateInput(value);
    if (!day) return { month: '—', day: '—' };
    const parts = calendarParts(day);
    return { month: MONTHS[parts.month - 1], day: String(parts.day) };
}

export function formatClock(value?: string | null): string {
    if (!value) {
        return '—';
    }
    if (/am|pm/i.test(value)) {
        return value;
    }
    if (/^\d{4}-\d{2}-\d{2}[ T]/.test(value)) {
        return bdTimeLabel(value, 'en-US', { hour: 'numeric', minute: '2-digit' });
    }
    const match = value.match(/(\d{1,2}):(\d{2})/);
    if (!match) {
        return value;
    }
    const hours = Number(match[1]);
    const minutes = match[2];
    const suffix = hours >= 12 ? 'PM' : 'AM';
    const hour12 = hours % 12 || 12;
    return `${hour12}:${minutes} ${suffix}`;
}

export function formatTimeRange(start?: string | null, end?: string | null): string {
    const startLabel = formatClock(start);
    const endLabel = formatClock(end);
    if (startLabel === '—' && endLabel === '—') {
        return '—';
    }
    if (endLabel === '—') {
        return startLabel;
    }
    if (startLabel === '—') {
        return endLabel;
    }
    return `${startLabel} - ${endLabel}`;
}

/**
 * Format a date in Bangladeshi standard readable format (e.g. '10 Nov, 2026' or '10/11/2026').
 */
export function formatBdDate(value?: string | null, style: 'short' | 'medium' | 'long' = 'medium'): string {
    if (!value) return '—';
    const date = bdDateInput(value);
    if (!date) return value;
    if (style === 'short') return bdDateLabel(date, 'en-GB');
    if (style === 'long') return bdDateLabel(date, 'en-GB', { day: 'numeric', month: 'long', year: 'numeric' });
    const { year, month, day } = calendarParts(date);
    return `${day} ${MONTHS[month - 1]}, ${year}`;
}

/**
 * Format a date range in Bangladeshi format.
 * E.g., '10 Nov, 2026' (single day) or '10 Nov, 2026 - 12 Nov, 2026'
 */
export function formatBdDateRange(start?: string | null, end?: string | null, style: 'short' | 'medium' = 'medium'): string {
    if (!start && !end) return '—';
    const s = formatBdDate(start, style);
    if (!end || start === end) return s;
    const e = formatBdDate(end, style);
    if (s === e) return s;
    return `${s} - ${e}`;
}

/**
 * Format days count cleanly without awkward decimals.
 * E.g. 1.0 -> '1 day', 2.0 -> '2 days', 0.5 -> '0.5 day', 1.5 -> '1.5 days'
 */
export function formatDays(days: number | string | null | undefined): string {
    if (days === null || days === undefined || days === '') return '0 days';
    const num = typeof days === 'number' ? days : parseFloat(String(days));
    if (Number.isNaN(num)) return `${days} days`;

    const val = Number.isInteger(num) ? String(num) : String(parseFloat(num.toFixed(1)));
    return `${val} ${num === 1 ? 'day' : 'days'}`;
}

/**
 * Format days as a clean number without trailing decimal zeros (e.g. 1.0 -> '1', 12.0 -> '12', 0.5 -> '0.5')
 */
export function formatDaysCount(days: number | string | null | undefined): string {
    if (days === null || days === undefined || days === '') return '0';
    const num = typeof days === 'number' ? days : parseFloat(String(days));
    if (Number.isNaN(num)) return String(days);

    return Number.isInteger(num) ? String(num) : String(parseFloat(num.toFixed(1)));
}

