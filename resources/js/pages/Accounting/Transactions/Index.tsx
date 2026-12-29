import { bdDateLabel } from '@/utils/datetime';
import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import Button from '@/Components/Button';
import IndexPagination from '@/Components/IndexPagination';
import ComboSelect from '@/Components/ComboSelect';
import {
    Plus,
    Search,
    Eye,
    Trash2,
    TrendingUp,
    TrendingDown,
    DollarSign,
    Calendar,
    RefreshCw,
    Pencil,
    Printer,
    ArrowDownLeft,
    ArrowUpRight,
    ArrowLeftRight,
} from 'lucide-react';
import { formatCurrency } from '@/lib/formatCurrency';
import { Transaction, Account, TransactionFilters, PaginatedData } from '@/types/accounting';

interface IndexProps {
    transactions: PaginatedData<Transaction>;
    filters?: TransactionFilters;
    accounts: Account[];
    stats: { total_income: number; total_expense: number; net: number };
}

const TYPE_META: Record<
    string,
    { label: string; voucherLabel: string; badgeClass: string; amountClass: string; prefix: string; icon: React.ComponentType<{ className?: string }> }
> = {
    income: {
        label: 'Income',
        voucherLabel: 'Credit Voucher',
        badgeClass: 'bg-green-100 text-green-800 border border-green-200',
        amountClass: 'text-green-600',
        prefix: '+',
        icon: ArrowDownLeft,
    },
    expense: {
        label: 'Expense',
        voucherLabel: 'Debit Voucher',
        badgeClass: 'bg-red-100 text-red-800 border border-red-200',
        amountClass: 'text-red-600',
        prefix: '-',
        icon: ArrowUpRight,
    },
    transfer: {
        label: 'Transfer',
        voucherLabel: 'Contra Voucher',
        badgeClass: 'bg-blue-100 text-blue-800 border border-blue-200',
        amountClass: 'text-blue-600',
        prefix: '',
        icon: ArrowLeftRight,
    },
    asset_purchase: {
        label: 'Asset Purchase',
        voucherLabel: 'Asset Voucher',
        badgeClass: 'bg-amber-100 text-amber-800 border border-amber-200',
        amountClass: 'text-red-600',
        prefix: '-',
        icon: ArrowUpRight,
    },
};

