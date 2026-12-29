import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Calendar, FileSpreadsheet, FileText, Printer } from 'lucide-react';
import { amountInWords, formatAmount } from '@/lib/formatCurrency';
import { formatReceiptNumber } from '@/lib/formatReceipt';
import { useInstitute } from '@/hooks/useInstitute';
import { bdDateLabel, bdToday } from '@/utils/datetime';

interface VoucherRow {
    id: number;
    receipt_number: string;
    payment_date: string;
    payment_date_label: string;
    student_name: string;
    admission_number: string;
    class_name: string;
    section_name: string;
    roll_number: string;
    session_name: string;
    fee_items: string;
    amount: number;
    discount: number;
    paid_amount: number;
    payment_method: string;
    collector_name: string;
}

interface VoucherTotals {
    total_receipts: number;
    total_amount: number;
    total_discount: number;
    total_paid: number;
}

interface VoucherFilters {
    mode: 'today' | 'range';
    date_from: string;
    date_to: string;
    class_id: string;
    academic_year_id: string;
}

interface SchoolClass {
    id: number;
    name: string;
}

interface AcademicYear {
    id: number;
    name: string;
    is_current: boolean;
}

interface Props {
    rows: VoucherRow[];
    totals: VoucherTotals;
    filters: VoucherFilters;
    classes: SchoolClass[];
    academicYears: AcademicYear[];
}

