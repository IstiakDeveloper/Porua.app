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
    Edit,
    Trash2,
    Wallet,
    Landmark,
    Banknote,
    Smartphone,
    RefreshCw,
    ArrowLeftRight,
} from 'lucide-react';
import { formatCurrency } from '@/lib/formatCurrency';
import { Account, AccountFilters, AccountingStats, PaginatedData } from '@/types/accounting';

interface IndexProps {
    accounts: PaginatedData<Account>;
    filters?: AccountFilters;
    stats: AccountingStats;
}

const ACCOUNT_TYPE_META: Record<
    Account['account_type'],
    { label: string; badgeClass: string; icon: React.ComponentType<{ className?: string }> }
> = {
    bank: {
        label: 'Bank',
        badgeClass: 'bg-blue-50 text-blue-700 border border-blue-200',
        icon: Landmark,
    },
    cash: {
        label: 'Cash',
        badgeClass: 'bg-emerald-50 text-emerald-700 border border-emerald-200',
        icon: Banknote,
    },
    mobile_banking: {
        label: 'Mobile Banking',
        badgeClass: 'bg-purple-50 text-purple-700 border border-purple-200',
        icon: Smartphone,
    },
};

export default function Index({ accounts, filters, stats }: IndexProps) {
    const [search, setSearch] = useState(filters?.search || '');
    const [type, setType] = useState(filters?.type || '');
    const [status, setStatus] = useState(filters?.status || '');

    const handleFilter = () => {
        router.get(
            '/accounting/accounts',
            {
                search: search || undefined,
                type: type || undefined,
                status: status || undefined,
            },
            { preserveState: true }
        );
    };

    const handleReset = () => {
        setSearch('');
        setType('');
        setStatus('');
        router.get('/accounting/accounts');
    };

    const handleDelete = (id: number, name: string) => {
        if (confirm(`Delete account "${name}"?`)) {
            router.delete(`/accounting/accounts/${id}`);
        }
    };

    return (
        <AuthenticatedLayout>
            <Head title="Accounts" />

            <div className="space-y-4">
                {/* Header */}
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-semibold text-gray-900 flex items-center gap-2">
                            <Wallet className="w-5 h-5 text-emerald-600" />
                            Accounts
                        </h1>
                        <p className="text-xs text-emerald-700/80 mt-0.5">
                            Manage bank, cash & mobile banking accounts ({stats.active_accounts ?? 0} active of{' '}
                            {stats.total_accounts ?? 0})
                        </p>
                    </div>
                    <div className="flex items-center gap-2 w-full sm:w-auto">
                        <Link href="/accounting/transactions/create" className="flex-1 sm:flex-none">
                            <Button
                                variant="outline"
                                size="sm"
                                icon={<ArrowLeftRight className="w-4 h-4" />}
                                className="w-full justify-center"
                            >
                                New Transaction
                            </Button>
                        </Link>
                        <Link href="/accounting/accounts/create" className="flex-1 sm:flex-none">
                            <Button size="sm" icon={<Plus className="w-4 h-4" />} className="w-full justify-center">
                                Create Account
                            </Button>
                        </Link>
                    </div>
                </div>

                {/* KPI Summary Cards */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-3">
                    <div className="col-span-2 lg:col-span-1 bg-white rounded-lg border border-emerald-100 border-l-4 border-l-emerald-500 shadow-sm px-3.5 py-3 flex items-center justify-between gap-3">
                        <div className="flex items-center gap-3">
                            <div className="p-2 rounded-lg bg-emerald-100 text-emerald-700">
                                <Wallet className="w-4 h-4" />
                            </div>
                            <div>
                                <p className="text-[11px] font-medium text-gray-500 uppercase tracking-wide">Total Liquidity</p>
                                <p className="text-base font-bold text-gray-900 font-mono">
                                    ৳{formatCurrency(stats.total_balance ?? 0)}
                                </p>
                            </div>
                        </div>
                        <span className="text-[11px] font-medium px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                            {stats.active_accounts ?? 0} Active
                        </span>
                    </div>

                    <div className="bg-white rounded-lg border border-blue-100 border-l-4 border-l-blue-500 shadow-sm px-3.5 py-3 flex items-center gap-3">
                        <div className="p-2 rounded-lg bg-blue-50 text-blue-700">
                            <Landmark className="w-4 h-4" />
                        </div>
                        <div>
                            <p className="text-[11px] font-medium text-gray-500 uppercase tracking-wide">Bank Accounts</p>
                            <p className="text-sm sm:text-base font-bold text-gray-900 font-mono">
                                ৳{formatCurrency(stats.bank_balance ?? 0)}
                            </p>
                        </div>
                    </div>

                    <div className="bg-white rounded-lg border border-emerald-100 border-l-4 border-l-teal-500 shadow-sm px-3.5 py-3 flex items-center gap-3">
                        <div className="p-2 rounded-lg bg-teal-50 text-teal-700">
                            <Banknote className="w-4 h-4" />
                        </div>
                        <div>
                            <p className="text-[11px] font-medium text-gray-500 uppercase tracking-wide">Cash in Hand</p>
                            <p className="text-sm sm:text-base font-bold text-gray-900 font-mono">
                                ৳{formatCurrency(stats.cash_balance ?? 0)}
                            </p>
                        </div>
                    </div>

                    <div className="col-span-2 lg:col-span-1 bg-white rounded-lg border border-purple-100 border-l-4 border-l-purple-500 shadow-sm px-3.5 py-3 flex items-center gap-3">
                        <div className="p-2 rounded-lg bg-purple-50 text-purple-700">
                            <Smartphone className="w-4 h-4" />
                        </div>
                        <div>
                            <p className="text-[11px] font-medium text-gray-500 uppercase tracking-wide">Mobile Banking</p>
                            <p className="text-sm sm:text-base font-bold text-gray-900 font-mono">
                                ৳{formatCurrency(stats.mobile_balance ?? 0)}
                            </p>
                        </div>
                    </div>
                </div>

                {/* Filters */}
                <div className="bg-white rounded-lg border border-emerald-100 shadow-sm p-3.5">
                    <div className="grid grid-cols-2 sm:flex sm:flex-wrap items-end gap-2.5">
                        <div className="col-span-2 sm:col-span-1 relative w-full sm:w-56">
                            <Search className="w-3.5 h-3.5 text-gray-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                            <input
                                type="text"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                onKeyDown={(e) => e.key === 'Enter' && handleFilter()}
                                placeholder="Search name or number..."
                                className="text-xs sm:text-sm w-full pl-8 pr-2.5 py-1.5 border border-gray-300 rounded focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500"
                            />
                        </div>
                        <ComboSelect
                            value={type !== undefined && type !== null ? String(type) : ''}
                            onChange={(val) => setType(val ?? '')}
                            placeholder="All Types"
                            size="sm"
                            className="w-full sm:max-w-[150px]"
                            items={[
                                { value: 'bank', label: 'Bank' },
                                { value: 'cash', label: 'Cash' },
                                { value: 'mobile_banking', label: 'Mobile Banking' },
                            ]}
                        />
                        <ComboSelect
                            value={status !== undefined && status !== null ? String(status) : ''}
                            onChange={(val) => setStatus(val ?? '')}
                            placeholder="All Status"
                            size="sm"
                            className="w-full sm:max-w-[130px]"
                            items={[
                                { value: 'active', label: 'Active' },
                                { value: 'inactive', label: 'Inactive' },
                            ]}
                        />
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

                {/* Accounts List */}
                <div className="bg-white rounded-lg border border-emerald-100 overflow-hidden shadow-sm">
                    {/* Mobile Card Feed (< md) */}
                    <div className="block md:hidden divide-y divide-slate-100">
                        {accounts.data.length > 0 ? (
                            accounts.data.map((account) => {
                                const meta = ACCOUNT_TYPE_META[account.account_type] ?? ACCOUNT_TYPE_META.cash;
                                const TypeIcon = meta.icon;
                                return (
                                    <div key={account.id} className="p-3.5 space-y-2.5 active:bg-slate-50/50 transition-colors">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="flex items-start gap-2.5">
                                                <div className="p-2 rounded-lg bg-slate-100 text-slate-700 shrink-0 mt-0.5">
                                                    <TypeIcon className="w-4 h-4" />
                                                </div>
                                                <div>
                                                    <Link
                                                        href={`/accounting/accounts/${account.id}`}
                                                        className="text-sm font-bold text-gray-900 hover:text-emerald-700"
                                                    >
                                                        {account.account_name}
                                                    </Link>
                                                    <p className="text-[11px] text-gray-500 font-mono mt-0.5">
                                                        {account.account_number}
                                                        {account.bank_name ? ` · ${account.bank_name}` : ''}
                                                        {account.branch ? ` (${account.branch})` : ''}
                                                    </p>
                                                </div>
                                            </div>
                                            <div className="text-right shrink-0">
                                                <span className="font-mono font-bold text-sm text-gray-900 block">
                                                    ৳{formatCurrency(account.current_balance)}
                                                </span>
                                                <span
                                                    className={`inline-flex px-1.5 py-0.5 rounded text-[10px] font-medium capitalize mt-0.5 ${
                                                        account.status === 'active'
                                                            ? 'bg-green-100 text-green-800'
                                                            : 'bg-gray-100 text-gray-600'
                                                    }`}
                                                >
                                                    {account.status}
                                                </span>
                                            </div>
                                        </div>

                                        <div className="flex items-center justify-between pt-1.5 border-t border-slate-100 text-xs">
                                            <span className={`inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-medium ${meta.badgeClass}`}>
                                                <TypeIcon className="w-3 h-3" />
                                                {meta.label}
                                            </span>
                                            <div className="flex items-center gap-1">
                                                <Link
                                                    href={`/accounting/transactions/create?account_id=${account.id}`}
                                                    className="px-2 py-1 text-xs text-blue-700 bg-blue-50 hover:bg-blue-100 rounded inline-flex items-center gap-1"
                                                    title="New Transaction"
                                                >
                                                    <Plus className="w-3 h-3" /> Txn
                                                </Link>
                                                <Link
                                                    href={`/accounting/accounts/${account.id}`}
                                                    className="px-2 py-1 text-xs text-gray-600 bg-gray-100 hover:bg-gray-200 rounded inline-flex items-center gap-1"
                                                >
                                                    <Eye className="w-3 h-3" /> Ledger
                                                </Link>
                                                <Link
                                                    href={`/accounting/accounts/${account.id}/edit`}
                                                    className="px-2 py-1 text-xs text-emerald-700 bg-emerald-50 hover:bg-emerald-100 rounded inline-flex items-center gap-1"
                                                >
                                                    <Edit className="w-3 h-3" />
                                                </Link>
                                                <button
                                                    type="button"
                                                    onClick={() => handleDelete(account.id, account.account_name)}
                                                    className="p-1 text-rose-600 bg-rose-50 hover:bg-rose-100 rounded"
                                                >
                                                    <Trash2 className="w-3.5 h-3.5" />
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                );
                            })
                        ) : (
                            <div className="text-center py-10">
                                <Wallet className="w-8 h-8 text-gray-300 mx-auto mb-2" />
                                <p className="text-xs font-medium text-gray-500">No accounts found</p>
                            </div>
                        )}
                    </div>

                    {/* Desktop Table (>= md) */}
                    <div className="hidden md:block overflow-x-auto">
                        <table className="w-full">
                            <thead className="bg-emerald-50/70 border-b border-emerald-100">
                                <tr>
                                    <th className="px-4 py-2.5 text-left text-[11px] font-medium text-gray-500 uppercase tracking-wider">
                                        Account
                                    </th>
                                    <th className="px-4 py-2.5 text-left text-[11px] font-medium text-gray-500 uppercase tracking-wider">
                                        Number
                                    </th>
                                    <th className="px-4 py-2.5 text-left text-[11px] font-medium text-gray-500 uppercase tracking-wider">
                                        Type
                                    </th>
                                    <th className="px-4 py-2.5 text-left text-[11px] font-medium text-gray-500 uppercase tracking-wider">
                                        Bank / Details
                                    </th>
                                    <th className="px-4 py-2.5 text-right text-[11px] font-medium text-gray-500 uppercase tracking-wider">
                                        Opening
                                    </th>
                                    <th className="px-4 py-2.5 text-right text-[11px] font-medium text-gray-500 uppercase tracking-wider">
                                        Current Balance
                                    </th>
                                    <th className="px-4 py-2.5 text-center text-[11px] font-medium text-gray-500 uppercase tracking-wider">
                                        Status
                                    </th>
                                    <th className="px-4 py-2.5 text-right text-[11px] font-medium text-gray-500 uppercase tracking-wider w-32">
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-200">
                                {accounts.data.map((account) => {
                                    const meta = ACCOUNT_TYPE_META[account.account_type] ?? ACCOUNT_TYPE_META.cash;
                                    const TypeIcon = meta.icon;
                                    return (
                                        <tr key={account.id} className="hover:bg-gray-50/80 transition-colors">
                                            <td className="px-4 py-3">
                                                <Link
                                                    href={`/accounting/accounts/${account.id}`}
                                                    className="text-sm font-semibold text-gray-900 hover:text-emerald-700"
                                                >
                                                    {account.account_name}
                                                </Link>
                                                {account.description && (
                                                    <p className="text-[11px] text-gray-500 truncate max-w-[220px]">
                                                        {account.description}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-xs font-mono text-gray-600">{account.account_number}</td>
                                            <td className="px-4 py-3">
                                                <span
                                                    className={`inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-xs font-medium ${meta.badgeClass}`}
                                                >
                                                    <TypeIcon className="w-3.5 h-3.5" />
                                                    {meta.label}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3 text-xs text-gray-600">
                                                {account.bank_name || '—'}
                                                {account.branch && ` (${account.branch})`}
                                            </td>
                                            <td className="px-4 py-3 text-right text-xs text-gray-500 font-mono">
                                                ৳{formatCurrency(account.opening_balance)}
                                            </td>
                                            <td className="px-4 py-3 text-right text-sm font-bold text-gray-900 font-mono">
                                                ৳{formatCurrency(account.current_balance)}
                                            </td>
                                            <td className="px-4 py-3 text-center">
                                                <span
                                                    className={`inline-flex px-2 py-0.5 rounded text-xs font-medium capitalize ${
                                                        account.status === 'active'
                                                            ? 'bg-green-100 text-green-800'
                                                            : 'bg-gray-100 text-gray-600'
                                                    }`}
                                                >
                                                    {account.status}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <div className="flex items-center justify-end gap-1">
                                                    <Link
                                                        href={`/accounting/transactions/create?account_id=${account.id}`}
                                                        className="p-1.5 text-gray-500 hover:text-blue-600 hover:bg-blue-50 rounded"
                                                        title="New Transaction"
                                                    >
                                                        <Plus className="w-3.5 h-3.5" />
                                                    </Link>
                                                    <Link
                                                        href={`/accounting/accounts/${account.id}`}
                                                        className="p-1.5 text-gray-500 hover:text-emerald-600 hover:bg-emerald-50 rounded"
                                                        title="View Ledger"
                                                    >
                                                        <Eye className="w-3.5 h-3.5" />
                                                    </Link>
                                                    <Link
                                                        href={`/accounting/accounts/${account.id}/edit`}
                                                        className="p-1.5 text-gray-500 hover:text-emerald-600 hover:bg-emerald-50 rounded"
                                                        title="Edit"
                                                    >
                                                        <Edit className="w-3.5 h-3.5" />
                                                    </Link>
                                                    <button
                                                        type="button"
                                                        onClick={() => handleDelete(account.id, account.account_name)}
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
                    {accounts.data.length === 0 && (
                        <div className="hidden md:block text-center py-12">
                            <Wallet className="w-10 h-10 text-gray-300 mx-auto mb-2" />
                            <p className="text-sm text-gray-500">No accounts found</p>
                        </div>
                    )}
                </div>

                <IndexPagination
                    links={accounts.links}
                    from={accounts.from ?? undefined}
                    to={accounts.to ?? undefined}
                    total={accounts.total}
                    lastPage={accounts.last_page}
                />
            </div>
        </AuthenticatedLayout>
    );
}
