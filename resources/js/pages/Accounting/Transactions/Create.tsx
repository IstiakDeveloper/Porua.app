import { useFinancialPostingDate } from '@/hooks/useFinancialPostingDate';
import React, { FormEvent, useMemo, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import Button from '@/Components/Button';
import Input from '@/Components/Input';
import Card from '@/Components/Card';
import ComboSelect from '@/Components/ComboSelect';
import {
    Save,
    ArrowLeft,
    ArrowDownLeft,
    ArrowUpRight,
    ArrowLeftRight,
    Printer,
    AlertTriangle,
    Wallet,
} from 'lucide-react';
import { formatCurrency } from '@/lib/formatCurrency';
import { Account, IncomeCategory, ExpenseCategory } from '@/types/accounting';

interface CreateProps {
    accounts: Account[];
    incomeCategories: IncomeCategory[];
    expenseCategories: ExpenseCategory[];
    defaults?: {
        type?: 'income' | 'expense' | 'transfer';
        account_id?: string | null;
    };
}

const TRANSACTION_TYPES = [
    {
        value: 'income' as const,
        label: 'Income',
        voucher: 'Credit / Receipt Voucher',
        desc: 'Money received into account',
        icon: ArrowDownLeft,
        activeClass: 'border-green-500 bg-green-50/70 ring-1 ring-green-500',
        iconClass: 'bg-green-600 text-white',
        textClass: 'text-green-900',
    },
    {
        value: 'expense' as const,
        label: 'Expense',
        voucher: 'Debit / Payment Voucher',
        desc: 'Money paid out from account',
        icon: ArrowUpRight,
        activeClass: 'border-red-500 bg-red-50/70 ring-1 ring-red-500',
        iconClass: 'bg-red-600 text-white',
        textClass: 'text-red-900',
    },
    {
        value: 'transfer' as const,
        label: 'Transfer',
        voucher: 'Contra Voucher',
        desc: 'Move funds between accounts',
        icon: ArrowLeftRight,
        activeClass: 'border-blue-500 bg-blue-50/70 ring-1 ring-blue-500',
        iconClass: 'bg-blue-600 text-white',
        textClass: 'text-blue-900',
    },
];

const PAYMENT_METHODS = [
    { value: 'cash', label: 'Cash' },
    { value: 'bank_transfer', label: 'Bank Transfer' },
    { value: 'cheque', label: 'Cheque' },
    { value: 'mobile_banking', label: 'Mobile Banking' },
    { value: 'online', label: 'Online / Card' },
];

export default function Create({ accounts, incomeCategories, expenseCategories, defaults }: CreateProps) {
    const postingDate = useFinancialPostingDate();
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const primeBankAccount = accounts.find(
        (a) => /prime\s*bank/i.test(a.account_name) || /prime\s*bank/i.test(a.bank_name ?? '')
    );

    const defaultAccountId =
        defaults?.account_id && accounts.some((a) => String(a.id) === String(defaults.account_id))
            ? String(defaults.account_id)
            : primeBankAccount?.id
              ? String(primeBankAccount.id)
              : accounts[0]?.id
                ? String(accounts[0].id)
                : '';

    const [formData, setFormData] = useState({
        type: (defaults?.type ?? 'income') as 'income' | 'expense' | 'transfer',
        account_id: defaultAccountId,
        income_category_id: incomeCategories.length > 0 ? String(incomeCategories[0].id) : '',
        expense_category_id: expenseCategories.length > 0 ? String(expenseCategories[0].id) : '',
        transfer_to_account_id: '',
        amount: '',
        transaction_date: postingDate.today,
        payment_method: 'cash',
        reference_number: '',
        description: '',
    });

    const selectedAccount = useMemo(
        () => accounts.find((a) => String(a.id) === String(formData.account_id)),
        [accounts, formData.account_id]
    );

    const selectedTransferAccount = useMemo(
        () => accounts.find((a) => String(a.id) === String(formData.transfer_to_account_id)),
        [accounts, formData.transfer_to_account_id]
    );

    const numericAmount = Number(formData.amount) || 0;
    const sourceCurrent = Number(selectedAccount?.current_balance ?? 0);
    const sourceProjected =
        formData.type === 'income' ? sourceCurrent + numericAmount : sourceCurrent - numericAmount;
    const destCurrent = Number(selectedTransferAccount?.current_balance ?? 0);
    const destProjected = destCurrent + numericAmount;

    const isOverdraft =
        (formData.type === 'expense' || formData.type === 'transfer') &&
        numericAmount > 0 &&
        sourceProjected < 0;

    const submitTransaction = (printVoucher: boolean) => {
        setIsSubmitting(true);
        router.post(
            '/accounting/transactions',
            { ...formData, print_voucher: printVoucher },
            {
                onError: (err) => {
                    setErrors(err as Record<string, string>);
                    setIsSubmitting(false);
                },
                onSuccess: () => {
                    setIsSubmitting(false);
                },
            }
        );
    };

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        submitTransaction(false);
    };

    return (
        <AuthenticatedLayout>
            <Head title="New Transaction" />

            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h1 className="text-xl font-semibold text-gray-900">New Transaction</h1>
                        <p className="text-xs text-emerald-700/80 mt-0.5">
                            Record income, expense, or account-to-account transfer
                        </p>
                    </div>
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => router.visit('/accounting/transactions')}
                        icon={<ArrowLeft className="w-4 h-4" />}
                    >
                        Back
                    </Button>
                </div>

                <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
                    {/* Main Form */}
                    <Card className="lg:col-span-2 border-emerald-100">
                        <form onSubmit={handleSubmit} className="space-y-5">
                            {/* Segmented Transaction Type */}
                            <div>
                                <label className="block text-xs font-semibold uppercase tracking-wider text-gray-500 mb-2">
                                    1. Select Transaction Type <span className="text-red-500">*</span>
                                </label>
                                <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                    {TRANSACTION_TYPES.map((opt) => {
                                        const Icon = opt.icon;
                                        const active = formData.type === opt.value;
                                        return (
                                            <button
                                                key={opt.value}
                                                type="button"
                                                onClick={() =>
                                                    setFormData((prev) => ({
                                                        ...prev,
                                                        type: opt.value,
                                                        transfer_to_account_id:
                                                            opt.value === 'transfer' ? prev.transfer_to_account_id : '',
                                                    }))
                                                }
                                                className={`text-left p-3 rounded-lg border transition-all cursor-pointer flex items-start gap-2.5 ${
                                                    active
                                                        ? opt.activeClass
                                                        : 'border-gray-200 hover:border-gray-300 bg-white'
                                                }`}
                                            >
                                                <div
                                                    className={`p-1.5 rounded-md shrink-0 ${
                                                        active ? opt.iconClass : 'bg-gray-100 text-gray-600'
                                                    }`}
                                                >
                                                    <Icon className="w-4 h-4" />
                                                </div>
                                                <div>
                                                    <p className={`text-sm font-semibold ${active ? opt.textClass : 'text-gray-900'}`}>
                                                        {opt.label}
                                                    </p>
                                                    <p className="text-[11px] text-gray-500 leading-tight mt-0.5">
                                                        {opt.desc}
                                                    </p>
                                                </div>
                                            </button>
                                        );
                                    })}
                                </div>
                                {errors.type && <p className="mt-1 text-xs text-red-600">{errors.type}</p>}
                            </div>

                            {/* Account & Category / Destination */}
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4 pt-2 border-t border-gray-100">
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 mb-1.5">
                                        {formData.type === 'transfer' ? 'From Account' : 'Account'}{' '}
                                        <span className="text-red-500">*</span>
                                    </label>
                                    <ComboSelect
                                        value={formData.account_id ? String(formData.account_id) : ''}
                                        onChange={(val) => {
                                            const next = val ?? '';
                                            setFormData((prev) => ({
                                                ...prev,
                                                account_id: next,
                                                transfer_to_account_id:
                                                    prev.type === 'transfer' && prev.transfer_to_account_id === next
                                                        ? ''
                                                        : prev.transfer_to_account_id,
                                            }));
                                        }}
                                        items={accounts.map((account) => ({
                                            value: String(account.id),
                                            label: `${account.account_name} (৳${formatCurrency(account.current_balance)})`,
                                        }))}
                                        placeholder="Select Account"
                                        clearable={false}
                                        required
                                    />
                                    {errors.account_id && <p className="mt-1 text-xs text-red-600">{errors.account_id}</p>}
                                </div>

                                {formData.type === 'income' && (
                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 mb-1.5">
                                            Income Category <span className="text-red-500">*</span>
                                        </label>
                                        <ComboSelect
                                            value={formData.income_category_id ? String(formData.income_category_id) : ''}
                                            onChange={(val) => setFormData({ ...formData, income_category_id: val ?? '' })}
                                            items={incomeCategories.map((category) => ({
                                                value: String(category.id),
                                                label: category.name,
                                            }))}
                                            placeholder="Select Income Category"
                                            required
                                        />
                                        {errors.income_category_id && (
                                            <p className="mt-1 text-xs text-red-600">{errors.income_category_id}</p>
                                        )}
                                    </div>
                                )}

                                {formData.type === 'expense' && (
                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 mb-1.5">
                                            Expense Category <span className="text-red-500">*</span>
                                        </label>
                                        <ComboSelect
                                            value={formData.expense_category_id ? String(formData.expense_category_id) : ''}
                                            onChange={(val) => setFormData({ ...formData, expense_category_id: val ?? '' })}
                                            items={expenseCategories.map((category) => ({
                                                value: String(category.id),
                                                label: category.name,
                                            }))}
                                            placeholder="Select Expense Category"
                                            required
                                        />
                                        {errors.expense_category_id && (
                                            <p className="mt-1 text-xs text-red-600">{errors.expense_category_id}</p>
                                        )}
                                    </div>
                                )}

                                {formData.type === 'transfer' && (
                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 mb-1.5">
                                            Transfer To Account <span className="text-red-500">*</span>
                                        </label>
                                        <ComboSelect
                                            value={formData.transfer_to_account_id ? String(formData.transfer_to_account_id) : ''}
                                            onChange={(val) => setFormData({ ...formData, transfer_to_account_id: val ?? '' })}
                                            items={accounts
                                                .filter((a) => String(a.id) !== String(formData.account_id))
                                                .map((account) => ({
                                                    value: String(account.id),
                                                    label: `${account.account_name} (৳${formatCurrency(account.current_balance)})`,
                                                }))}
                                            placeholder="Select Destination Account"
                                            required
                                        />
                                        {errors.transfer_to_account_id && (
                                            <p className="mt-1 text-xs text-red-600">{errors.transfer_to_account_id}</p>
                                        )}
                                    </div>
                                )}

                                <Input
                                    label="Amount (৳)"
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    value={formData.amount}
                                    onChange={(e) => setFormData({ ...formData, amount: e.target.value })}
                                    error={errors.amount}
                                    required
                                    placeholder="0.00"
                                />

                                <Input
                                    label="Transaction Date"
                                    type="date"
                                    {...postingDate.inputProps}
                                    value={formData.transaction_date}
                                    onChange={(e) => setFormData({ ...formData, transaction_date: e.target.value })}
                                    error={errors.transaction_date}
                                    required
                                />

                                <div>
                                    <label className="block text-sm font-medium text-gray-700 mb-1.5">
                                        Payment Method
                                    </label>
                                    <ComboSelect
                                        value={formData.payment_method}
                                        onChange={(val) => setFormData({ ...formData, payment_method: val ?? '' })}
                                        items={PAYMENT_METHODS}
                                        placeholder="Select Method"
                                    />
                                    {errors.payment_method && (
                                        <p className="mt-1 text-xs text-red-600">{errors.payment_method}</p>
                                    )}
                                </div>

                                <Input
                                    label="Reference / Cheque No."
                                    value={formData.reference_number}
                                    onChange={(e) => setFormData({ ...formData, reference_number: e.target.value })}
                                    error={errors.reference_number}
                                    placeholder="Cheque / Receipt / Txn ID (optional)"
                                />
                            </div>

                            <div>
                                <label className="block text-sm font-medium text-gray-700 mb-1.5">
                                    Description / Narration
                                </label>
                                <textarea
                                    value={formData.description}
                                    onChange={(e) => setFormData({ ...formData, description: e.target.value })}
                                    rows={3}
                                    className="w-full text-sm px-3 py-2 border border-gray-300 rounded-lg focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500"
                                    placeholder="Purpose of transaction, payee/payer details..."
                                />
                                {errors.description && <p className="mt-1 text-xs text-red-600">{errors.description}</p>}
                            </div>

                            <div className="flex flex-wrap items-center gap-2.5 pt-4 border-t border-gray-200">
                                <Button
                                    type="submit"
                                    size="sm"
                                    loading={isSubmitting}
                                    icon={<Save className="w-4 h-4" />}
                                >
                                    Save Transaction
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    loading={isSubmitting}
                                    onClick={() => submitTransaction(true)}
                                    icon={<Printer className="w-4 h-4" />}
                                >
                                    Save & Print Voucher
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => router.visit('/accounting/transactions')}
                                    disabled={isSubmitting}
                                >
                                    Cancel
                                </Button>
                            </div>
                        </form>
                    </Card>

                    {/* Live Impact Preview */}
                    <div className="space-y-4">
                        <div className="bg-white rounded-lg border border-emerald-100 shadow-sm p-4 space-y-4">
                            <div className="flex items-center justify-between border-b border-gray-100 pb-3">
                                <div className="flex items-center gap-2">
                                    <Wallet className="w-4 h-4 text-emerald-600" />
                                    <h2 className="text-sm font-semibold text-gray-900">Balance Impact Preview</h2>
                                </div>
                                <span className="text-[11px] font-medium px-2 py-0.5 rounded bg-emerald-50 text-emerald-700">
                                    {TRANSACTION_TYPES.find((t) => t.value === formData.type)?.voucher}
                                </span>
                            </div>

                            {selectedAccount ? (
                                <div className="space-y-3">
                                    <div className="p-3 rounded-lg bg-slate-50 border border-slate-200/70 space-y-2">
                                        <p className="text-xs font-semibold text-gray-800">{selectedAccount.account_name}</p>
                                        <div className="flex items-center justify-between text-xs text-gray-600">
                                            <span>Current Balance</span>
                                            <span className="font-mono font-medium text-gray-900">
                                                ৳{formatCurrency(sourceCurrent)}
                                            </span>
                                        </div>
                                        {numericAmount > 0 && (
                                            <div className="flex items-center justify-between text-xs">
                                                <span className="text-gray-600">Transaction</span>
                                                <span
                                                    className={`font-mono font-semibold ${
                                                        formData.type === 'income' ? 'text-green-600' : 'text-red-600'
                                                    }`}
                                                >
                                                    {formData.type === 'income' ? '+' : '-'}৳{formatCurrency(numericAmount)}
                                                </span>
                                            </div>
                                        )}
                                        <div className="flex items-center justify-between text-xs pt-2 border-t border-slate-200">
                                            <span className="font-semibold text-gray-800">Projected Balance</span>
                                            <span
                                                className={`font-mono font-bold text-sm ${
                                                    sourceProjected < 0 ? 'text-red-600' : 'text-emerald-700'
                                                }`}
                                            >
                                                ৳{formatCurrency(sourceProjected)}
                                            </span>
                                        </div>
                                    </div>

                                    {formData.type === 'transfer' && selectedTransferAccount && (
                                        <div className="p-3 rounded-lg bg-blue-50/60 border border-blue-200/70 space-y-2">
                                            <p className="text-xs font-semibold text-blue-900">
                                                To: {selectedTransferAccount.account_name}
                                            </p>
                                            <div className="flex items-center justify-between text-xs text-gray-600">
                                                <span>Current Balance</span>
                                                <span className="font-mono font-medium text-gray-900">
                                                    ৳{formatCurrency(destCurrent)}
                                                </span>
                                            </div>
                                            {numericAmount > 0 && (
                                                <div className="flex items-center justify-between text-xs">
                                                    <span className="text-gray-600">Transfer In</span>
                                                    <span className="font-mono font-semibold text-green-600">
                                                        +৳{formatCurrency(numericAmount)}
                                                    </span>
                                                </div>
                                            )}
                                            <div className="flex items-center justify-between text-xs pt-2 border-t border-blue-200">
                                                <span className="font-semibold text-blue-900">Projected Balance</span>
                                                <span className="font-mono font-bold text-sm text-blue-700">
                                                    ৳{formatCurrency(destProjected)}
                                                </span>
                                            </div>
                                        </div>
                                    )}

                                    {isOverdraft && (
                                        <div className="flex items-start gap-2 p-2.5 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-xs">
                                            <AlertTriangle className="w-4 h-4 shrink-0 mt-0.5 text-amber-600" />
                                            <span>
                                                Amount exceeds current balance of <b>{selectedAccount.account_name}</b>.
                                            </span>
                                        </div>
                                    )}
                                </div>
                            ) : (
                                <p className="text-xs text-gray-500">Select an account to preview balance changes.</p>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
