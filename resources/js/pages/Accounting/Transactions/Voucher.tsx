import { bdDateLabel } from '@/utils/datetime';
import React, { useEffect } from 'react';
import { Head, Link } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import Button from '@/Components/Button';
import { Printer, ArrowLeft, Eye } from 'lucide-react';
import { formatCurrency, amountInWords } from '@/lib/formatCurrency';
import { useInstitute } from '@/hooks/useInstitute';
import { Transaction } from '@/types/accounting';

interface VoucherProps {
    transaction: Transaction & Record<string, any>;
}

const VOUCHER_META: Record<
    string,
    { title: string; subtitle: string; badgeClass: string; partyLabel: string }
> = {
    income: {
        title: 'CREDIT VOUCHER',
        subtitle: 'Receipt / Income Voucher',
        badgeClass: 'bg-green-50 text-green-800 border-green-300',
        partyLabel: 'Credited To Account',
    },
    expense: {
        title: 'DEBIT VOUCHER',
        subtitle: 'Payment / Expense Voucher',
        badgeClass: 'bg-red-50 text-red-800 border-red-300',
        partyLabel: 'Debited From Account',
    },
    transfer: {
        title: 'CONTRA VOUCHER',
        subtitle: 'Account Transfer Voucher',
        badgeClass: 'bg-blue-50 text-blue-800 border-blue-300',
        partyLabel: 'From Account',
    },
    asset_purchase: {
        title: 'ASSET VOUCHER',
        subtitle: 'Fixed Asset Payment Voucher',
        badgeClass: 'bg-amber-50 text-amber-800 border-amber-300',
        partyLabel: 'Paid From Account',
    },
};