export default function Index({ transactions, filters, accounts, stats }: IndexProps) {
    const [search, setSearch] = useState(filters?.search || '');
    const [type, setType] = useState(filters?.type || '');
    const [accountId, setAccountId] = useState(filters?.account_id?.toString() || '');
    const [dateFrom, setDateFrom] = useState(filters?.date_from || '');
    const [dateTo, setDateTo] = useState(filters?.date_to || '');

    const handleFilter = () => {
        router.get(
            '/accounting/transactions',
            {
                search: search || undefined,
                type: type || undefined,
                account_id: accountId || undefined,
                date_from: dateFrom || undefined,
                date_to: dateTo || undefined,
            },
            { preserveState: true }
        );
    };

    const handleReset = () => {
        setSearch('');
        setType('');
        setAccountId('');
        setDateFrom('');
        setDateTo('');
        router.get('/accounting/transactions');
    };

    const handleDelete = (id: number, number: string) => {
        if (confirm(`Delete transaction "${number}"?`)) {
            router.delete(`/accounting/transactions/${id}`);
        }
    };

    const formatDate = (date: string) =>
        bdDateLabel(date, 'en-GB', { day: 'numeric', month: 'short', year: 'numeric' });

    const categoryName = (t: Transaction & Record<string, any>) => {
        if (t.type === 'income') {
            return t.income_category?.name ?? t.incomeCategory?.name ?? '—';
        }
        if (t.type === 'expense') {
            return t.expense_category?.name ?? t.expenseCategory?.name ?? '—';
        }
        if (t.type === 'asset_purchase') {
            return 'Fixed Assets';
        }
        if (t.type === 'transfer') {
            const toAcc = t.transfer_to_account?.account_name ?? t.transferToAccount?.account_name;
            return toAcc ? `To: ${toAcc}` : 'Transfer';
        }
        return '—';
    };

    return (
        <AuthenticatedLayout>
            <Head title="Transactions" />

            <div className="space-y-4">
                {/* Header */}
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-semibold text-gray-900 flex items-center gap-2">
                            <DollarSign className="w-5 h-5 text-emerald-600" />
                            Transactions
                        </h1>
                        <p className="text-xs text-emerald-700/80 mt-0.5">
                            Income, expense & transfer ledger with printable vouchers
                        </p>
                    </div>
                    <Link href="/accounting/transactions/create" className="w-full sm:w-auto">
                        <Button size="sm" icon={<Plus className="w-4 h-4" />} className="w-full justify-center">
                            New Transaction
                        </Button>
                    </Link>
                </div>

                {/* Summary Cards */}
                <div className="grid grid-cols-2 sm:grid-cols-3 gap-2.5 sm:gap-3">
                    <div className="bg-white rounded-lg border border-emerald-100 border-l-4 border-l-green-500 shadow-sm px-3.5 py-3 flex items-center gap-3">
                        <div className="p-2 rounded-lg bg-green-100 text-green-700">
                            <TrendingUp className="w-4 h-4" />
                        </div>
                        <div>
                            <p className="text-[11px] font-medium text-gray-500 uppercase tracking-wide">Total Income</p>
                            <p className="text-base font-bold text-green-700 font-mono">৳{formatCurrency(stats.total_income)}</p>
                        </div>
                    </div>
                    <div className="bg-white rounded-lg border border-emerald-100 border-l-4 border-l-red-500 shadow-sm px-3.5 py-3 flex items-center gap-3">
                        <div className="p-2 rounded-lg bg-red-50 text-red-700">
                            <TrendingDown className="w-4 h-4" />
                        </div>
                        <div>
                            <p className="text-[11px] font-medium text-gray-500 uppercase tracking-wide">Total Expense</p>
                            <p className="text-base font-bold text-red-700 font-mono">৳{formatCurrency(stats.total_expense)}</p>
                        </div>
                    </div>
                    <div className="col-span-2 sm:col-span-1 bg-white rounded-lg border border-emerald-100 border-l-4 border-l-emerald-500 shadow-sm px-3.5 py-3 flex items-center gap-3">
                        <div className="p-2 rounded-lg bg-emerald-100 text-emerald-700">
                            <DollarSign className="w-4 h-4" />
                        </div>
                        <div>
                            <p className="text-[11px] font-medium text-gray-500 uppercase tracking-wide">Net Cash Flow</p>
                            <p className={`text-base font-bold font-mono ${stats.net >= 0 ? 'text-emerald-700' : 'text-red-700'}`}>
                                {stats.net < 0 ? '-' : ''}৳{formatCurrency(Math.abs(stats.net))}
                            </p>
                        </div>
                    </div>
                </div>

                {/* Filters */}
                <div className="bg-white rounded-lg border border-emerald-100 shadow-sm p-3.5">
                    <div className="grid grid-cols-2 sm:flex sm:flex-wrap items-end gap-2.5">
                        <div className="col-span-2 sm:col-span-1 relative w-full sm:w-48">
                            <Search className="w-3.5 h-3.5 text-gray-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                            <input
                                type="text"
                                placeholder="TXN# or description..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                onKeyDown={(e) => e.key === 'Enter' && handleFilter()}
                                className="text-xs sm:text-sm w-full pl-8 pr-2.5 py-1.5 border border-gray-300 rounded focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500"
                            />
                        </div>
                        <ComboSelect
                            size="sm"
                            className="w-full sm:max-w-[140px]"
                            value={type !== undefined && type !== null ? String(type) : ''}
                            onChange={(val) => setType(val ?? '')}
                            placeholder="All Types"
                            items={[
                                { value: 'income', label: 'Income' },
                                { value: 'expense', label: 'Expense' },
                                { value: 'transfer', label: 'Transfer' },
                            ]}
                        />
                        <ComboSelect
                            size="sm"
                            className="w-full sm:max-w-[170px]"
                            value={accountId !== undefined && accountId !== null ? String(accountId) : ''}
                            onChange={(val) => setAccountId(val ?? '')}
                            placeholder="All Accounts"
                            items={accounts.map((acc) => ({
                                value: String(acc.id),
                                label: acc.account_name,
                            }))}
                        />
                        <div className="w-full sm:w-auto">
                            <input
                                type="date"
                                value={dateFrom}
                                onChange={(e) => setDateFrom(e.target.value)}
                                title="From Date"
                                className="text-xs sm:text-sm w-full sm:w-36 px-2.5 py-1.5 border border-gray-300 rounded focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500"
                            />
                        </div>
                        <div className="w-full sm:w-auto">
                            <input
                                type="date"
                                value={dateTo}
                                onChange={(e) => setDateTo(e.target.value)}
                                title="To Date"
                                className="text-xs sm:text-sm w-full sm:w-36 px-2.5 py-1.5 border border-gray-300 rounded focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500"
                            />
                        </div>
                        <div className="col-span-2 sm:col-span-1 flex gap-2 pt-1 sm:pt-0">
                            <button
                                type="button"
                                onClick={handleFilter}
                                className="flex-1 sm:flex-none inline-flex items-center justify-center gap-1.5 px-3 py-1.5 text-xs font-medium text-emerald-800 bg-emerald-50 border border-emerald-200 rounded hover:bg-emerald-100 cursor-pointer"
                            >
                                <Search className="w-3.5 h-3.5" /> Filter
                            </button>
                            <button
                                type="button"
                                onClick={handleReset}
                                className="flex-1 sm:flex-none inline-flex items-center justify-center gap-1.5 px-3 py-1.5 text-xs border border-gray-300 rounded hover:bg-gray-50 cursor-pointer"
                            >
                                <RefreshCw className="w-3.5 h-3.5" /> Reset
                            </button>
                        </div>
                    </div>
                </div>

                {/* Transactions List */}
                <div className="bg-white rounded-lg border border-emerald-100 overflow-hidden shadow-sm">
                    {/* Mobile Card Feed (< md) */}
                    <div className="block md:hidden divide-y divide-slate-100">
                        {transactions.data.length > 0 ? (
                            transactions.data.map((transaction) => {
                                const meta = TYPE_META[transaction.type] ?? TYPE_META.income;
                                return (
                                    <div key={transaction.id} className="p-3.5 space-y-2.5 active:bg-slate-50/50 transition-colors">
                                        <div className="flex items-start justify-between gap-2">
                                            <div>
                                                <Link
                                                    href={`/accounting/transactions/${transaction.id}`}
                                                    className="text-sm font-bold text-gray-900 font-mono hover:text-emerald-700"
                                                >
                                                    {transaction.transaction_number}
                                                </Link>
                                                <p className="text-[11px] text-gray-500 flex items-center gap-1 mt-0.5">
                                                    <Calendar className="w-3 h-3 text-gray-400" />
                                                    {formatDate(transaction.transaction_date)}
                                                    {transaction.payment_method ? ` · ${transaction.payment_method}` : ''}
                                                </p>
                                            </div>
                                            <div className="text-right shrink-0">
                                                <span className={`text-sm font-bold font-mono block ${meta.amountClass}`}>
                                                    {meta.prefix}৳{formatCurrency(transaction.amount)}
                                                </span>
                                                <span className={`inline-flex px-1.5 py-0.5 rounded text-[10px] font-medium mt-0.5 ${meta.badgeClass}`}>
                                                    {meta.label}
                                                </span>
                                            </div>
                                        </div>

                                        <div className="flex items-center justify-between text-xs text-gray-600 bg-slate-50 p-2 rounded-lg border border-slate-100">
                                            <span>
                                                Account: <b className="text-gray-800">{transaction.account?.account_name ?? '—'}</b>
                                            </span>
                                            <span>
                                                Category: <b className="text-gray-800">{categoryName(transaction)}</b>
                                            </span>
                                        </div>

                                        <div className="flex items-center justify-end gap-1.5 pt-1 border-t border-slate-100">
                                            <Link
                                                href={`/accounting/transactions/${transaction.id}/voucher`}
                                                className="px-2.5 py-1 text-xs text-emerald-700 bg-emerald-50 hover:bg-emerald-100 rounded inline-flex items-center gap-1 font-medium"
                                            >
                                                <Printer className="w-3 h-3" /> Voucher
                                            </Link>
                                            <Link
                                                href={`/accounting/transactions/${transaction.id}`}
                                                className="px-2.5 py-1 text-xs text-gray-600 bg-gray-100 hover:bg-gray-200 rounded inline-flex items-center gap-1"
                                            >
                                                <Eye className="w-3 h-3" /> View
                                            </Link>
                                            <Link
                                                href={`/accounting/transactions/${transaction.id}/edit`}
                                                className="px-2.5 py-1 text-xs text-blue-700 bg-blue-50 hover:bg-blue-100 rounded inline-flex items-center gap-1"
                                            >
                                                <Pencil className="w-3 h-3" /> Edit
                                            </Link>
                                            <button
                                                type="button"
                                                onClick={() => handleDelete(transaction.id, transaction.transaction_number)}
                                                className="p-1 text-rose-600 bg-rose-50 hover:bg-rose-100 rounded"
                                            >
                                                <Trash2 className="w-3.5 h-3.5" />
                                            </button>
                                        </div>
                                    </div>
                                );
                            })
                        ) : (
                            <div className="text-center py-10">
                                <DollarSign className="w-8 h-8 text-gray-300 mx-auto mb-2" />
                                <p className="text-xs font-medium text-gray-500">No transactions found</p>
                            </div>
                        )}
                    </div>

                    {/* Desktop Table (>= md) */}
                    <div className="hidden md:block overflow-x-auto">
                        <table className="w-full">
                            <thead className="bg-emerald-50/70 border-b border-emerald-100">
                                <tr>
                                    <th className="px-4 py-2.5 text-left text-[11px] font-medium text-gray-500 uppercase tracking-wider">
                                        Transaction#
                                    </th>
                                    <th className="px-4 py-2.5 text-left text-[11px] font-medium text-gray-500 uppercase tracking-wider">
                                        Date
                                    </th>
                                    <th className="px-4 py-2.5 text-left text-[11px] font-medium text-gray-500 uppercase tracking-wider">
                                        Type
                                    </th>
                                    <th className="px-4 py-2.5 text-left text-[11px] font-medium text-gray-500 uppercase tracking-wider">
                                        Account
                                    </th>
                                    <th className="px-4 py-2.5 text-left text-[11px] font-medium text-gray-500 uppercase tracking-wider">
                                        Category / Details
                                    </th>
                                    <th className="px-4 py-2.5 text-right text-[11px] font-medium text-gray-500 uppercase tracking-wider">
                                        Amount
                                    </th>
                                    <th className="px-4 py-2.5 text-right text-[11px] font-medium text-gray-500 uppercase tracking-wider w-32">
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-200">
                                {transactions.data.map((transaction) => {
                                    const meta = TYPE_META[transaction.type] ?? TYPE_META.income;
                                    const TypeIcon = meta.icon;
                                    return (
                                        <tr key={transaction.id} className="hover:bg-gray-50/80 transition-colors">
                                            <td className="px-4 py-3">
                                                <Link
                                                    href={`/accounting/transactions/${transaction.id}`}
                                                    className="text-sm font-semibold font-mono text-gray-900 hover:text-emerald-700"
                                                >
                                                    {transaction.transaction_number}
                                                </Link>
                                                {transaction.reference_number && (
                                                    <p className="text-[11px] text-gray-500">Ref: {transaction.reference_number}</p>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-xs text-gray-600 whitespace-nowrap">
                                                <span className="inline-flex items-center gap-1">
                                                    <Calendar className="w-3.5 h-3.5 text-gray-400" />
                                                    {formatDate(transaction.transaction_date)}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3">
                                                <span className={`inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-medium ${meta.badgeClass}`}>
                                                    <TypeIcon className="w-3 h-3" />
                                                    {meta.label}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3 text-xs text-gray-700">
                                                <p className="font-medium">{transaction.account?.account_name ?? '—'}</p>
                                                {transaction.payment_method && (
                                                    <p className="text-[11px] text-gray-500 capitalize">
                                                        {transaction.payment_method.replace('_', ' ')}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-xs text-gray-700">
                                                <p className="font-medium">{categoryName(transaction)}</p>
                                                {transaction.description && (
                                                    <p className="text-[11px] text-gray-500 truncate max-w-[240px]">
                                                        {transaction.description}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-right whitespace-nowrap">
                                                <span className={`text-sm font-bold font-mono ${meta.amountClass}`}>
                                                    {meta.prefix}৳{formatCurrency(transaction.amount)}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <div className="flex items-center justify-end gap-1">
                                                    <Link
                                                        href={`/accounting/transactions/${transaction.id}/voucher`}
                                                        className="p-1.5 text-emerald-700 bg-emerald-50 hover:bg-emerald-100 rounded"
                                                        title="Print Voucher"
                                                    >
                                                        <Printer className="w-3.5 h-3.5" />
                                                    </Link>
                                                    <Link
                                                        href={`/accounting/transactions/${transaction.id}`}
                                                        className="p-1.5 text-gray-500 hover:text-emerald-600 hover:bg-emerald-50 rounded"
                                                        title="View"
                                                    >
                                                        <Eye className="w-3.5 h-3.5" />
                                                    </Link>
                                                    <Link
                                                        href={`/accounting/transactions/${transaction.id}/edit`}
                                                        className="p-1.5 text-gray-500 hover:text-blue-600 hover:bg-blue-50 rounded"
                                                        title="Edit"
                                                    >
                                                        <Pencil className="w-3.5 h-3.5" />
                                                    </Link>
                                                    <button
                                                        type="button"
                                                        onClick={() => handleDelete(transaction.id, transaction.transaction_number)}
                                                        className="p-1.5 text-gray-500 hover:text-red-600 hover:bg-red-50 rounded cursor-pointer"
                                                        title="Delete"
                                                    >
                                                        <Trash2 className="w-3.5 h-3.5" />
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                    {transactions.data.length === 0 && (
                        <div className="hidden md:block text-center py-12">
                            <DollarSign className="w-10 h-10 text-gray-300 mx-auto mb-2" />
                            <p className="text-sm text-gray-500">No transactions found</p>
                        </div>
                    )}
                </div>

                <IndexPagination
                    links={transactions.links}
                    from={transactions.from ?? undefined}
                    to={transactions.to ?? undefined}
                    total={transactions.total}
                    lastPage={transactions.last_page}
                />
            </div>
        </AuthenticatedLayout>
    );
}
