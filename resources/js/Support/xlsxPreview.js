// Pratinjau XLSX di browser (FilePreview → XlsxPreview): workbook dibaca ExcelJS lalu diubah jadi data tabel biasa
// yang dirender Vue (teks selalu di-escape — berkas peserta tidak tepercaya). Yang ditampilkan: isi sel, hasil rumus
// yang tersimpan, sel gabungan, tebal/miring, warna huruf & isian, perataan, lebar kolom. Grafik, gambar, border
// rinci dan warna tema tidak ikut. Sheet tersembunyi dilewati; sheet besar dipotong (MAX_ROWS × MAX_COLS).

export const MAX_ROWS = 1000;
export const MAX_COLS = 60;

const DEFAULT_WIDTH = 8.43;   // lebar kolom bawaan Excel (karakter)

/** "AB12" → { row: 12, col: 28 } */
function decodeAddress(address) {
    const m = /^([A-Z]+)(\d+)$/.exec(String(address).replace(/\$/g, '').toUpperCase());
    if (!m) return null;
    const col = [...m[1]].reduce((n, ch) => n * 26 + (ch.charCodeAt(0) - 64), 0);
    return { row: Number(m[2]), col };
}

/** Warna ARGB ExcelJS ("FFDCE6F0" / "00DCE6F0" — alpha diabaikan, openpyxl menulis 00) → "#DCE6F0" */
function color(c) {
    const argb = c && c.argb;
    return typeof argb === 'string' && /^[0-9A-F]{8}$/i.test(argb) ? `#${argb.slice(2)}` : null;
}

