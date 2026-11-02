import { formatMoney } from '@/lib/format';
import type { PaperWidth } from './storage';
import type {
    BillLine,
    BillPayload,
    KitchenTicketPayload,
    PrintJob,
} from './types';

function escape(value: string | number | null | undefined): string {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#39;');
}

function shortDate(date: string): string {
    const [, month, day] = date.split('-');

    return `${day}/${month}`;
}

/**
 * Thermal rolls: 80 mm prints about 72 mm and 58 mm about 48 mm, so the narrow roll gets smaller
 * type; the 58 mm layout keeps 4 mm spare because its driver clipped the last digit at 48 mm.
 * Black only, no images: thermal printers print text best.
 */
const LAYOUTS: Record<PaperWidth, Record<string, string>> = {
    80: {
        printable: '72mm',
        base: '12pt',
        h1: '22pt',
        meta: '11pt',
        banner: '15pt',
        qtyWidth: '14mm',
        qty: '20pt',
        item: '16pt',
        note: '13pt',
        bill: '11pt',
        small: '10pt',
        total: '16pt',
    },
    58: {
        printable: '44mm',
        base: '10pt',
        h1: '16pt',
        meta: '9pt',
        banner: '12pt',
        qtyWidth: '10mm',
        qty: '15pt',
        item: '12pt',
        note: '11pt',
        bill: '9pt',
        small: '8pt',
        total: '13pt',
    },
};

function styles(paper: PaperWidth): string {
    const size = LAYOUTS[paper];

    return `
@page { size: ${paper}mm auto; margin: 0; }
* { box-sizing: border-box; }
html, body { margin: 0; padding: 0; background: #fff; color: #000; }
body { width: ${size.printable}; padding: 2mm 1mm 6mm; font-family: Arial, Helvetica, sans-serif; font-size: ${size.base}; line-height: 1.25; overflow-wrap: anywhere; }
h1 { margin: 0 0 1mm; font-size: ${size.h1}; text-align: center; text-transform: uppercase; }
.meta { text-align: center; font-size: ${size.meta}; }
.banner { margin: 2mm 0; padding: 1mm; border: 2px solid #000; text-align: center; font-size: ${size.banner}; font-weight: 700; }
.rule { border-top: 2px dashed #000; margin: 2mm 0; }
table { width: 100%; border-collapse: collapse; }
td { vertical-align: top; padding: 1mm 0; }
.qty { width: ${size.qtyWidth}; font-size: ${size.qty}; font-weight: 700; }
.item { font-size: ${size.item}; font-weight: 700; }
.note { font-size: ${size.note}; font-weight: 700; }
.bill td { font-size: ${size.bill}; }
.price { font-size: ${size.small}; }
.right { text-align: right; white-space: nowrap; }
.total td { font-size: ${size.total}; font-weight: 700; }
.contact { font-size: ${size.bill}; font-weight: 700; }
.line td { padding-bottom: 0; }
.part td { padding: 0 0 0 2mm; font-size: ${size.small}; }
.legend { margin-top: 3mm; text-align: center; font-size: ${size.small}; }
`;
}

function document(title: string, body: string, paper: PaperWidth): string {
    return `<!doctype html><html lang="es"><head><meta charset="utf-8"><title>${escape(title)}</title><style>${styles(paper)}</style></head><body>${body}</body></html>`;
}

export function kitchenTicketHtml(
    ticket: KitchenTicketPayload,
    paper: PaperWidth,
): string {
    const meta = [
        `${shortDate(ticket.date)} ${ticket.time}`,
        ticket.waiter ? `Mozo: ${ticket.waiter}` : null,
    ].filter(Boolean);
    const details = [
        ticket.customer ? `Cliente: ${ticket.customer}` : null,
        ticket.schedule
            ? `${ticket.delivery_date ? `${shortDate(ticket.delivery_date)} ` : ''}${ticket.schedule}`
            : null,
    ].filter(Boolean);

    return document(
        `${ticket.title} ${ticket.order}`,
        `<h1>${escape(ticket.title)}</h1>
<div class="meta">${escape(ticket.order)}${ticket.round ? ` · Ronda ${escape(ticket.round)}` : ''}</div>
<div class="meta">${meta.map(escape).join(' · ')}</div>
${ticket.added_by ? `<div class="meta">Agregado por ${escape(ticket.added_by)}</div>` : ''}
${details.length ? `<div class="meta">${details.map(escape).join(' · ')}</div>` : ''}
${ticket.void ? '<div class="banner">ANULACIÓN — NO PREPARAR</div>' : ''}
${ticket.condition ? `<div class="banner">${escape(ticket.condition)}</div>` : ''}
<div class="rule"></div>
<table>${ticket.lines
            .map(
                (line) =>
                    `<tr><td class="qty">${ticket.void ? '−' : ''}${escape(line.quantity)}</td><td class="item">${escape(line.name)}</td></tr>`,
            )
            .join('')}</table>
<div class="rule"></div>
${ticket.note ? `<div class="note">Nota: ${escape(ticket.note)}</div>` : ''}`,
        paper,
    );
}

