/**
 * Per-device station state in localStorage: whether this PC is the station, the paper width of
 * its printer and which acknowledgements still have to reach the server. Storage can be unavailable (private
 * window, blocked site data); the station then works without remembering anything.
 */
const ACTIVE_KEY = 'print-station.active';
const ACKS_KEY = 'print-station.pending-acks';
const PAPER_KEY = 'print-station.paper-width';

export type PendingAck = { id: number; token: string };

/** Roll width in millimetres; the paper belongs to the printer plugged into this PC. */
export type PaperWidth = 58 | 80;

export const PAPER_WIDTHS: PaperWidth[] = [58, 80];

function read(key: string): string | null {
    try {
        return window.localStorage.getItem(key);
    } catch {
        return null;
    }
}

function write(key: string, value: string | null): void {
    try {
        if (value === null) {
            window.localStorage.removeItem(key);
        } else {
            window.localStorage.setItem(key, value);
        }
    } catch {
        // Nothing to remember without storage.
    }
}

export function isStationActive(): boolean {
    return read(ACTIVE_KEY) === '1';
}

export function setStationActive(active: boolean): void {
    write(ACTIVE_KEY, active ? '1' : null);
}

/** 80 mm unless this PC chose otherwise: it was the only width before the setting existed. */
export function paperWidth(): PaperWidth {
    return read(PAPER_KEY) === '58' ? 58 : 80;
}

export function setPaperWidth(width: PaperWidth): void {
    write(PAPER_KEY, width === 80 ? null : String(width));
}

export function pendingAcks(): PendingAck[] {
    try {
        const parsed: unknown = JSON.parse(read(ACKS_KEY) ?? '[]');

        return Array.isArray(parsed)
            ? parsed.filter(
                  (item): item is PendingAck =>
                      typeof item?.id === 'number' &&
                      typeof item?.token === 'string',
              )
            : [];
    } catch {
        return [];
    }
}

export function savePendingAcks(acks: PendingAck[]): void {
    write(ACKS_KEY, acks.length ? JSON.stringify(acks) : null);
}
