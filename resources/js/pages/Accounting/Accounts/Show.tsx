import { bdDateLabel } from '@/utils/datetime';
import React from 'react';
import { Head, Link } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import Button from '@/Components/Button';
import Badge from '@/Components/Badge';
import {
    ArrowLeft,
    Edit,
    TrendingUp,
    TrendingDown,
    ArrowRightLeft,
    Calendar,
    Plus,
    Printer,
    Eye,
    Landmark,
    Banknote,
    Smartphone,
} from 'lucide-react';
import { formatCurrency } from '@/lib/formatCurrency';
import { Account, Transaction } from '@/types/accounting';

interface ShowProps {
    account: Account & { transactions: (Transaction & Record<string, any>)[] };
    stats: {
        total_income: number;
        total_expense: number;
        transfers_in: number;
        transfers_out: number;
    };
}

export default function Show({ account, stats }: ShowProps) {
    const formatDate = (date: string) =>
        bdDateLabel(date, 'en-GB', {
            year: 'numeric',
            month: 'short',
            day: 'numeric',
        });

    const resolveCategory = (t: Transaction & Record<string, any>) => {
        if (t.type === 'income') {
            return t.income_category?.name ?? t.incomeCategory?.name ?? '—';
        }
        if (t.type === 'expense') {
            return t.expense_category?.name ?? t.expenseCategory?.name ?? '—';
        }
        if (t.type === 'transfer') {
            const target = t.transfer_to_account?.account_name ?? t.transferToAccount?.account_name;
            return target ? `Transfer → ${target}` : 'Transfer';
        }
        if (t.type === 'asset_purchase') {
            return 'Fixed Assets';
        }
        return '—';
    };

    const TypeIcon =
        account.account_type === 'bank'
            ? Landmark
            : account.account_type === 'mobile_banking'
              ? Smartphone
              : Banknote;

    return (
        <AuthenticatedLayout>
            <Head title={`Account: ${account.account_name}`} />

            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-3">
                        <div className="p-2.5 rounded-lg bg-emerald-100 text-emerald-700">
                            <TypeIcon className="w-5 h-5" />
                        </div>
                        <div>
                            <h1 className="text-xl font-semibold text-gray-900">{account.account_name}</h1>
                            <p className="text-xs text-emerald-700/80 mt-0.5 font-mono">
                                {account.account_number} · Account Ledger & Transaction History
                            </p>
                        </div>
                    </div>
                    <div className="flex items-center gap-2">
                        <Link href={`/accounting/transactions/create?account_id=${account.id}`}>
                            <Button size="sm" variant="outline" icon={<Plus className="w-4 h-4" />}>
                                New Transaction
                            </Button>
                        </Link>
                        <Link href={`/accounting/accounts/${account.id}/edit`}>
                            <Button size="sm" icon={<Edit className="w-4 h-4" />}>
                                Edit
                            </Button>
                        </Link>
                        <Link href="/accounting/accounts">
                            <Button variant="outline" size="sm" icon={<ArrowLeft className="w-4 h-4" />}>
                                Back
                            </Button>
                        </Link>
                    </div>
                </div>

                {/* Account Summary */}
                <div className="bg-white rounded-lg border border-emerald-100 shadow-sm p-4">
                    <div className="grid grid-cols-2 sm:grid-cols-5 gap-4">
                        <div>
                            <p className="text-xs text-gray-500 mb-1">Account Number</p>
                            <p className="text-sm font-semibold text-gray-900 font-mono">{account.account_number}</p>
                        </div>
                        <div>
                            <p className="text-xs text-gray-500 mb-1">Account Type</p>
                            <Badge variant="info" className="capitalize">
                                {account.account_type.replace('_', ' ')}
                            </Badge>
                        </div>
                        <div>
                            <p className="text-xs text-gray-500 mb-1">Opening Balance</p>
                            <p className="text-sm font-semibold text-gray-700 font-mono">
                                ৳{formatCurrency(account.opening_balance)}
                            </p>
                        </div>
                        <div>
                            <p className="text-xs text-gray-500 mb-1">Current Balance</p>
                            <p className="text-lg font-bold text-emerald-700 font-mono">
                                ৳{formatCurrency(account.current_balance)}
                            </p>
                        </div>
                        <div>
                            <p className="text-xs text-gray-500 mb-1">Status</p>
                            <Badge variant={account.status === 'active' ? 'success' : 'default'} className="capitalize">
                                {account.status}
                            </Badge>
                        </div>
                    </div>

                    {(account.bank_name || account.branch || account.description) && (
                        <div className="mt-4 pt-4 border-t border-gray-100 grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                            {account.bank_name && (
                                <div>
                                    <p className="text-gray-500 mb-0.5">Bank / Service</p>
                                    <p className="font-medium text-gray-900">{account.bank_name}</p>
                                </div>
                            )}
                            {account.branch && (
                                <div>
                                    <p className="text-gray-500 mb-0.5">Branch</p>
                                    <p className="font-medium text-gray-900">{account.branch}</p>
                                </div>
                            )}
                            {account.description && (
                                <div>
                                    <p className="text-gray-500 mb-0.5">Description</p>
                                    <p className="text-gray-700">{account.description}</p>
                                </div>
                            )}
                        </div>
                    )}
                </div>

                {/* Stats Grid */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <div className="bg-white rounded-lg border border-emerald-100 border-l-4 border-l-green-500 shadow-sm px-3.5 py-3 flex items-center gap-3">
                        <div className="p-2 rounded-lg bg-green-100 text-green-700">
                            <TrendingUp className="w-4 h-4" />
                        </div>
                        <div>
                            <p className="text-xs text-gray-500">Total Income</p>
                            <p className="text-base font-bold text-gray-900 font-mono">৳{formatCurrency(stats.total_income)}</p>
                        </div>
                    </div>

                    <div className="bg-white rounded-lg border border-emerald-100 border-l-4 border-l-red-500 shadow-sm px-3.5 py-3 flex items-center gap-3">
                        <div className="p-2 rounded-lg bg-red-50 text-red-700">
                            <TrendingDown className="w-4 h-4" />
                        </div>
                        <div>
                            <p className="text-xs text-gray-500">Total Expense</p>
                            <p className="text-base font-bold text-gray-900 font-mono">৳{formatCurrency(stats.total_expense)}</p>
                        </div>
                    </div>

                    <div className="bg-white rounded-lg border border-emerald-100 border-l-4 border-l-blue-500 shadow-sm px-3.5 py-3 flex items-center gap-3">
                        <div className="p-2 rounded-lg bg-blue-50 text-blue-700">
                            <ArrowRightLeft className="w-4 h-4" />
                        </div>
                        <div>
                            <p className="text-xs text-gray-500">Transfers In</p>
                            <p className="text-base font-bold text-gray-900 font-mono">৳{formatCurrency(stats.transfers_in)}</p>
                        </div>
                    </div>

                    <div className="bg-white rounded-lg border border-emerald-100 border-l-4 border-l-purple-500 shadow-sm px-3.5 py-3 flex items-center gap-3">
                        <div className="p-2 rounded-lg bg-purple-50 text-purple-700">
                            <ArrowRightLeft className="w-4 h-4" />
                        </div>
                        <div>
                            <p className="text-xs text-gray-500">Transfers Out</p>
                            <p className="text-base font-bold text-gray-900 font-mono">৳{formatCurrency(stats.transfers_out)}</p>
                        </div>
                    </div>
                </div>

                {/* Recent Transactions */}
                <div className="bg-white rounded-lg border border-emerald-100 shadow-sm overflow-hidden">
                    <div className="px-4 py-3 border-b border-emerald-100 bg-emerald-50/40 flex items-center justify-between">
                        <h2 className="text-sm font-semibold text-gray-900">Recent Transactions (Last 50)</h2>
                        <Link
                            href={`/accounting/transactions?account_id=${account.id}`}
                            className="text-xs font-medium text-emerald-700 hover:underline"
                        >
                            View all in Transactions →
                        </Link>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-gray-200">
                            <thead className="bg-emerald-50/70">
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
                                        Category / Details
                                    </th>
                                    <th className="px-4 py-2.5 text-right text-[11px] font-medium text-gray-500 uppercase tracking-wider">
                                        Amount
                                    </th>
                                    <th className="px-4 py-2.5 text-right text-[11px] font-medium text-gray-500 uppercase tracking-wider w-24">
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-200">
                                {account.transactions && account.transactions.length > 0 ? (
                                    account.transactions.map((transaction) => (
                                        <tr key={transaction.id} className="hover:bg-gray-50/80">
                                            <td className="px-4 py-3 text-sm font-medium font-mono text-gray-900">
                                                <Link
                                                    href={`/accounting/transactions/${transaction.id}`}
                                                    className="hover:text-emerald-700 hover:underline"
                                                >
                                                    {transaction.transaction_number}
                                                </Link>
                                            </td>
                                            <td className="px-4 py-3 text-xs text-gray-600">
                                                <span className="inline-flex items-center gap-1">
                                                    <Calendar className="w-3.5 h-3.5 text-gray-400" />
                                                    {formatDate(transaction.transaction_date)}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge
                                                    variant={
                                                        transaction.type === 'income'
                                                            ? 'success'
                                                            : transaction.type === 'expense'
                                                              ? 'danger'
                                                              : 'info'
                                                    }
                                                    className="capitalize"
                                                >
                                                    {transaction.type.replace('_', ' ')}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 text-xs text-gray-700">
                                                <p className="font-medium">{resolveCategory(transaction)}</p>
                                                {transaction.description && (
                                                    <p className="text-[11px] text-gray-500 truncate max-w-[260px]">
                                                        {transaction.description}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <span
                                                    className={`text-sm font-semibold font-mono ${
                                                        transaction.type === 'income'
                                                            ? 'text-green-600'
                                                            : transaction.type === 'expense' || transaction.type === 'asset_purchase'
                                                              ? 'text-red-600'
                                                              : 'text-blue-600'
                                                    }`}
                                                >
                                                    {transaction.type === 'expense' || transaction.type === 'asset_purchase'
                                                        ? '-'
                                                        : '+'}
                                                    ৳{formatCurrency(transaction.amount)}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <div className="flex items-center justify-end gap-1">
                                                    <Link
                                                        href={`/accounting/transactions/${transaction.id}/voucher`}
                                                        className="p-1.5 text-gray-500 hover:text-emerald-700 hover:bg-emerald-50 rounded"
                                                        title="Print Voucher"
                                                    >
                                                        <Printer className="w-3.5 h-3.5" />
                                                    </Link>
                                                    <Link
                                                        href={`/accounting/transactions/${transaction.id}`}
                                                        className="p-1.5 text-gray-500 hover:text-gray-800 hover:bg-gray-100 rounded"
                                                        title="View"
                                                    >
                                                        <Eye className="w-3.5 h-3.5" />
                                                    </Link>
                                                </div>
                                            </td>
                                        </tr>
                                    ))
                                ) : (
                                    <tr>
                                        <td colSpan={6} className="px-4 py-10 text-center text-sm text-gray-500">
                                            No transactions found for this account
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
