import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Calendar, FileSpreadsheet, FileText, Printer } from 'lucide-react';
import { amountInWords, formatAmount } from '@/lib/formatCurrency';
import { useInstitute } from '@/hooks/useInstitute';
import { bdDateLabel, bdToday } from '@/utils/datetime';

interface TxnVoucherRow {
    id: number;
    transaction_number: string;
    transaction_date: string;
    transaction_date_label: string;
    type: string;
    type_label: string;
    category_name: string;
    account_name: string;
    description: string;
    payment_method: string;
    income_amount: number;
    expense_amount: number;
    transfer_amount: number;
    creator_name: string;
}

interface TxnVoucherTotals {
    total_count: number;
    total_income: number;
    total_expense: number;
    total_transfer: number;
    net_amount: number;
}

interface TxnVoucherFilters {
    mode: 'today' | 'range';
    date_from: string;
    date_to: string;
    type: string;
    account_id: string;
}

interface AccountOption {
    id: number;
    account_name: string;
}

interface Props {
    rows: TxnVoucherRow[];
    totals: TxnVoucherTotals;
    filters: TxnVoucherFilters;
    accounts: AccountOption[];
}

export default function VoucherReport({ rows, totals, filters, accounts }: Props) {
    const institute = useInstitute();
    const { auth } = usePage<any>().props;

    const [mode, setMode] = useState<'today' | 'range'>(filters.mode || 'today');
    const [dateFrom, setDateFrom] = useState(filters.date_from || bdToday());
    const [dateTo, setDateTo] = useState(filters.date_to || bdToday());
    const [type, setType] = useState(filters.type || 'all');
    const [accountId, setAccountId] = useState(filters.account_id || 'all');

    useEffect(() => {
        setMode(filters.mode || 'today');
        setDateFrom(filters.date_from || bdToday());
        setDateTo(filters.date_to || bdToday());
        setType(filters.type || 'all');
        setAccountId(filters.account_id || 'all');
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
        nextType: string,
        nextAccount: string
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
        if (nextType !== 'all') params.type = nextType;
        if (nextAccount !== 'all') params.account_id = nextAccount;

        router.get('/accounting/transactions/voucher-report', params, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const handleTodayClick = () => {
        const today = bdToday();
        setMode('today');
        setDateFrom(today);
        setDateTo(today);
        applyFilter('today', today, today, type, accountId);
    };

    const handleFilterSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        applyFilter(mode, dateFrom, dateTo, type, accountId);
    };

    const exportUrl = useMemo(() => {
        const params = new URLSearchParams();
        params.set('mode', mode);
        params.set('date_from', mode === 'today' ? bdToday() : dateFrom);
        params.set('date_to', mode === 'today' ? bdToday() : dateTo);
        if (type !== 'all') params.set('type', type);
        if (accountId !== 'all') params.set('account_id', accountId);
        return `/accounting/transactions/voucher-report/export?${params.toString()}`;
    }, [mode, dateFrom, dateTo, type, accountId]);

    const incomeRows = useMemo(
        () => rows.filter((r) => r.type === 'income'),
        [rows]
    );
    const expenseRows = useMemo(
        () => rows.filter((r) => r.type === 'expense' || r.type === 'asset_purchase'),
        [rows]
    );
    const transferRows = useMemo(
        () => rows.filter((r) => r.type === 'transfer'),
        [rows]
    );

    const isSingleDay = filters.date_from === filters.date_to;

    const periodText = isSingleDay
        ? bdDateLabel(filters.date_from, 'en-GB', { day: '2-digit', month: 'short', year: 'numeric' })
        : `${bdDateLabel(filters.date_from, 'en-GB', { day: '2-digit', month: 'short', year: 'numeric' })} to ${bdDateLabel(filters.date_to, 'en-GB', { day: '2-digit', month: 'short', year: 'numeric' })}`;

    const selectedTypeLabel =
        type === 'all'
            ? 'All Types'
            : type === 'income'
              ? 'Income'
              : type === 'expense'
                ? 'Expense'
                : type === 'transfer'
                  ? 'Transfer'
                  : 'Asset Purchase';

    const selectedAccountLabel =
        accountId === 'all'
            ? 'All Accounts'
            : accounts.find((a) => String(a.id) === accountId)?.account_name || 'All Accounts';

    const printedOn = bdDateLabel(bdToday(), 'en-GB', { day: '2-digit', month: 'short', year: 'numeric' });

    return (
        <div className="min-h-screen bg-neutral-200 py-6 px-4 print:bg-white print:p-0 print:min-h-0">
            <Head title={`Transaction Voucher (${periodText}) - ${institute.name}`} />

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
                            href="/accounting/transactions"
                            className="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-semibold rounded border border-neutral-300 text-neutral-700 hover:bg-neutral-100 transition"
                        >
                            <ArrowLeft className="w-3.5 h-3.5" />
                            Back to Transactions
                        </Link>
                        <div>
                            <h1 className="text-sm font-bold text-neutral-900">Transaction Voucher</h1>
                            <p className="text-[11px] text-neutral-500">
                                Black &amp; White A4 Portrait Word-Style Ledger Voucher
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
                            Type
                        </label>
                        <select
                            value={type}
                            onChange={(e) => setType(e.target.value)}
                            className="h-8 px-2 text-xs border border-neutral-300 rounded bg-white focus:outline-none focus:border-neutral-700"
                        >
                            <option value="all">All Types</option>
                            <option value="income">Income</option>
                            <option value="expense">Expense</option>
                            <option value="transfer">Transfer</option>
                            <option value="asset_purchase">Asset Purchase</option>
                        </select>
                    </div>

                    <div>
                        <label className="block text-[10px] font-semibold text-neutral-600 uppercase mb-0.5">
                            Account
                        </label>
                        <select
                            value={accountId}
                            onChange={(e) => setAccountId(e.target.value)}
                            className="h-8 px-2 text-xs border border-neutral-300 rounded bg-white focus:outline-none focus:border-neutral-700"
                        >
                            <option value="all">All Accounts</option>
                            {accounts.map((a) => (
                                <option key={a.id} value={String(a.id)}>
                                    {a.account_name}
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
                        {isSingleDay ? 'Daily Transaction Voucher' : 'Transaction Ledger Voucher'}
                    </span>
                </div>

                {/* Voucher Metadata */}
                <div className="grid grid-cols-2 gap-x-4 text-[11px] border border-black px-3 py-2 mb-3">
                    <div className="space-y-0.5">
                        <div>
                            <span className="font-bold">Period:</span> {periodText}
                        </div>
                        <div>
                            <span className="font-bold">Type:</span> {selectedTypeLabel}
                        </div>
                        <div>
                            <span className="font-bold">Account:</span> {selectedAccountLabel}
                        </div>
                    </div>
                    <div className="space-y-0.5 text-right">
                        <div>
                            <span className="font-bold">Total Transactions:</span> {totals.total_count}
                        </div>
                        <div>
                            <span className="font-bold">Printed Date:</span> {printedOn}
                        </div>
                        <div>
                            <span className="font-bold">Prepared By:</span> {auth?.user?.name || 'Accounts'}
                        </div>
                    </div>
                </div>

                {/* 2-Grid Side-by-Side Transactions Table: Income (Left) & Expense (Right) */}
                {rows.length === 0 ? (
                    <div className="border border-black py-12 text-center text-[12px] text-black">
                        No transactions found for the selected date / filter criteria.
                    </div>
                ) : (
                    <div className="space-y-3">
                        <div className="grid grid-cols-2 gap-3 items-start">
                            {/* Left Grid: INCOME */}
                            <div className="min-w-0">
                                <div className="border border-b-0 border-black bg-neutral-200 px-2 py-1 text-center text-[10.5px] font-bold uppercase tracking-wider">
                                    Income ({incomeRows.length})
                                </div>
                                <table className="voucher-table w-full border-collapse text-[9.5px] leading-tight text-black">
                                    <thead>
                                        <tr className="bg-neutral-100">
                                            <th className="border border-black px-1 py-1 text-center font-bold w-px whitespace-nowrap">
                                                SL
                                            </th>
                                            <th className="border border-black px-1 py-1 text-left font-bold w-px whitespace-nowrap">
                                                Date
                                            </th>
                                            <th className="border border-black px-1 py-1 text-left font-bold">
                                                Particulars
                                            </th>
                                            <th className="border border-black px-1 py-1 text-right font-bold w-px whitespace-nowrap">
                                                Amount
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {incomeRows.length === 0 ? (
                                            <tr>
                                                <td
                                                    colSpan={4}
                                                    className="border border-black px-2 py-4 text-center text-[9.5px]"
                                                >
                                                    No income transactions
                                                </td>
                                            </tr>
                                        ) : (
                                            incomeRows.map((row, idx) => (
                                                <tr key={row.id}>
                                                    <td className="border border-black px-1 py-1 text-center align-top w-px whitespace-nowrap">
                                                        {idx + 1}
                                                    </td>
                                                    <td className="border border-black px-1 py-1 align-top w-px whitespace-nowrap">
                                                        {row.transaction_date_label}
                                                    </td>
                                                    <td className="border border-black px-1 py-1 align-top">
                                                        <span className="font-semibold">{row.category_name}</span>
                                                        {row.description && row.description !== '—'
                                                            ? ` — ${row.description}`
                                                            : ''}
                                                    </td>
                                                    <td className="border border-black px-1 py-1 text-right align-top tabular-nums font-bold w-px whitespace-nowrap">
                                                        {formatAmount(row.income_amount)}
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                    <tfoot>
                                        <tr className="bg-neutral-200 font-bold text-[10px]">
                                            <td colSpan={3} className="border border-black px-1.5 py-1 text-right uppercase">
                                                Total Income:
                                            </td>
                                            <td className="border border-black px-1 py-1 text-right tabular-nums w-px whitespace-nowrap">
                                                {formatAmount(totals.total_income)}
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>

                            {/* Right Grid: EXPENSE */}
                            <div className="min-w-0">
                                <div className="border border-b-0 border-black bg-neutral-200 px-2 py-1 text-center text-[10.5px] font-bold uppercase tracking-wider">
                                    Expense ({expenseRows.length})
                                </div>
                                <table className="voucher-table w-full border-collapse text-[9.5px] leading-tight text-black">
                                    <thead>
                                        <tr className="bg-neutral-100">
                                            <th className="border border-black px-1 py-1 text-center font-bold w-px whitespace-nowrap">
                                                SL
                                            </th>
                                            <th className="border border-black px-1 py-1 text-left font-bold w-px whitespace-nowrap">
                                                Date
                                            </th>
                                            <th className="border border-black px-1 py-1 text-left font-bold">
                                                Particulars
                                            </th>
                                            <th className="border border-black px-1 py-1 text-right font-bold w-px whitespace-nowrap">
                                                Amount
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {expenseRows.length === 0 ? (
                                            <tr>
                                                <td
                                                    colSpan={4}
                                                    className="border border-black px-2 py-4 text-center text-[9.5px]"
                                                >
                                                    No expense transactions
                                                </td>
                                            </tr>
                                        ) : (
                                            expenseRows.map((row, idx) => (
                                                <tr key={row.id}>
                                                    <td className="border border-black px-1 py-1 text-center align-top w-px whitespace-nowrap">
                                                        {idx + 1}
                                                    </td>
                                                    <td className="border border-black px-1 py-1 align-top w-px whitespace-nowrap">
                                                        {row.transaction_date_label}
                                                    </td>
                                                    <td className="border border-black px-1 py-1 align-top">
                                                        <span className="font-semibold">{row.category_name}</span>
                                                        {row.description && row.description !== '—'
                                                            ? ` — ${row.description}`
                                                            : ''}
                                                    </td>
                                                    <td className="border border-black px-1 py-1 text-right align-top tabular-nums font-bold w-px whitespace-nowrap">
                                                        {formatAmount(row.expense_amount)}
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                    <tfoot>
                                        <tr className="bg-neutral-200 font-bold text-[10px]">
                                            <td colSpan={3} className="border border-black px-1.5 py-1 text-right uppercase">
                                                Total Expense:
                                            </td>
                                            <td className="border border-black px-1 py-1 text-right tabular-nums w-px whitespace-nowrap">
                                                {formatAmount(totals.total_expense)}
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>

                        {/* Fund Transfers (shown only if transfers exist in range) */}
                        {transferRows.length > 0 && (
                            <div>
                                <div className="border border-b-0 border-black bg-neutral-200 px-2 py-1 text-center text-[10px] font-bold uppercase tracking-wider">
                                    Fund Transfers ({transferRows.length})
                                </div>
                                <table className="voucher-table w-full border-collapse text-[9.5px] leading-tight text-black">
                                    <thead>
                                        <tr className="bg-neutral-100">
                                            <th className="border border-black px-1.5 py-1 text-center font-bold w-px whitespace-nowrap">
                                                SL
                                            </th>
                                            <th className="border border-black px-1.5 py-1 text-left font-bold w-px whitespace-nowrap">
                                                Date / Txn No
                                            </th>
                                            <th className="border border-black px-1.5 py-1 text-left font-bold">
                                                From / To Account &amp; Description
                                            </th>
                                            <th className="border border-black px-1.5 py-1 text-right font-bold w-px whitespace-nowrap">
                                                Amount
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {transferRows.map((row, idx) => (
                                            <tr key={row.id}>
                                                <td className="border border-black px-1.5 py-1 text-center w-px whitespace-nowrap">
                                                    {idx + 1}
                                                </td>
                                                <td className="border border-black px-1.5 py-1 w-px whitespace-nowrap">
                                                    {row.transaction_date_label}{' '}
                                                    <span className="font-mono text-[9px]">{row.transaction_number}</span>
                                                </td>
                                                <td className="border border-black px-1.5 py-1">
                                                    <span className="font-semibold">
                                                        {row.account_name} → {row.category_name.replace(/^To:\s*/, '')}
                                                    </span>
                                                    {row.description && row.description !== '—'
                                                        ? ` — ${row.description}`
                                                        : ''}
                                                </td>
                                                <td className="border border-black px-1.5 py-1 text-right tabular-nums font-bold w-px whitespace-nowrap">
                                                    {formatAmount(row.transfer_amount)}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                )}

                {/* Net Summary & Amount in Words */}
                <div className="mt-3 border border-black px-3 py-2 text-[11px] space-y-1">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <span className="font-bold">Net Cash Flow (Income - Expense):</span>{' '}
                            <span className="font-bold tabular-nums">
                                {totals.net_amount < 0 ? '-' : ''}
                                {formatAmount(Math.abs(totals.net_amount))} Taka
                            </span>
                        </div>
                        {totals.total_transfer > 0 && (
                            <div>
                                <span className="font-bold">Total Transfers:</span>{' '}
                                <span className="tabular-nums">{formatAmount(totals.total_transfer)} Taka</span>
                            </div>
                        )}
                    </div>
                    <div>
                        <span className="font-bold">Net Amount in Words:</span>{' '}
                        {totals.net_amount < 0 ? 'Minus ' : ''}
                        {amountInWords(Math.abs(totals.net_amount))}
                    </div>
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