export default function Voucher({ rows, totals, filters, classes, academicYears }: Props) {
    const institute = useInstitute();
    const { auth } = usePage<any>().props;

    const [mode, setMode] = useState<'today' | 'range'>(filters.mode || 'today');
    const [dateFrom, setDateFrom] = useState(filters.date_from || bdToday());
    const [dateTo, setDateTo] = useState(filters.date_to || bdToday());
    const [classId, setClassId] = useState(filters.class_id || 'all');
    const [academicYearId, setAcademicYearId] = useState(filters.academic_year_id || 'all');

    useEffect(() => {
        setMode(filters.mode || 'today');
        setDateFrom(filters.date_from || bdToday());
        setDateTo(filters.date_to || bdToday());
        setClassId(filters.class_id || 'all');
        setAcademicYearId(filters.academic_year_id || 'all');
    }, [filters]);

    useEffect(() => {
        const params = new URLSearchParams(window.location.search);
        if (params.get('autoprint') === '1') {
            const timer = setTimeout(() => {
                window.print();
            }, 400);
            return () => clearTimeout(timer);
        }
    }, []);

    const applyFilter = (
        nextMode: 'today' | 'range',
        nextFrom: string,
        nextTo: string,
        nextClass: string,
        nextYear: string
    ) => {
        const params: Record<string, string> = { mode: nextMode };
        if (nextMode === 'today') {
            const today = bdToday();
            params.date_from = today;
            params.date_to = today;
        } else {
            params.date_from = nextFrom || bdToday();
            params.date_to = nextTo || nextFrom || bdToday();
        }
        if (nextClass !== 'all') params.class_id = nextClass;
        if (nextYear !== 'all') params.academic_year_id = nextYear;

        router.get('/fee-collections/voucher', params, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const handleTodayClick = () => {
        const today = bdToday();
        setMode('today');
        setDateFrom(today);
        setDateTo(today);
        applyFilter('today', today, today, classId, academicYearId);
    };

    const handleFilterSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        applyFilter(mode, dateFrom, dateTo, classId, academicYearId);
    };

    const exportUrl = useMemo(() => {
        const params = new URLSearchParams();
        params.set('mode', mode);
        params.set('date_from', mode === 'today' ? bdToday() : dateFrom);
        params.set('date_to', mode === 'today' ? bdToday() : dateTo);
        if (classId !== 'all') params.set('class_id', classId);
        if (academicYearId !== 'all') params.set('academic_year_id', academicYearId);
        return `/fee-collections/voucher/export?${params.toString()}`;
    }, [mode, dateFrom, dateTo, classId, academicYearId]);

    // Group rows by payment_date for clean date-wise presentation
    const dateGroups = useMemo(() => {
        const groups: Array<{
            date: string;
            dateLabel: string;
            items: VoucherRow[];
            amount: number;
            discount: number;
            paid: number;
        }> = [];
        const map = new Map<string, (typeof groups)[number]>();

        for (const row of rows) {
            const key = row.payment_date || 'unknown';
            let grp = map.get(key);
            if (!grp) {
                grp = {
                    date: key,
                    dateLabel: row.payment_date_label,
                    items: [],
                    amount: 0,
                    discount: 0,
                    paid: 0,
                };
                map.set(key, grp);
                groups.push(grp);
            }
            grp.items.push(row);
            grp.amount += row.amount;
            grp.discount += row.discount;
            grp.paid += row.paid_amount;
        }
        return groups;
    }, [rows]);

    const hasMultipleDates = dateGroups.length > 1;
    const isSingleDay = filters.date_from === filters.date_to;

    const periodText = isSingleDay
        ? bdDateLabel(filters.date_from, 'en-GB', { day: '2-digit', month: 'short', year: 'numeric' })
        : `${bdDateLabel(filters.date_from, 'en-GB', { day: '2-digit', month: 'short', year: 'numeric' })} to ${bdDateLabel(filters.date_to, 'en-GB', { day: '2-digit', month: 'short', year: 'numeric' })}`;

    const selectedClassName =
        classId === 'all' ? 'All Classes' : classes.find((c) => String(c.id) === classId)?.name || 'All Classes';
    const selectedSessionName =
        academicYearId === 'all'
            ? 'All Sessions'
            : academicYears.find((y) => String(y.id) === academicYearId)?.name || 'All Sessions';

    const printedOn = bdDateLabel(bdToday(), 'en-GB', { day: '2-digit', month: 'short', year: 'numeric' });

    let runningSl = 0;

    return (
        <div className="min-h-screen bg-neutral-200 py-6 px-4 print:bg-white print:p-0 print:min-h-0">
            <Head title={`Fee Collection Voucher (${periodText}) - ${institute.name}`} />

            <style>{`
                @media print {
                    @page {
                        size: A4 portrait;
                        margin: 12mm 12mm 14mm 12mm;
                    }
                    html, body {
                        background: #ffffff !important;
                        color: #000000 !important;
                        margin: 0 !important;
                        padding: 0 !important;
                        -webkit-print-color-adjust: exact !important;
                        print-color-adjust: exact !important;
                    }
                    .no-print {
                        display: none !important;
                    }
                    .voucher-page {
                        width: 100% !important;
                        max-width: 100% !important;
                        min-height: 0 !important;
                        margin: 0 !important;
                        padding: 0 !important;
                        box-shadow: none !important;
                        border: none !important;
                    }
                    .voucher-table {
                        page-break-inside: auto;
                    }
                    .voucher-table tr {
                        page-break-inside: avoid;
                        page-break-after: auto;
                    }
                    .voucher-table thead {
                        display: table-header-group;
                    }
                    .signature-block {
                        page-break-inside: avoid;
                    }
                }
            `}</style>

            {/* Non-printable Action & Filter Toolbar */}
            <div className="no-print max-w-[210mm] mx-auto mb-4 bg-white border border-neutral-300 rounded-lg shadow-sm p-3.5 space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-neutral-200 pb-2.5">
                    <div className="flex items-center gap-2.5">
                        <Link
                            href="/fee-collections"
                            className="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-semibold rounded border border-neutral-300 text-neutral-700 hover:bg-neutral-100 transition"
                        >
                            <ArrowLeft className="w-3.5 h-3.5" />
                            Back to Register
                        </Link>
                        <div>
                            <h1 className="text-sm font-bold text-neutral-900">Fee Collection Voucher</h1>
                            <p className="text-[11px] text-neutral-500">
                                Black &amp; White A4 Portrait Word-Style Document
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            onClick={() => window.print()}
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold rounded bg-neutral-900 hover:bg-black text-white transition cursor-pointer"
                        >
                            <Printer className="w-3.5 h-3.5" />
                            Print
                        </button>
                        <button
                            type="button"
                            onClick={() => window.print()}
                            title="Opens print dialog — choose 'Save as PDF' as destination"
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold rounded border border-neutral-800 bg-white hover:bg-neutral-100 text-neutral-900 transition cursor-pointer"
                        >
                            <FileText className="w-3.5 h-3.5" />
                            Save PDF
                        </button>
                        <a
                            href={exportUrl}
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold rounded border border-emerald-700 bg-emerald-50 hover:bg-emerald-100 text-emerald-900 transition"
                        >
                            <FileSpreadsheet className="w-3.5 h-3.5" />
                            Excel (CSV)
                        </a>
                    </div>
                </div>

                {/* Date & Filter Controls */}
                <form onSubmit={handleFilterSubmit} className="flex flex-wrap items-end gap-2.5">
                    <div className="flex items-center rounded border border-neutral-300 overflow-hidden">
                        <button
                            type="button"
                            onClick={handleTodayClick}
                            className={`px-3 py-1.5 text-xs font-semibold cursor-pointer transition ${
                                mode === 'today'
                                    ? 'bg-neutral-900 text-white'
                                    : 'bg-white text-neutral-700 hover:bg-neutral-100'
                            }`}
                        >
                            Today
                        </button>
                        <button
                            type="button"
                            onClick={() => setMode('range')}
                            className={`px-3 py-1.5 text-xs font-semibold cursor-pointer transition border-l border-neutral-300 ${
                                mode === 'range'
                                    ? 'bg-neutral-900 text-white'
                                    : 'bg-white text-neutral-700 hover:bg-neutral-100'
                            }`}
                        >
                            Date Range
                        </button>
                    </div>

                    {mode === 'range' && (
                        <>
                            <div>
                                <label className="block text-[10px] font-semibold text-neutral-600 uppercase mb-0.5">
                                    From Date
                                </label>
                                <input
                                    type="date"
                                    value={dateFrom}
                                    onChange={(e) => setDateFrom(e.target.value)}
                                    className="h-8 px-2 text-xs border border-neutral-300 rounded focus:outline-none focus:border-neutral-700"
                                />
                            </div>
                            <div>
                                <label className="block text-[10px] font-semibold text-neutral-600 uppercase mb-0.5">
                                    To Date
                                </label>
                                <input
                                    type="date"
                                    value={dateTo}
                                    onChange={(e) => setDateTo(e.target.value)}
                                    className="h-8 px-2 text-xs border border-neutral-300 rounded focus:outline-none focus:border-neutral-700"
                                />
                            </div>
                        </>
                    )}

                    <div>
                        <label className="block text-[10px] font-semibold text-neutral-600 uppercase mb-0.5">
                            Class
                        </label>
                        <select
                            value={classId}
                            onChange={(e) => setClassId(e.target.value)}
                            className="h-8 px-2 text-xs border border-neutral-300 rounded bg-white focus:outline-none focus:border-neutral-700"
                        >
                            <option value="all">All Classes</option>
                            {classes.map((c) => (
                                <option key={c.id} value={String(c.id)}>
                                    {c.name}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label className="block text-[10px] font-semibold text-neutral-600 uppercase mb-0.5">
                            Session
                        </label>
                        <select
                            value={academicYearId}
                            onChange={(e) => setAcademicYearId(e.target.value)}
                            className="h-8 px-2 text-xs border border-neutral-300 rounded bg-white focus:outline-none focus:border-neutral-700"
                        >
                            <option value="all">All Sessions</option>
                            {academicYears.map((y) => (
                                <option key={y.id} value={String(y.id)}>
                                    {y.name}
                                </option>
                            ))}
                        </select>
                    </div>

                    <button
                        type="submit"
                        className="h-8 px-3.5 text-xs font-bold rounded bg-neutral-800 hover:bg-black text-white inline-flex items-center gap-1.5 cursor-pointer transition"
                    >
                        <Calendar className="w-3.5 h-3.5" />
                        Load Voucher
                    </button>
                </form>
            </div>

            {/* A4 Portrait Word-Style Black & White Voucher Sheet */}
            <div
                className="voucher-page max-w-[210mm] min-h-[297mm] mx-auto bg-white text-black shadow-md border border-neutral-300 px-[14mm] py-[12mm]"
                style={{ fontFamily: "'Times New Roman', Times, Georgia, serif" }}
            >
                {/* Institute Letterhead */}
                <div className="text-center border-b-2 border-black pb-2.5 mb-3">
                    <h1 className="text-[19px] font-bold uppercase tracking-wide text-black leading-tight">
                        {institute.name}
                    </h1>
                    {institute.address && (
                        <p className="text-[11px] text-black mt-0.5">{institute.address}</p>
                    )}
                    {(institute.phone || institute.email) && (
                        <p className="text-[10.5px] text-black mt-0.5">
                            {institute.phone ? `Phone: ${institute.phone}` : ''}
                            {institute.phone && institute.email ? '  |  ' : ''}
                            {institute.email ? `Email: ${institute.email}` : ''}
                        </p>
                    )}
                </div>

                {/* Document Title */}
                <div className="text-center mb-3">
                    <span className="inline-block border border-black px-5 py-1 text-[13px] font-bold uppercase tracking-widest text-black bg-neutral-100">
                        {isSingleDay ? 'Daily Fee Collection Voucher' : 'Fee Collection Voucher'}
                    </span>
                </div>

                {/* Voucher Metadata */}
                <div className="grid grid-cols-2 gap-x-4 text-[11px] border border-black px-3 py-2 mb-3">
                    <div className="space-y-0.5">
                        <div>
                            <span className="font-bold">Collection Date:</span> {periodText}
                        </div>
                        <div>
                            <span className="font-bold">Class:</span> {selectedClassName}
                        </div>
                        <div>
                            <span className="font-bold">Session:</span> {selectedSessionName}
                        </div>
                    </div>
                    <div className="space-y-0.5 text-right">
                        <div>
                            <span className="font-bold">Total Receipts:</span> {totals.total_receipts}
                        </div>
                        <div>
                            <span className="font-bold">Printed Date:</span> {printedOn}
                        </div>
                        <div>
                            <span className="font-bold">Prepared By:</span> {auth?.user?.name || 'Accounts'}
                        </div>
                    </div>
                </div>

                {/* Collection Table */}
                {rows.length === 0 ? (
                    <div className="border border-black py-12 text-center text-[12px] text-black">
                        No fee collections found for the selected date / filter criteria.
                    </div>
                ) : (
                    <table className="voucher-table w-full border-collapse text-[10px] leading-tight text-black">
                        <thead>
                            <tr className="bg-neutral-200">
                                <th className="border border-black px-1.5 py-1 text-center font-bold w-px whitespace-nowrap">
                                    SL
                                </th>
                                <th className="border border-black px-1.5 py-1 text-left font-bold w-px whitespace-nowrap">
                                    Date / Rcpt
                                </th>
                                <th className="border border-black px-1.5 py-1 text-left font-bold">
                                    Student Name
                                </th>
                                <th className="border border-black px-1.5 py-1 text-left font-bold w-px whitespace-nowrap">
                                    Class
                                </th>
                                <th className="border border-black px-1.5 py-1 text-center font-bold w-px whitespace-nowrap">
                                    Roll
                                </th>
                                <th className="border border-black px-1.5 py-1 text-center font-bold w-px whitespace-nowrap">
                                    Session
                                </th>
                                <th className="border border-black px-1.5 py-1 text-right font-bold w-px whitespace-nowrap">
                                    Amount
                                </th>
                                <th className="border border-black px-1.5 py-1 text-right font-bold w-px whitespace-nowrap">
                                    Discount
                                </th>
                                <th className="border border-black px-1.5 py-1 text-right font-bold w-px whitespace-nowrap">
                                    Paid Amount
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {dateGroups.map((group) => (
                                <React.Fragment key={group.date}>
                                    {hasMultipleDates && (
                                        <tr className="bg-neutral-100">
                                            <td
                                                colSpan={9}
                                                className="border border-black px-2 py-1 font-bold text-[10px]"
                                            >
                                                Date: {group.dateLabel} ({group.items.length}{' '}
                                                {group.items.length === 1 ? 'Receipt' : 'Receipts'})
                                            </td>
                                        </tr>
                                    )}

                                    {group.items.map((row) => {
                                        runningSl += 1;
                                        return (
                                            <tr key={row.id}>
                                                <td className="border border-black px-1.5 py-1 text-center align-middle w-px whitespace-nowrap">
                                                    {runningSl}
                                                </td>
                                                <td className="border border-black px-1.5 py-1 align-middle w-px whitespace-nowrap">
                                                    <span>{row.payment_date_label}</span>{' '}
                                                    <span className="text-[9.5px] font-mono">
                                                        {formatReceiptNumber(row.receipt_number)}
                                                    </span>
                                                </td>
                                                <td className="border border-black px-1.5 py-1 align-middle font-semibold">
                                                    {row.student_name}
                                                </td>
                                                <td className="border border-black px-1.5 py-1 align-middle w-px whitespace-nowrap">
                                                    {row.class_name}
                                                    {row.section_name ? ` (${row.section_name})` : ''}
                                                </td>
                                                <td className="border border-black px-1.5 py-1 text-center align-middle w-px whitespace-nowrap">
                                                    {row.roll_number || '—'}
                                                </td>
                                                <td className="border border-black px-1.5 py-1 text-center align-middle w-px whitespace-nowrap">
                                                    {row.session_name}
                                                </td>
                                                <td className="border border-black px-1.5 py-1 text-right align-middle tabular-nums w-px whitespace-nowrap">
                                                    {formatAmount(row.amount)}
                                                </td>
                                                <td className="border border-black px-1.5 py-1 text-right align-middle tabular-nums w-px whitespace-nowrap">
                                                    {row.discount > 0 ? formatAmount(row.discount) : '0'}
                                                </td>
                                                <td className="border border-black px-1.5 py-1 text-right align-middle font-bold tabular-nums w-px whitespace-nowrap">
                                                    {formatAmount(row.paid_amount)}
                                                </td>
                                            </tr>
                                        );
                                    })}

                                    {hasMultipleDates && (
                                        <tr className="bg-neutral-50 font-bold">
                                            <td
                                                colSpan={6}
                                                className="border border-black px-2 py-1 text-right text-[10px]"
                                            >
                                                Sub-Total ({group.dateLabel}):
                                            </td>
                                            <td className="border border-black px-1.5 py-1 text-right tabular-nums">
                                                {formatAmount(group.amount)}
                                            </td>
                                            <td className="border border-black px-1.5 py-1 text-right tabular-nums">
                                                {formatAmount(group.discount)}
                                            </td>
                                            <td className="border border-black px-1.5 py-1 text-right tabular-nums">
                                                {formatAmount(group.paid)}
                                            </td>
                                        </tr>
                                    )}
                                </React.Fragment>
                            ))}
                        </tbody>
                        <tfoot>
                            <tr className="bg-neutral-200 font-bold text-[11px]">
                                <td colSpan={6} className="border border-black px-2 py-1.5 text-right uppercase">
                                    Grand Total ({totals.total_receipts}{' '}
                                    {totals.total_receipts === 1 ? 'Receipt' : 'Receipts'}):
                                </td>
                                <td className="border border-black px-1.5 py-1.5 text-right tabular-nums">
                                    {formatAmount(totals.total_amount)}
                                </td>
                                <td className="border border-black px-1.5 py-1.5 text-right tabular-nums">
                                    {formatAmount(totals.total_discount)}
                                </td>
                                <td className="border border-black px-1.5 py-1.5 text-right tabular-nums">
                                    {formatAmount(totals.total_paid)}
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                )}

                {/* Amount in Words & Summary */}
                <div className="mt-3 border border-black px-3 py-2 text-[11px]">
                    <span className="font-bold">Paid Amount in Words:</span> {amountInWords(totals.total_paid)}
                </div>

                {/* Signature Footer */}
                <div className="signature-block grid grid-cols-3 gap-8 mt-14 pt-2 text-center text-[11px] text-black">
                    <div>
                        <div className="border-t border-black pt-1 font-bold">Prepared By</div>
                    </div>
                    <div>
                        <div className="border-t border-black pt-1 font-bold">Accounts Officer</div>
                    </div>
                    <div>
                        <div className="border-t border-black pt-1 font-bold">Principal / Head of Institution</div>
                    </div>
                </div>
            </div>
        </div>
    );
}
