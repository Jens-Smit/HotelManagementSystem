/**
 * Formatierungs- und Datums-Helfer.
 */

export function addDaysStr(daysFromToday) {
    const d = new Date();
    d.setHours(0, 0, 0, 0);
    d.setDate(d.getDate() + daysFromToday);
    return d.toISOString().split('T')[0];
}

export function formatDateDE(dateStr) {
    if (!dateStr) return '';
    const [y, m, d] = dateStr.split('-');
    return `${d}.${m}.${y}`;
}

export function calcNights(checkIn, checkOut) {
    const d1 = new Date(`${checkIn}T00:00:00`);
    const d2 = new Date(`${checkOut}T00:00:00`);
    return Math.round((d2 - d1) / (1000 * 60 * 60 * 24));
}

export function formatPrice(num) {
    return Number(num).toLocaleString('de-DE', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
}

/**
 * Escaped HTML für interpolierte, benutzergesteuerte Inhalte.
 */
export function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}