/**
 * "12 Salteña  $ 18.000": units, name and line total. A combined dozen prints its packs and each
 * flavor below it, without repeating the price.
 */
function billLine(line: BillLine): string {
    const total = `<td class="right">${escape(formatMoney(line.total))}</td>`;

    if (line.parts?.length) {
        const packs = line.packs && line.packs > 1 ? `${line.packs} × ` : '';

        return `<tr class="line"><td>${escape(`${packs}${line.name}`)}</td>${total}</tr>${line.parts
            .map(
                (part) =>
                    `<tr class="part"><td colspan="2">- ${escape(`${part.quantity} ${part.name}`)}</td></tr>`,
            )
            .join('')}`;
    }

    // Jobs stored before `parts` existed name a combined dozen's flavors in `detail`.
    const legacyParts =
        line.parts === undefined && line.detail?.includes(',')
            ? `<tr class="part"><td colspan="2">${escape(line.detail)}</td></tr>`
            : '';

    return `<tr><td>${escape(`${line.quantity} ${line.name}`)}</td>${total}</tr>${legacyParts}`;
}

export function billHtml(
    bill: BillPayload,
    restaurant: string,
    paper: PaperWidth,
): string {
    const rows = bill.lines.map(billLine).join('');
    const extra = [
        bill.discount > 0 ? ['Descuento', -bill.discount] : null,
        bill.shipping ? ['Envío', bill.shipping] : null,
        bill.rounding !== 0 ? ['Redondeo', bill.rounding] : null,
    ].filter((row): row is [string, number] => row !== null);
    const contact = [
        bill.customer ? `Cliente: ${bill.customer}` : null,
        bill.phone ? `Tel: ${bill.phone}` : null,
        bill.address ? `Dirección: ${bill.address}` : null,
        bill.schedule
            ? `Entrega: ${bill.delivery_date ? `${shortDate(bill.delivery_date)} ` : ''}${bill.schedule}`
            : null,
    ].filter((line): line is string => line !== null);

    return document(
        `Cuenta ${bill.title}`,
        `<h1>${escape(restaurant)}</h1>
<div class="meta">${escape(bill.title)} · ${escape(bill.order)}</div>
<div class="meta">${escape(`${shortDate(bill.date)} ${bill.time}`)}${bill.waiter ? ` · Mozo: ${escape(bill.waiter)}` : ''}</div>
${contact.length ? `<div class="rule"></div>${contact.map((line) => `<div class="contact">${escape(line)}</div>`).join('')}` : ''}
<div class="rule"></div>
<table class="bill">${rows}</table>
<div class="rule"></div>
${
    extra.length
        ? `<table class="bill">
<tr><td>Subtotal</td><td class="right">${escape(formatMoney(bill.subtotal))}</td></tr>
${extra.map(([label, value]) => `<tr><td>${escape(label)}</td><td class="right">${escape(formatMoney(value))}</td></tr>`).join('')}
</table>`
        : ''
}
<table class="total"><tr><td>TOTAL</td><td class="right">${escape(formatMoney(bill.total))}</td></tr></table>
${bill.payment && bill.payment !== 'A COBRAR' ? `<div class="meta">${escape(bill.payment)}</div>` : ''}
${bill.note ? `<div class="note">Nota: ${escape(bill.note)}</div>` : ''}
<div class="legend">${escape(bill.legend)}</div>`,
        paper,
    );
}

export function jobHtml(
    job: PrintJob,
    restaurant: string,
    paper: PaperWidth,
): string {
    return job.kind === 'bill'
        ? billHtml(job.payload, restaurant, paper)
        : kitchenTicketHtml(job.payload, paper);
}

export function testTicketHtml(now: Date, paper: PaperWidth): string {
    return document(
        'Prueba',
        `<h1>Prueba</h1><div class="meta">${escape(now.toLocaleString('es-AR'))}</div><div class="meta">Papel de ${paper} mm</div><div class="rule"></div>
<table><tr><td class="qty">12</td><td class="item">Empanadas de prueba</td></tr></table><div class="rule"></div>
<div class="note">Si ves este texto completo, sin cortes a los costados, la impresora está lista.</div>`,
        paper,
    );
}
