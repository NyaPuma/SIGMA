/**
 * Pure payload builders for the operating calendar editor.
 *
 * The backend remains authoritative for overlap, timezone and effective-date
 * validation; these functions only shape the submitted snapshot.
 */

export const WEEKDAYS = [1, 2, 3, 4, 5, 6, 7];

/**
 * normal | overnight (ends next local day) | full-day (24 h) | empty
 */
export function shiftKind(start, end) {
    if (!start || !end) return 'empty';
    if (start === end) return 'full-day';

    return end < start ? 'overnight' : 'normal';
}

export function buildShifts(rows) {
    return rows
        .filter((row) => row && row.start_time && row.end_time)
        .map((row) => ({
            weekday: Number(row.weekday),
            start_time: row.start_time,
            end_time: row.end_time,
        }));
}

export function buildExceptions(rows) {
    return rows
        .filter((row) => row && row.date)
        .map((row) => ({
            date: row.date,
            is_closed: Boolean(row.is_closed),
            notes: row.notes ? String(row.notes) : null,
            intervals: row.is_closed
                ? []
                : (row.intervals || [])
                    .filter((interval) => interval.start_time && interval.end_time)
                    .map((interval) => ({ start_time: interval.start_time, end_time: interval.end_time })),
        }));
}

export function buildCalendarPayload({ name, description, timezone, effectiveFrom, shifts, exceptions }) {
    return {
        name: String(name || '').trim(),
        description: String(description || '').trim() || null,
        timezone,
        effective_from: effectiveFrom,
        shifts: buildShifts(shifts),
        exceptions: buildExceptions(exceptions),
    };
}

export function buildRevisionPayload({ timezone, effectiveFrom, shifts, exceptions }) {
    return {
        timezone,
        effective_from: effectiveFrom,
        shifts: buildShifts(shifts),
        exceptions: buildExceptions(exceptions),
    };
}
