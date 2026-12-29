/**
 * Format money: show decimals only when needed (e.g. 1350 vs 1350.05).
 */
export function formatAmount(amount: number | string | null | undefined): string {
    const num = Number(amount);
    if (!Number.isFinite(num)) {
        return '0';
    }

    const rounded = Math.round(num * 100) / 100;
    const hasFraction = Math.abs(rounded % 1) > 0.0001;

    return new Intl.NumberFormat('en-IN', {
        minimumFractionDigits: hasFraction ? 2 : 0,
        maximumFractionDigits: 2,
    }).format(rounded);
}

/** Alias for formatAmount */
export const formatCurrency = formatAmount;

const ONES = [
    '', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine',
    'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen',
    'Seventeen', 'Eighteen', 'Nineteen',
];
const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

function twoDigitsToWords(n: number): string {
    if (n < 20) return ONES[n];
    return TENS[Math.floor(n / 10)] + (n % 10 ? ' ' + ONES[n % 10] : '');
}

function threeDigitsToWords(n: number): string {
    const hundred = Math.floor(n / 100);
    const rest = n % 100;
    const parts: string[] = [];
    if (hundred > 0) parts.push(`${ONES[hundred]} Hundred`);
    if (rest > 0) parts.push(twoDigitsToWords(rest));
    return parts.join(' ');
}

function integerToIndianWords(num: number): string {
    if (num === 0) return 'Zero';
    const parts: string[] = [];
    const crore = Math.floor(num / 10000000);
    num %= 10000000;
    const lakh = Math.floor(num / 100000);
    num %= 100000;
    const thousand = Math.floor(num / 1000);
    const remainder = num % 1000;

    if (crore > 0) parts.push(`${integerToIndianWords(crore)} Crore`);
    if (lakh > 0) parts.push(`${twoDigitsToWords(lakh)} Lakh`);
    if (thousand > 0) parts.push(`${twoDigitsToWords(thousand)} Thousand`);
    if (remainder > 0) parts.push(threeDigitsToWords(remainder));

    return parts.join(' ');
}

/**
 * Convert numeric amount to Taka words (Indian numbering system: Lakh / Crore).
 */
export function amountInWords(amount: number | string | null | undefined): string {
    const num = Number(amount);
    if (!Number.isFinite(num) || num < 0) return 'Zero Taka Only';

    const rounded = Math.round(num * 100) / 100;
    const taka = Math.floor(rounded);
    const paisa = Math.round((rounded - taka) * 100);

    const takaWords = `${integerToIndianWords(taka)} Taka`;
    if (paisa > 0) {
        return `${takaWords} and ${twoDigitsToWords(paisa)} Paisa Only`;
    }
    return `${takaWords} Only`;
}
