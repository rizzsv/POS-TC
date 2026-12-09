/**
 * Aritmetika desimal berbasis BigInt/string untuk preview uang & kuantitas POS.
 *
 * Seluruh operasi menghindari JavaScript floating-point (`Number()` / `parseFloat()`).
 * Hasil di sini HANYA untuk preview UI — angka resmi tetap dihitung backend.
 */

const MONEY_SCALE = 4;
const QTY_SCALE = 6;
const TEN = 10n;

function pow10(exp: number): bigint {
    let result = 1n;
    for (let i = 0; i < exp; i++) {
        result *= TEN;
    }
    return result;
}

/**
 * Mengurai string desimal (mendukung tanda minus & koma/titik desimal) ke BigInt berskala tetap.
 * Mengembalikan `null` jika format tidak valid atau kosong.
 */
export function parseDecimalToScaled(raw: string, scale: number): bigint | null {
    const cleaned = raw.trim().replace(',', '.');
    if (cleaned === '' || !/^-?\d+(?:\.\d+)?$/.test(cleaned)) {
        return null;
    }

    const negative = cleaned.startsWith('-');
    const unsigned = negative ? cleaned.slice(1) : cleaned;
    const [intPart = '0', fracPart = ''] = unsigned.split('.');

    const paddedFrac = fracPart.padEnd(scale + 1, '0');
    const keptFrac = paddedFrac.slice(0, scale);
    const roundUp = (paddedFrac[scale] ?? '0') >= '5';

    let scaled = BigInt(intPart) * pow10(scale) + (scale > 0 ? BigInt(keptFrac) : 0n);
    if (roundUp) {
        scaled += 1n;
    }

    return negative && scaled !== 0n ? -scaled : scaled;
}

export function parseMoney(raw: string): bigint {
    return parseDecimalToScaled(raw, MONEY_SCALE) ?? 0n;
}

export function parseQty(raw: string): bigint {
    return parseDecimalToScaled(raw, QTY_SCALE) ?? 0n;
}

/**
 * Mengalikan dua nilai desimal string (`a` pada skala `scaleA`, `b` pada skala `scaleB`)
 * dan membulatkan hasilnya ke `outScale` dengan aturan HALF_UP.
 */
export function multiplyDecimals(a: string, b: string, outScale: number): bigint {
    const cleanA = a.trim().replace(',', '.');
    const cleanB = b.trim().replace(',', '.');
    if (!/^-?\d+(?:\.\d+)?$/.test(cleanA) || !/^-?\d+(?:\.\d+)?$/.test(cleanB)) {
        return 0n;
    }

    const neg = (cleanA.startsWith('-') ? 1 : 0) ^ (cleanB.startsWith('-') ? 1 : 0);
    const [intA = '0', fracA = ''] = cleanA.replace('-', '').split('.');
    const [intB = '0', fracB = ''] = cleanB.replace('-', '').split('.');

    const combinedScale = fracA.length + fracB.length;
    const rawProduct = BigInt(intA + fracA) * BigInt(intB + fracB);

    let scaled: bigint;
    if (combinedScale === outScale) {
        scaled = rawProduct;
    } else if (combinedScale < outScale) {
        scaled = rawProduct * pow10(outScale - combinedScale);
    } else {
        const diff = combinedScale - outScale;
        const divisor = pow10(diff);
        const quotient = rawProduct / divisor;
        const remainder = rawProduct % divisor;
        scaled = remainder * 2n >= divisor ? quotient + 1n : quotient;
    }

    return neg === 1 && scaled !== 0n ? -scaled : scaled;
}

export function formatScaled(value: bigint, scale: number, maxFraction: number): string {
    const negative = value < 0n;
    const abs = negative ? -value : value;
    const factor = pow10(scale);
    const intPart = (abs / factor).toString();
    const fracPart = scale > 0 ? (abs % factor).toString().padStart(scale, '0') : '';

    const grouped = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const trimmed = fracPart.replace(/0+$/, '').slice(0, maxFraction);
    const body = trimmed.length > 0 ? `${grouped},${trimmed}` : grouped;

    return negative ? `-${body}` : body;
}

export function formatMoneyScaled(value: bigint): string {
    return formatScaled(value, MONEY_SCALE, 4);
}

