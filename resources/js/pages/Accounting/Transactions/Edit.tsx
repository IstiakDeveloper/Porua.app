import { bdDateInput } from '@/utils/datetime';
import { useFinancialPostingDate } from '@/hooks/useFinancialPostingDate';
import React, { FormEvent, useMemo, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import Button from '@/Components/Button';
import Input from '@/Components/Input';
import Card from '@/Components/Card';
import ComboSelect from '@/Components/ComboSelect';
import {
    Save,
    ArrowLeft,
    Pencil,
    ArrowDownLeft,
    ArrowUpRight,
    ArrowLeftRight,
    Printer,
} from 'lucide-react';
import { formatCurrency } from '@/lib/formatCurrency';
import { Account, ExpenseCategory, IncomeCategory, Transaction } from '@/types/accounting';

interface EditProps {
    transaction: Transaction & Record<string, any>;
    accounts: Account[];
    incomeCategories: IncomeCategory[];
    expenseCategories: ExpenseCategory[];
}

const TRANSACTION_TYPES = [
    {
        value: 'income' as const,
        label: 'Income',
        desc: 'Money received into account',
        icon: ArrowDownLeft,
        activeClass: 'border-green-500 bg-green-50/70 ring-1 ring-green-500',
        iconClass: 'bg-green-600 text-white',
        textClass: 'text-green-900',
    },
    {
        value: 'expense' as const,
        label: 'Expense',
        desc: 'Money paid out from account',
        icon: ArrowUpRight,
        activeClass: 'border-red-500 bg-red-50/70 ring-1 ring-red-500',
        iconClass: 'bg-red-600 text-white',
        textClass: 'text-red-900',
    },
    {
        value: 'transfer' as const,
        label: 'Transfer',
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

export default function Edit({ transaction, accounts, incomeCategories, expenseCategories }: EditProps) {
    const postingDate = useFinancialPostingDate();
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const initialAccountId = (transaction.account_id ?? transaction.account?.id ?? '').toString();
    const initialType = (transaction.type ?? 'income') as Transaction['type'];
    const initialIncomeCategoryId = (transaction.income_category_id ?? transaction.incomeCategory?.id ?? '').toString();
    const initialExpenseCategoryId = (transaction.expense_category_id ?? transaction.expenseCategory?.id ?? '').toString();
    const initialTransferToAccountId = (transaction.transfer_to_account_id ?? transaction.transferToAccount?.id ?? '').toString();

    const [formData, setFormData] = useState({
        type: initialType,
        account_id: initialAccountId || (accounts[0]?.id?.toString() ?? ''),
        income_category_id: initialIncomeCategoryId || (incomeCategories[0]?.id?.toString() ?? ''),
        expense_category_id: initialExpenseCategoryId || (expenseCategories[0]?.id?.toString() ?? ''),
        transfer_to_account_id: initialTransferToAccountId || '',
        amount: transaction.amount != null ? String(transaction.amount) : '',
        transaction_date: bdDateInput(transaction.transaction_date),
        payment_method: (transaction.payment_method ?? '') as string,
        reference_number: (transaction.reference_number ?? '') as string,
        description: (transaction.description ?? '') as string,
    });

    const availableTransferAccounts = useMemo(() => {
        const fromId = formData.account_id;
        return accounts.filter((a) => a.id.toString() !== fromId);
    }, [accounts, formData.account_id]);

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        setIsSubmitting(true);

        router.put(`/accounting/transactions/${transaction.id}`, formData, {
            onError: (e) => {
                setErrors(e as Record<string, string>);
                setIsSubmitting(false);
            },
            onSuccess: () => {
                setIsSubmitting(false);
            },
        });
    };

    return (
        <AuthenticatedLayout>
            <Head title={`Edit Transaction: ${transaction.transaction_number ?? ''}`} />

            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h1 className="text-xl font-semibold text-gray-900 flex items-center gap-2">
                            <Pencil className="w-5 h-5 text-emerald-600" />
                            Edit Transaction
                        </h1>
                        <p className="text-xs text-emerald-700/80 mt-0.5 font-mono">{transaction.transaction_number}</p>
                    </div>
                    <div className="flex items-center gap-2">
                        <Link href={`/accounting/transactions/${transaction.id}/voucher`}>
                            <Button variant="outline" size="sm" icon={<Printer className="w-4 h-4" />}>
                                Print Voucher
                            </Button>
                        </Link>
                        <Link href={`/accounting/transactions/${transaction.id}`}>
                            <Button variant="outline" size="sm">
                                View
                            </Button>
                        </Link>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => router.visit('/accounting/transactions')}
                            icon={<ArrowLeft className="w-4 h-4" />}
                        >
                            Back
                        </Button>
                    </div>
                </div>

                <Card className="border-emerald-100">
                    <form onSubmit={handleSubmit} className="space-y-5">
                        {/* Segmented Transaction Type */}
                        <div>
                            <label className="block text-xs font-semibold uppercase tracking-wider text-gray-500 mb-2">
                                Transaction Type <span className="text-red-500">*</span>
                            </label>
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                {TRANSACTION_TYPES.map((opt) => {
                                    const Icon = opt.icon;
                                    const active = formData.type === opt.value;
                                    return (
                                        <button
                                            key={opt.value}
                                            type="button"
                                            onClick={() => {
                                                const nextType = opt.value;
                                                setFormData((prev) => ({
                                                    ...prev,
                                                    type: nextType,
                                                    income_category_id:
                                                        nextType === 'income'
                                                            ? prev.income_category_id || (incomeCategories[0]?.id?.toString() ?? '')
                                                            : '',
                                                    expense_category_id:
                                                        nextType === 'expense'
                                                            ? prev.expense_category_id || (expenseCategories[0]?.id?.toString() ?? '')
                                                            : '',
                                                    transfer_to_account_id: nextType === 'transfer' ? prev.transfer_to_account_id : '',
                                                }));
                                            }}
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
                                                <p className="text-[11px] text-gray-500 leading-tight mt-0.5">{opt.desc}</p>
                                            </div>
                                        </button>
                                    );
                                })}
                            </div>
                            {errors.type && <p className="mt-1 text-xs text-red-600">{errors.type}</p>}
                        </div>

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
                                        placeholder="Select Category"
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
                                        placeholder="Select Category"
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
                                        items={availableTransferAccounts.map((account) => ({
                                            value: String(account.id),
                                            label: `${account.account_name} (৳${formatCurrency(account.current_balance)})`,
                                        }))}
                                        placeholder="Select Account"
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
                                label="Reference Number"
                                value={formData.reference_number}
                                onChange={(e) => setFormData({ ...formData, reference_number: e.target.value })}
                                error={errors.reference_number}
                                placeholder="Cheque / Txn / Ref no (optional)"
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
                                placeholder="Optional transaction description"
                            />
                            {errors.description && <p className="mt-1 text-xs text-red-600">{errors.description}</p>}
                        </div>

                        <div className="flex items-center gap-3 pt-4 border-t border-gray-200">
                            <Button
                                type="submit"
                                size="sm"
                                loading={isSubmitting}
                                icon={<Save className="w-4 h-4" />}
                            >
                                Update Transaction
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
            </div>
        </AuthenticatedLayout>
    );
}
