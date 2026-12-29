import { bdDateLabel } from '@/utils/datetime';
import React from 'react';
import { Head, Link } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import Button from '@/Components/Button';
import Badge from '@/Components/Badge';
import { ArrowLeft, Calendar, User, Pencil, Printer } from 'lucide-react';
import { formatCurrency } from '@/lib/formatCurrency';
import { Transaction } from '@/types/accounting';

interface ShowProps {
    transaction: Transaction & Record<string, any>;
}

export default function Show({ transaction }: ShowProps) {
    const formatDate = (date: string) =>
        bdDateLabel(date, 'en-GB', {
            year: 'numeric',
            month: 'long',
            day: 'numeric',
        });

    const voucherTitle =
        transaction.type === 'income'
            ? 'Credit / Receipt Voucher'
            : transaction.type === 'expense'
              ? 'Debit / Payment Voucher'
              : transaction.type === 'transfer'
                ? 'Contra / Transfer Voucher'
                : 'Asset Voucher';

    const category = transaction.income_category ?? transaction.incomeCategory ?? transaction.expense_category ?? transaction.expenseCategory;
    const transferTo = transaction.transfer_to_account ?? transaction.transferToAccount;

    return (
        <AuthenticatedLayout>
            <Head title={`Transaction: ${transaction.transaction_number}`} />

            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h1 className="text-xl font-semibold text-gray-900">Transaction Details</h1>
                        <p className="text-xs text-emerald-700/80 mt-0.5 font-mono">
                            {transaction.transaction_number} · {voucherTitle}
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <Link href={`/accounting/transactions/${transaction.id}/voucher`}>
                            <Button size="sm" icon={<Printer className="w-4 h-4" />}>
                                Print Voucher
                            </Button>
                        </Link>
                        <Link href={`/accounting/transactions/${transaction.id}/edit`}>
                            <Button variant="outline" size="sm" icon={<Pencil className="w-4 h-4" />}>
                                Edit
                            </Button>
                        </Link>
                        <Link href="/accounting/transactions">
                            <Button variant="outline" size="sm" icon={<ArrowLeft className="w-4 h-4" />}>
                                Back
                            </Button>
                        </Link>
                    </div>
                </div>

                <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
                    {/* Main Info */}
                    <div className="lg:col-span-2 space-y-4">
                        <div className="bg-white rounded-lg border border-emerald-100 shadow-sm p-5">
                            <h2 className="text-sm font-semibold text-gray-900 mb-4 border-b border-gray-100 pb-2">
                                Transaction Information
                            </h2>
                            <div className="grid grid-cols-2 sm:grid-cols-3 gap-5">
                                <div>
                                    <p className="text-xs text-gray-500 mb-1">Voucher / TXN Number</p>
                                    <p className="text-sm font-semibold font-mono text-gray-900">
                                        {transaction.transaction_number}
                                    </p>
                                </div>
                                <div>
                                    <p className="text-xs text-gray-500 mb-1">Type</p>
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
                                </div>
                                <div>
                                    <p className="text-xs text-gray-500 mb-1">Amount</p>
                                    <p
                                        className={`text-xl font-bold font-mono ${
                                            transaction.type === 'income'
                                                ? 'text-green-600'
                                                : transaction.type === 'expense'
                                                  ? 'text-red-600'
                                                  : 'text-blue-600'
                                        }`}
                                    >
                                        {transaction.type === 'expense' ? '-' : transaction.type === 'income' ? '+' : ''}৳
                                        {formatCurrency(transaction.amount)}
                                    </p>
                                </div>
                                <div>
                                    <p className="text-xs text-gray-500 mb-1">Transaction Date</p>
                                    <div className="flex items-center gap-1.5 text-sm text-gray-900">
                                        <Calendar className="w-3.5 h-3.5 text-gray-400" />
                                        {formatDate(transaction.transaction_date)}
                                    </div>
                                </div>
                                <div>
                                    <p className="text-xs text-gray-500 mb-1">Payment Method</p>
                                    <p className="text-sm font-medium text-gray-900 capitalize">
                                        {transaction.payment_method ? transaction.payment_method.replace('_', ' ') : '—'}
                                    </p>
                                </div>
                                <div>
                                    <p className="text-xs text-gray-500 mb-1">Reference Number</p>
                                    <p className="text-sm font-mono text-gray-900">
                                        {transaction.reference_number || '—'}
                                    </p>
                                </div>
                            </div>
                        </div>

                        {/* Account Details */}
                        <div className="bg-white rounded-lg border border-emerald-100 shadow-sm p-5">
                            <h2 className="text-sm font-semibold text-gray-900 mb-4 border-b border-gray-100 pb-2">
                                Account Details
                            </h2>
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <p className="text-xs text-gray-500 mb-1">
                                        {transaction.type === 'transfer' ? 'From Account' : 'Account'}
                                    </p>
                                    <Link
                                        href={`/accounting/accounts/${transaction.account_id}`}
                                        className="text-sm font-semibold text-emerald-700 hover:underline"
                                    >
                                        {transaction.account?.account_name}
                                    </Link>
                                    <p className="text-xs text-gray-500 font-mono">{transaction.account?.account_number}</p>
                                </div>

                                {transaction.type === 'transfer' && transferTo && (
                                    <div>
                                        <p className="text-xs text-gray-500 mb-1">To Account</p>
                                        <Link
                                            href={`/accounting/accounts/${transferTo.id}`}
                                            className="text-sm font-semibold text-blue-700 hover:underline"
                                        >
                                            {transferTo.account_name}
                                        </Link>
                                        <p className="text-xs text-gray-500 font-mono">{transferTo.account_number}</p>
                                    </div>
                                )}
                            </div>
                        </div>

                        {/* Category & Description */}
                        {(category || transaction.description) && (
                            <div className="bg-white rounded-lg border border-emerald-100 shadow-sm p-5 space-y-4">
                                {category && (
                                    <div>
                                        <p className="text-xs text-gray-500 mb-1">Category / Head of Account</p>
                                        <p className="text-sm font-semibold text-gray-900">
                                            {category.name}{' '}
                                            {category.code && (
                                                <span className="text-xs font-mono text-gray-500">({category.code})</span>
                                            )}
                                        </p>
                                    </div>
                                )}
                                {transaction.description && (
                                    <div>
                                        <p className="text-xs text-gray-500 mb-1">Description / Narration</p>
                                        <p className="text-sm text-gray-700 whitespace-pre-line">{transaction.description}</p>
                                    </div>
                                )}
                            </div>
                        )}
                    </div>

                    {/* Sidebar */}
                    <div className="space-y-4">
                        <div className="bg-white rounded-lg border border-emerald-100 shadow-sm p-5">
                            <h2 className="text-sm font-semibold text-gray-900 mb-3">Recorded By</h2>
                            <div className="flex items-center gap-3">
                                <div className="w-9 h-9 bg-emerald-100 text-emerald-700 rounded-full flex items-center justify-center">
                                    <User className="w-4 h-4" />
                                </div>
                                <div>
                                    <p className="text-sm font-semibold text-gray-900">{transaction.creator?.name ?? 'System'}</p>
                                    <p className="text-xs text-gray-500">{transaction.creator?.email ?? ''}</p>
                                </div>
                            </div>
                            <div className="mt-3 pt-3 border-t border-gray-100 text-xs text-gray-500">
                                Created: {formatDate(transaction.created_at)}
                            </div>
                        </div>

                        <div className="bg-emerald-50/50 rounded-lg border border-emerald-200 p-5 space-y-3">
                            <h2 className="text-sm font-semibold text-gray-900">Voucher Summary</h2>
                            <div className="flex items-center justify-between text-xs">
                                <span className="text-gray-600">Voucher Type</span>
                                <span className="font-medium text-gray-900">{voucherTitle}</span>
                            </div>
                            <div className="flex items-center justify-between text-xs">
                                <span className="text-gray-600">Status</span>
                                <Badge variant="success">Posted</Badge>
                            </div>
                            <div className="pt-3 border-t border-emerald-200 flex items-center justify-between">
                                <span className="text-xs font-semibold text-gray-900">Total Amount</span>
                                <span className="text-lg font-bold font-mono text-emerald-700">
                                    ৳{formatCurrency(transaction.amount)}
                                </span>
                            </div>
                            <Link href={`/accounting/transactions/${transaction.id}/voucher`} className="block pt-1">
                                <Button size="sm" className="w-full justify-center" icon={<Printer className="w-4 h-4" />}>
                                    Print Official Voucher
                                </Button>
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