function decimalsOf(numFmt) {
    const section = String(numFmt || '').split(';')[0];
    const m = /\.([0#]+)/.exec(section);
    return m ? m[1].length : null;
}

function formatNumber(v, numFmt) {
    const fmt = String(numFmt || '');
    const decimals = decimalsOf(fmt);
    if (fmt.includes('%')) {
        return (v * 100).toLocaleString('id-ID', { minimumFractionDigits: decimals ?? 0, maximumFractionDigits: decimals ?? 2 }) + '%';
    }
    if (decimals !== null) {
        return v.toLocaleString('id-ID', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
    }
    // General: buang galat floating point (0.1 + 0.2), tanpa pemisah ribuan untuk bilangan bulat kecil seperti tahun
    const clean = Number(v.toPrecision(12));
    return clean.toLocaleString('id-ID', { maximumFractionDigits: 10, useGrouping: Math.abs(clean) >= 10000 });
}

function formatDate(d, numFmt) {
    if (isNaN(d)) return '';
    const withTime = /h|s/i.test(String(numFmt || '').replace(/"[^"]*"/g, ''));
    // ExcelJS membaca tanggal Excel sebagai UTC
    const opts = { timeZone: 'UTC', dateStyle: 'medium', ...(withTime ? { timeStyle: 'short' } : {}) };
    return d.toLocaleString('id-ID', opts);
}

/** Nilai sel ExcelJS → { text, number, formula } */
export function cellText(value, numFmt) {
    if (value === null || value === undefined) return { text: '' };
    if (typeof value === 'number') return { text: formatNumber(value, numFmt), number: true };
    if (typeof value === 'boolean') return { text: value ? 'TRUE' : 'FALSE' };
    if (value instanceof Date) return { text: formatDate(value, numFmt) };
    if (typeof value === 'string') return { text: value };
    if (Array.isArray(value.richText)) return { text: value.richText.map(r => r.text ?? '').join('') };
    if (value.error) return { text: String(value.error) };
    if ('formula' in value || 'sharedFormula' in value) {
        // Rumus tanpa hasil tersimpan (berkas dari aplikasi selain Excel) → tampilkan rumusnya
        if (value.result === undefined || value.result === null) {
            return value.formula ? { text: `=${value.formula}`, formula: true } : { text: '' };
        }
        return cellText(typeof value.result === 'object' && value.result.error ? value.result.error : value.result, numFmt);
    }
    if ('text' in value) return cellText(typeof value.text === 'object' ? value.text : String(value.text), numFmt);
    return { text: '' };
}

function cellStyle(cell, isNumber) {
    const style = {};
    const font = cell.font || {};
    if (font.bold) style.fontWeight = 600;
    if (font.italic) style.fontStyle = 'italic';
    if (font.underline) style.textDecoration = 'underline';
    const fg = color(font.color);
    if (fg) style.color = fg;

    const fill = cell.fill;
    if (fill && fill.type === 'pattern' && fill.pattern && fill.pattern !== 'none') {
        const bg = color(fill.fgColor);
        if (bg) style.backgroundColor = bg;
    }

    const align = cell.alignment || {};
    const horizontal = { left: 'left', center: 'center', centerContinuous: 'center', right: 'right', justify: 'justify', distributed: 'justify' }[align.horizontal];
    style.textAlign = horizontal || (isNumber ? 'right' : 'left');
    style.verticalAlign = { top: 'top', middle: 'middle', bottom: 'bottom' }[align.vertical] || 'bottom';
    style.whiteSpace = align.wrapText ? 'pre-wrap' : 'pre';

    return style;
}

function sheetData(ws) {
    // Sel gabungan: kiri-atas = master (colspan/rowspan), sisanya dilewati
    const masters = new Map();
    const covered = new Set();
    for (const range of (ws.model && ws.model.merges) || []) {
        const [a, b] = String(range).split(':').map(decodeAddress);
        if (!a || !b) continue;
        masters.set(`${a.row}:${a.col}`, { rowspan: b.row - a.row + 1, colspan: b.col - a.col + 1 });
        for (let r = a.row; r <= b.row; r++) {
            for (let c = a.col; c <= b.col; c++) {
                if (r !== a.row || c !== a.col) covered.add(`${r}:${c}`);
            }
        }
    }

    // Batas sheet = sel berisi terakhir (baris/kolom kosong di ujung tidak ditampilkan)
    let lastRow = 0;
    let lastCol = 0;
    ws.eachRow({ includeEmpty: false }, (row, r) => {
        row.eachCell({ includeEmpty: false }, (cell, c) => {
            const { text } = cellText(cell.value, cell.numFmt);
            if (text !== '' || masters.has(`${r}:${c}`)) {
                lastRow = Math.max(lastRow, r);
                lastCol = Math.max(lastCol, c);
            }
        });
    });

    const rowCount = Math.min(lastRow, MAX_ROWS);
    const colCount = Math.min(lastCol, MAX_COLS);

    const cols = [];
    for (let c = 1; c <= colCount; c++) {
        const col = ws.getColumn(c);
        cols.push(col.hidden ? 0 : Math.round((col.width || DEFAULT_WIDTH) * 7 + 5));
    }

    const rows = [];
    for (let r = 1; r <= rowCount; r++) {
        const row = ws.getRow(r);
        if (row.hidden) continue;
        const cells = [];
        for (let c = 1; c <= colCount; c++) {
            if (covered.has(`${r}:${c}`) || cols[c - 1] === 0) continue;
            const cell = row.getCell(c);
            const shown = cellText(cell.value, cell.numFmt);
            const span = masters.get(`${r}:${c}`) || { rowspan: 1, colspan: 1 };
            cells.push({
                key:     `${r}:${c}`,
                text:    shown.text,
                formula: !!shown.formula,
                rowspan: Math.min(span.rowspan, rowCount - r + 1),
                colspan: Math.min(span.colspan, colCount - c + 1),
                style:   cellStyle(cell, shown.number),
            });
        }
        // Seperti Excel: teks tanpa wrap boleh meluber ke sel kanan yang kosong, selain itu dipotong
        cells.forEach((cell, i) => {
            const next = cells[i + 1];
            cell.style.overflow = cell.style.whiteSpace === 'pre' && cell.text !== '' && cell.style.textAlign === 'left'
                && (!next || next.text === '') ? 'visible' : 'hidden';
        });
        rows.push({ r, cells });
    }

    return {
        name: ws.name,
        cols,
        colLetters: cols.map((_, i) => columnLetter(i + 1)),
        rows,
        truncated: lastRow > MAX_ROWS || lastCol > MAX_COLS,
        empty: rows.length === 0,
    };
}

export function columnLetter(n) {
    let s = '';
    while (n > 0) {
        const m = (n - 1) % 26;
        s = String.fromCharCode(65 + m) + s;
        n = Math.floor((n - 1) / 26);
    }
    return s;
}

/** ArrayBuffer/Blob XLSX → [{ name, cols, colLetters, rows, truncated, empty }] */
export async function readXlsx(data) {
    const ExcelJS = (await import('exceljs')).default;
    const buffer = data instanceof ArrayBuffer ? data : await data.arrayBuffer();
    const workbook = new ExcelJS.Workbook();
    await workbook.xlsx.load(buffer);

    const sheets = [];
    workbook.eachSheet(ws => {
        if (ws.state === 'hidden' || ws.state === 'veryHidden') return;
        sheets.push(sheetData(ws));
    });

    return sheets;
}