export default function Voucher({ transaction }: VoucherProps) {
    const institute = useInstitute();
    const meta = VOUCHER_META[transaction.type] ?? VOUCHER_META.income;

    useEffect(() => {
        const params = new URLSearchParams(window.location.search);
        if (params.get('autoprint') === '1' || params.get('print') === '1') {
            const timer = setTimeout(() => {
                window.print();
            }, 350);
            return () => clearTimeout(timer);
        }
    }, []);

    const formattedDate = bdDateLabel(transaction.transaction_date, 'en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });

    const category =
        transaction.income_category ??
        transaction.incomeCategory ??
        transaction.expense_category ??
        transaction.expenseCategory;

    const transferTo = transaction.transfer_to_account ?? transaction.transferToAccount;

    const headOfAccount =
        transaction.type === 'transfer'
            ? `Fund Transfer → ${transferTo?.account_name ?? 'Destination Account'}${
                  transferTo?.account_number ? ` (${transferTo.account_number})` : ''
              }`
            : transaction.type === 'asset_purchase'
              ? 'Fixed Assets'
              : category?.name
                ? `${category.name}${category.code ? ` (${category.code})` : ''}`
                : 'General Accounting';

    return (
        <AuthenticatedLayout>
            <Head title={`Voucher - ${transaction.transaction_number}`} />

            <style>{`
                @media print {
                    @page {
                        size: A4 portrait;
                        margin: 12mm;
                    }
                    body {
                        background: #ffffff !important;
                        -webkit-print-color-adjust: exact;
                        print-color-adjust: exact;
                    }
                    .no-print {
                        display: none !important;
                    }
                    .voucher-sheet {
                        box-shadow: none !important;
                        border: 1.5px solid #1f2937 !important;
                        margin: 0 !important;
                        max-width: 100% !important;
                    }
                }
            `}</style>

            <div className="space-y-4">
                {/* Action Toolbar (Hidden on print) */}
                <div className="no-print flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h1 className="text-xl font-semibold text-gray-900">Transaction Voucher</h1>
                        <p className="text-xs text-emerald-700/80 mt-0.5 font-mono">
                            {transaction.transaction_number} · {meta.subtitle}
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <Button size="sm" onClick={() => window.print()} icon={<Printer className="w-4 h-4" />}>
                            Print Voucher
                        </Button>
                        <Link href={`/accounting/transactions/${transaction.id}`}>
                            <Button variant="outline" size="sm" icon={<Eye className="w-4 h-4" />}>
                                Details
                            </Button>
                        </Link>
                        <Link href="/accounting/transactions">
                            <Button variant="outline" size="sm" icon={<ArrowLeft className="w-4 h-4" />}>
                                Back
                            </Button>
                        </Link>
                    </div>
                </div>

                {/* Printable Voucher Sheet */}
                <div className="voucher-sheet bg-white max-w-3xl mx-auto rounded-lg border-2 border-gray-800 shadow-sm p-6 sm:p-8 text-gray-900">
                    {/* Institute Header */}
                    <div className="flex items-start justify-between gap-4 border-b-2 border-gray-800 pb-4">
                        <div className="flex items-center gap-3">
                            {institute.logo_url && (
                                <img
                                    src={institute.logo_url}
                                    alt={institute.name}
                                    className="w-12 h-12 object-contain rounded"
                                />
                            )}
                            <div>
                                <h2 className="text-lg sm:text-xl font-bold tracking-tight text-gray-900 uppercase">
                                    {institute.name || 'Institution Name'}
                                </h2>
                                {institute.address && (
                                    <p className="text-xs text-gray-600 mt-0.5">{institute.address}</p>
                                )}
                                {(institute.phone || institute.email) && (
                                    <p className="text-[11px] text-gray-500 mt-0.5">
                                        {[institute.phone, institute.email].filter(Boolean).join(' · ')}
                                    </p>
                                )}
                            </div>
                        </div>

                        <div className="text-right shrink-0">
                            <span
                                className={`inline-block px-3 py-1 rounded border text-xs sm:text-sm font-bold tracking-wider ${meta.badgeClass}`}
                            >
                                {meta.title}
                            </span>
                            <p className="text-[11px] text-gray-500 mt-1">{meta.subtitle}</p>
                        </div>
                    </div>

                    {/* Voucher Meta Row */}
                    <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 py-3.5 border-b border-gray-300 text-xs">
                        <div>
                            <span className="text-gray-500 block text-[11px]">Voucher No.</span>
                            <span className="font-bold font-mono text-sm text-gray-900">
                                {transaction.transaction_number}
                            </span>
                        </div>
                        <div>
                            <span className="text-gray-500 block text-[11px]">Date</span>
                            <span className="font-semibold text-gray-900">{formattedDate}</span>
                        </div>
                        <div>
                            <span className="text-gray-500 block text-[11px]">Payment Mode</span>
                            <span className="font-semibold text-gray-900 capitalize">
                                {transaction.payment_method ? transaction.payment_method.replace('_', ' ') : 'Cash'}
                            </span>
                        </div>
                        <div>
                            <span className="text-gray-500 block text-[11px]">Reference No.</span>
                            <span className="font-mono font-medium text-gray-900">
                                {transaction.reference_number || '—'}
                            </span>
                        </div>
                    </div>

                    {/* Account Info Row */}
                    <div className="py-3 border-b border-gray-300 text-xs flex flex-wrap items-center justify-between gap-2 bg-gray-50/70 px-3 mt-3 rounded border">
                        <div>
                            <span className="text-gray-500">{meta.partyLabel}: </span>
                            <span className="font-bold text-gray-900">
                                {transaction.account?.account_name ?? '—'}
                            </span>
                            {transaction.account?.account_number && (
                                <span className="font-mono text-gray-600 ml-1.5">
                                    ({transaction.account.account_number})
                                </span>
                            )}
                        </div>
                        {transaction.type === 'transfer' && transferTo && (
                            <div>
                                <span className="text-gray-500">To Account: </span>
                                <span className="font-bold text-gray-900">{transferTo.account_name}</span>
                                {transferTo.account_number && (
                                    <span className="font-mono text-gray-600 ml-1.5">({transferTo.account_number})</span>
                                )}
                            </div>
                        )}
                    </div>

                    {/* Particulars Table */}
                    <div className="mt-4">
                        <table className="w-full border-collapse border border-gray-800 text-xs">
                            <thead>
                                <tr className="bg-gray-100">
                                    <th className="border border-gray-800 px-3 py-2 text-left font-semibold uppercase tracking-wider w-12">
                                        SL
                                    </th>
                                    <th className="border border-gray-800 px-3 py-2 text-left font-semibold uppercase tracking-wider">
                                        Head of Account & Particulars
                                    </th>
                                    <th className="border border-gray-800 px-3 py-2 text-right font-semibold uppercase tracking-wider w-36">
                                        Amount (৳)
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td className="border border-gray-800 px-3 py-4 align-top text-center font-mono">
                                        01
                                    </td>
                                    <td className="border border-gray-800 px-3 py-4 align-top space-y-1.5">
                                        <p className="font-bold text-sm text-gray-900">{headOfAccount}</p>
                                        {transaction.description ? (
                                            <p className="text-gray-700 leading-relaxed whitespace-pre-line">
                                                {transaction.description}
                                            </p>
                                        ) : (
                                            <p className="text-gray-400 italic">No additional narration provided.</p>
                                        )}
                                    </td>
                                    <td className="border border-gray-800 px-3 py-4 align-top text-right font-mono font-bold text-sm">
                                        ৳{formatCurrency(transaction.amount)}
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr className="bg-gray-50 font-bold">
                                    <td colSpan={2} className="border border-gray-800 px-3 py-2.5 text-right uppercase text-xs">
                                        Total Amount
                                    </td>
                                    <td className="border border-gray-800 px-3 py-2.5 text-right font-mono text-base">
                                        ৳{formatCurrency(transaction.amount)}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    {/* Amount in Words */}
                    <div className="mt-3 p-2.5 bg-gray-50 border border-gray-300 rounded text-xs">
                        <span className="font-semibold text-gray-600 uppercase tracking-wide mr-1.5">
                            In Words:
                        </span>
                        <span className="font-bold text-gray-900">{amountInWords(transaction.amount)}</span>
                    </div>

                    {/* Signature Block */}
                    <div className="mt-14 pt-2 grid grid-cols-2 sm:grid-cols-4 gap-6 text-center text-xs">
                        <div>
                            <p className="text-[11px] text-gray-600 mb-1 min-h-[16px]">
                                {transaction.creator?.name ?? ''}
                            </p>
                            <div className="border-t border-gray-800 pt-1.5 font-semibold text-gray-800">
                                Prepared By
                            </div>
                        </div>
                        <div>
                            <p className="text-[11px] text-gray-600 mb-1 min-h-[16px]">&nbsp;</p>
                            <div className="border-t border-gray-800 pt-1.5 font-semibold text-gray-800">
                                Checked By
                            </div>
                        </div>
                        <div>
                            <p className="text-[11px] text-gray-600 mb-1 min-h-[16px]">&nbsp;</p>
                            <div className="border-t border-gray-800 pt-1.5 font-semibold text-gray-800">
                                Approved By
                            </div>
                        </div>
                        <div>
                            <p className="text-[11px] text-gray-600 mb-1 min-h-[16px]">&nbsp;</p>
                            <div className="border-t border-gray-800 pt-1.5 font-semibold text-gray-800">
                                Received By
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