export function formatQtyScaled(value: bigint): string {
    return formatScaled(value, QTY_SCALE, 6);
}

export function formatMoneyPlain(value: bigint): string {
    const negative = value < 0n;
    const abs = negative ? -value : value;
    const factor = pow10(MONEY_SCALE);
    const intPart = (abs / factor).toString();
    const fracPart = (abs % factor).toString().padStart(MONEY_SCALE, '0').replace(/0+$/, '');
    const body = fracPart.length > 0 ? `${intPart}.${fracPart}` : intPart;

    return negative ? `-${body}` : body;
}

export function formatDecimalString(value: string, maxFraction: number): string {
    const trimmedInput = value.trim();
    if (!/^-?\d+(?:\.\d+)?$/.test(trimmedInput)) {
        return value;
    }

    const negative = trimmedInput.startsWith('-');
    const unsigned = negative ? trimmedInput.slice(1) : trimmedInput;
    const [rawInteger = '0', rawFraction = ''] = unsigned.split('.');
    const normalizedInteger = rawInteger.replace(/^0+(?=\d)/, '');
    const grouped = normalizedInteger.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const trimmed = rawFraction.replace(/0+$/, '').slice(0, maxFraction);
    const body = trimmed.length > 0 ? `${grouped},${trimmed}` : grouped;

    return negative ? `-${body}` : body;
}

export const DECIMAL_SCALES = {
    MONEY: MONEY_SCALE,
    QTY: QTY_SCALE,
} as const;

/**
 * Mengurai teks input Rupiah Indonesia (pemisah ribuan `.`, pemisah desimal `,`)
 * menjadi string numerik mentah siap kirim ke backend (`10000000`, `1500000.5`, atau `''`).
 */
export function parseMoneyInput(displayValue: string): string {
    const noThousands = displayValue.replace(/\./g, '').replace(/[^\d,]/g, '');
    if (noThousands === '') {
        return '';
    }

    const commaIndex = noThousands.indexOf(',');
    if (commaIndex === -1) {
        const normalizedInt = noThousands.replace(/^0+(?=\d)/, '');
        return normalizedInt;
    }

    const rawInt = noThousands.slice(0, commaIndex).replace(/^0+(?=\d)/, '') || '0';
    const rawFrac = noThousands.slice(commaIndex + 1).replace(/,/g, '').slice(0, MONEY_SCALE);

    return `${rawInt}.${rawFrac}`;
}

/**
 * Memformat string numerik mentah (`10000000`, `1500000.5`, `1500.`) menjadi
 * tampilan input Rupiah Indonesia (`10.000.000`, `1.500.000,5`, `1.500,`).
 */
export function formatMoneyInput(rawValue: string): string {
    if (rawValue === '') {
        return '';
    }

    const dotIndex = rawValue.indexOf('.');
    const intPart = dotIndex === -1 ? rawValue : rawValue.slice(0, dotIndex);
    const groupedInt = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    if (dotIndex === -1) {
        return groupedInt;
    }

    const fracPart = rawValue.slice(dotIndex + 1).slice(0, MONEY_SCALE);
    return `${groupedInt},${fracPart}`;
}

/**
 * Menghitung posisi kursor baru setelah format pemisah ribuan diterapkan,
 * berdasarkan jumlah karakter numerik signifikan (`0-9` dan `,`) sebelum kursor.
 */
export function caretPositionAfterMoneyFormat(
    typedValue: string,
    typedCaret: number,
    formattedValue: string,
): number {
    let significantBeforeCaret = 0;
    for (let i = 0; i < Math.min(typedCaret, typedValue.length); i++) {
        const ch = typedValue[i] ?? '';
        if ((ch >= '0' && ch <= '9') || ch === ',') {
            significantBeforeCaret++;
        }
    }

    if (significantBeforeCaret === 0) {
        return 0;
    }

    let seen = 0;
    for (let i = 0; i < formattedValue.length; i++) {
        const ch = formattedValue[i] ?? '';
        if ((ch >= '0' && ch <= '9') || ch === ',') {
            seen++;
            if (seen === significantBeforeCaret) {
                return i + 1;
            }
        }
    }

    return formattedValue.length;
}
