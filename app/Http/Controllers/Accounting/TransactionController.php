<?php

namespace App\Http\Controllers\Accounting;

use App\Rules\FinancialPostingDate;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ExpenseCategory;
use App\Models\FeeCollection;
use App\Models\IncomeCategory;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class TransactionController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('manage_accounting');

        $transactions = Transaction::with(['account', 'incomeCategory', 'expenseCategory', 'transferToAccount', 'creator'])
            ->when($request->search, fn ($q) => $q->where('transaction_number', 'like', "%{$request->search}%")
                ->orWhere('description', 'like', "%{$request->search}%"))
            ->when($request->type, fn ($q) => $q->where('type', $request->type))
            ->when($request->account_id, fn ($q) => $q->where('account_id', $request->account_id))
            ->when($request->date_from, fn ($q) => $q->whereDate('transaction_date', '>=', $request->date_from))
            ->when($request->date_to, fn ($q) => $q->whereDate('transaction_date', '<=', $request->date_to))
            // Ensure deterministic "most recent first" ordering even when many
            // transactions share the same transaction_date.
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate(50)->withQueryString()
            ->appends($request->only(['search', 'type', 'account_id', 'date_from', 'date_to']));

        $totalIncome = Transaction::where('type', 'income')->sum('amount');
        $totalExpense = Transaction::where('type', 'expense')->sum('amount');

        return Inertia::render('Accounting/Transactions/Index', [
            'transactions' => $transactions,
            'filters' => $request->only(['search', 'type', 'account_id', 'date_from', 'date_to']),
            'accounts' => Account::where('status', 'active')->get(),
            'stats' => [
                'total_income' => $totalIncome,
                'total_expense' => $totalExpense,
                'net' => $totalIncome - $totalExpense,
            ],
        ]);
    }

    public function create(Request $request)
    {
        $this->authorize('manage_accounting');

        return Inertia::render('Accounting/Transactions/Create', [
            'accounts' => Account::where('status', 'active')->get(),
            'incomeCategories' => IncomeCategory::where('status', 'active')->get(),
            'expenseCategories' => ExpenseCategory::where('status', 'active')->get(),
            'defaults' => [
                'type' => in_array($request->query('type'), ['income', 'expense', 'transfer']) ? $request->query('type') : 'income',
                'account_id' => $request->query('account_id'),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('manage_accounting');

        $validated = $request->validate([
            'account_id' => 'required|exists:accounts,id',
            'type' => 'required|in:income,expense,transfer',
            'income_category_id' => 'required_if:type,income|nullable|exists:income_categories,id',
            'expense_category_id' => 'required_if:type,expense|nullable|exists:expense_categories,id',
            'transfer_to_account_id' => 'required_if:type,transfer|nullable|exists:accounts,id',
            'amount' => 'required|numeric|min:0.01',
            'transaction_date' => FinancialPostingDate::rules($request->user()),
            'payment_method' => 'nullable|string|max:255',
            'reference_number' => 'nullable|string|max:255',
            'description' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            // Generate transaction number (including soft-deleted transactions)
            $validated['transaction_number'] = 'TXN-'.date('Ymd').'-'.str_pad(
                Transaction::withTrashed()->whereDate('created_at', today())->count() + 1,
                4,
                '0',
                STR_PAD_LEFT
            );
            $validated['created_by'] = auth()->id();

            $transaction = Transaction::create($validated);

            // Update account balance
            $account = Account::find($validated['account_id']);
            if ($validated['type'] === 'income') {
                $account->increment('current_balance', $validated['amount']);
            } elseif ($validated['type'] === 'expense') {
                $account->decrement('current_balance', $validated['amount']);
            } elseif ($validated['type'] === 'transfer') {
                $account->decrement('current_balance', $validated['amount']);
                Account::find($validated['transfer_to_account_id'])->increment('current_balance', $validated['amount']);
            }

            DB::commit();

            logActivity('create', "Created transaction: {$transaction->transaction_number}", Transaction::class, $transaction->id);

            if ($request->boolean('print_voucher')) {
                return redirect()->route('accounting.transactions.voucher', ['transaction' => $transaction->id, 'autoprint' => 1])
                    ->with('success', 'Transaction created successfully');
            }

            return redirect()->route('accounting.transactions.index')
                ->with('success', 'Transaction created successfully');

        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withInput()->with('error', 'Failed to create transaction: '.$e->getMessage());
        }
    }

    public function show(Transaction $transaction)
    {
        $this->authorize('manage_accounting');

        $transaction->load(['account', 'incomeCategory', 'expenseCategory', 'transferToAccount', 'creator']);

        return Inertia::render('Accounting/Transactions/Show', [
            'transaction' => $transaction,
        ]);
    }

    public function voucher(Transaction $transaction)
    {
        $this->authorize('manage_accounting');

        $transaction->load(['account', 'incomeCategory', 'expenseCategory', 'transferToAccount', 'creator']);

        return Inertia::render('Accounting/Transactions/Voucher', [
            'transaction' => $transaction,
        ]);
    }

    public function edit(Transaction $transaction)
    {
        $this->authorize('manage_accounting');

        $transaction->load(['account', 'incomeCategory', 'expenseCategory', 'transferToAccount']);

        return Inertia::render('Accounting/Transactions/Edit', [
            'transaction' => $transaction,
            'accounts' => Account::where('status', 'active')->get(),
            'incomeCategories' => IncomeCategory::where('status', 'active')->get(),
            'expenseCategories' => ExpenseCategory::where('status', 'active')->get(),
        ]);
    }

    /** The income of a fee receipt changes only together with that receipt. */
    private function feeReceiptError(Transaction $transaction)
    {
        $isReceipt = $transaction->type === 'income' && filled($transaction->reference_number)
            && FeeCollection::where('receipt_number', $transaction->reference_number)->where('status', 'paid')->exists();

        return $isReceipt
            ? back()->with('error', "This is the income of fee receipt {$transaction->reference_number}. Edit that receipt in Fee Collections instead.")
            : null;
    }

    public function update(Request $request, Transaction $transaction)
    {
        $this->authorize('manage_accounting');

        if ($error = $this->feeReceiptError($transaction)) {
            return $error;
        }

        $validated = $request->validate([
            'account_id' => 'required|exists:accounts,id',
            'type' => 'required|in:income,expense,transfer',
            'income_category_id' => 'required_if:type,income|nullable|exists:income_categories,id',
            'expense_category_id' => 'required_if:type,expense|nullable|exists:expense_categories,id',
            'transfer_to_account_id' => 'required_if:type,transfer|nullable|exists:accounts,id|different:account_id',
            'amount' => 'required|numeric|min:0.01',
            'transaction_date' => FinancialPostingDate::rules($request->user()),
            'payment_method' => 'nullable|string|max:255',
            'reference_number' => 'nullable|string|max:255',
            'description' => 'nullable|string',
        ]);

        // Normalize irrelevant fields for the selected type
        if ($validated['type'] !== 'income') {
            $validated['income_category_id'] = null;
        }
        if ($validated['type'] !== 'expense') {
            $validated['expense_category_id'] = null;
        }
        if ($validated['type'] !== 'transfer') {
            $validated['transfer_to_account_id'] = null;
        }

        DB::beginTransaction();
        try {
            // Reverse old balance effects
            $oldAccount = Account::find($transaction->account_id);
            $oldTransferTo = $transaction->transfer_to_account_id ? Account::find($transaction->transfer_to_account_id) : null;

            if ($transaction->type === 'income') {
                $oldAccount?->decrement('current_balance', $transaction->amount);
            } elseif ($transaction->type === 'expense') {
                $oldAccount?->increment('current_balance', $transaction->amount);
            } elseif ($transaction->type === 'transfer') {
                $oldAccount?->increment('current_balance', $transaction->amount);
                $oldTransferTo?->decrement('current_balance', $transaction->amount);
            }

            // Apply new balance effects
            $newAccount = Account::find($validated['account_id']);
            $newTransferTo = $validated['transfer_to_account_id'] ? Account::find($validated['transfer_to_account_id']) : null;

            if ($validated['type'] === 'income') {
                $newAccount?->increment('current_balance', $validated['amount']);
            } elseif ($validated['type'] === 'expense') {
                $newAccount?->decrement('current_balance', $validated['amount']);
            } elseif ($validated['type'] === 'transfer') {
                $newAccount?->decrement('current_balance', $validated['amount']);
                $newTransferTo?->increment('current_balance', $validated['amount']);
            }

            $transaction->update($validated);

            DB::commit();

            logActivity('update', "Updated transaction: {$transaction->transaction_number}", Transaction::class, $transaction->id);

            return redirect()->route('accounting.transactions.show', $transaction)
                ->with('success', 'Transaction updated successfully');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withInput()->with('error', 'Failed to update transaction: '.$e->getMessage());
        }
    }

    public function destroy(Transaction $transaction)
    {
        $this->authorize('manage_accounting');

        if ($error = $this->feeReceiptError($transaction)) {
            return $error;
        }

        DB::beginTransaction();
        try {
            // Reverse the balance changes
            if ($transaction->type === 'income') {
                $transaction->account->decrement('current_balance', $transaction->amount);
            } elseif ($transaction->type === 'expense') {
                $transaction->account->increment('current_balance', $transaction->amount);
            } elseif ($transaction->type === 'transfer' && $transaction->transferToAccount) {
                $transaction->account->increment('current_balance', $transaction->amount);
                $transaction->transferToAccount->decrement('current_balance', $transaction->amount);
            }

            // Attempt to delete the transaction
            $deleted = $transaction->delete();

            // Check if deletion was successful (model protection may prevent it)
            if ($deleted === false) {
                DB::rollBack();

                return redirect()->route('accounting.transactions.index')
                    ->with('error', 'Cannot delete this transaction. Staff Welfare Fund transactions are protected for audit trail.');
            }

            DB::commit();

            logActivity('delete', "Deleted transaction: {$transaction->transaction_number}", Transaction::class, $transaction->id);

            return redirect()->route('accounting.transactions.index')
                ->with('success', 'Transaction deleted successfully');

        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'Failed to delete transaction: '.$e->getMessage());
        }
    }

    /**
     * Render printable A4 portrait black-and-white Transaction Voucher report.
     */
    public function voucherReport(Request $request)
    {
        $this->authorize('manage_accounting');

        $data = $this->buildVoucherReportData($request);

        return Inertia::render('Accounting/Transactions/VoucherReport', [
            'rows' => $data['rows'],
            'totals' => $data['totals'],
            'filters' => $data['filters'],
            'accounts' => Account::where('status', 'active')->orderBy('account_name')->get(['id', 'account_name']),
        ]);
    }

    /**
     * Export Transaction Voucher report to Excel-compatible UTF-8 BOM CSV.
     */
    public function exportVoucherReport(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorize('manage_accounting');

        $data = $this->buildVoucherReportData($request);
        $dateFrom = $data['filters']['date_from'];
        $dateTo = $data['filters']['date_to'];
        $filename = $dateFrom === $dateTo
            ? "transaction_voucher_{$dateFrom}.csv"
            : "transaction_voucher_{$dateFrom}_to_{$dateTo}.csv";

        return response()->streamDownload(function () use ($data) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));

            fputcsv($handle, [
                'SL',
                'Date',
                'Txn No',
                'Type',
                'Category / Head',
                'Account',
                'Description',
                'Method',
                'Income (+)',
                'Expense (-)',
                'Transfer',
                'Created By',
            ]);

            foreach ($data['rows'] as $index => $row) {
                fputcsv($handle, [
                    $index + 1,
                    $row['transaction_date_label'],
                    $row['transaction_number'],
                    $row['type_label'],
                    $row['category_name'],
                    $row['account_name'],
                    $row['description'],
                    ucfirst((string) $row['payment_method']),
                    $row['income_amount'],
                    $row['expense_amount'],
                    $row['transfer_amount'],
                    $row['creator_name'],
                ]);
            }

            fputcsv($handle, [
                '',
                '',
                '',
                'GRAND TOTAL',
                '',
                '',
                "Transactions: {$data['totals']['total_count']} | Net: {$data['totals']['net_amount']}",
                '',
                $data['totals']['total_income'],
                $data['totals']['total_expense'],
                $data['totals']['total_transfer'],
                '',
            ]);

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Build date-ordered transaction voucher rows & totals for print/PDF/Excel.
     */
    private function buildVoucherReportData(Request $request): array
    {
        $today = \Carbon\Carbon::today()->toDateString();
        $mode = $request->input('mode');
        $rawFrom = $request->input('date_from');
        $rawTo = $request->input('date_to');

        if ($mode === 'today' || (! $rawFrom && ! $rawTo)) {
            $mode = 'today';
            $dateFrom = $today;
            $dateTo = $today;
        } else {
            $mode = 'range';
            $dateFrom = \Carbon\Carbon::parse($rawFrom ?: $rawTo)->toDateString();
            $dateTo = \Carbon\Carbon::parse($rawTo ?: $rawFrom)->toDateString();
            if ($dateFrom > $dateTo) {
                [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
            }
        }

        $type = $request->filled('type') && $request->input('type') !== 'all'
            ? (string) $request->input('type')
            : '';
        $accountId = $request->filled('account_id') && $request->input('account_id') !== 'all'
            ? (int) $request->input('account_id')
            : null;

        $records = Transaction::with(['account', 'incomeCategory', 'expenseCategory', 'transferToAccount', 'creator'])
            ->whereDate('transaction_date', '>=', $dateFrom)
            ->whereDate('transaction_date', '<=', $dateTo)
            ->when($type !== '', fn ($q) => $q->where('type', $type))
            ->when($accountId, fn ($q) => $q->where('account_id', $accountId))
            ->orderBy('transaction_date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $rows = $records->map(function ($t) {
            $txnDate = $t->transaction_date ? \Carbon\Carbon::parse($t->transaction_date) : null;
            $amount = round((float) $t->amount, 2);

            $typeLabel = match ($t->type) {
                'income' => 'Income',
                'expense' => 'Expense',
                'transfer' => 'Transfer',
                'asset_purchase' => 'Asset',
                default => ucfirst((string) $t->type),
            };

            $categoryName = match ($t->type) {
                'income' => $t->incomeCategory?->name ?? 'General Income',
                'expense' => $t->expenseCategory?->name ?? 'General Expense',
                'asset_purchase' => 'Fixed Assets',
                'transfer' => 'To: '.($t->transferToAccount?->account_name ?? 'Account'),
                default => '—',
            };

            $isIncome = $t->type === 'income';
            $isExpense = in_array($t->type, ['expense', 'asset_purchase'], true);
            $isTransfer = $t->type === 'transfer';

            return [
                'id' => $t->id,
                'transaction_number' => $t->transaction_number,
                'transaction_date' => $txnDate ? $txnDate->toDateString() : '',
                'transaction_date_label' => $txnDate ? $txnDate->format('d M Y') : 'N/A',
                'type' => $t->type,
                'type_label' => $typeLabel,
                'category_name' => $categoryName,
                'account_name' => $t->account?->account_name ?? '—',
                'description' => $t->description ?: '—',
                'payment_method' => $t->payment_method ?? 'cash',
                'income_amount' => $isIncome ? $amount : 0.0,
                'expense_amount' => $isExpense ? $amount : 0.0,
                'transfer_amount' => $isTransfer ? $amount : 0.0,
                'creator_name' => $t->creator?->name ?? 'Accounts',
            ];
        })->values()->all();

        $totalIncome = round(array_sum(array_column($rows, 'income_amount')), 2);
        $totalExpense = round(array_sum(array_column($rows, 'expense_amount')), 2);
        $totalTransfer = round(array_sum(array_column($rows, 'transfer_amount')), 2);

        return [
            'rows' => $rows,
            'totals' => [
                'total_count' => count($rows),
                'total_income' => $totalIncome,
                'total_expense' => $totalExpense,
                'total_transfer' => $totalTransfer,
                'net_amount' => round($totalIncome - $totalExpense, 2),
            ],
            'filters' => [
                'mode' => $mode,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'type' => $type ?: 'all',
                'account_id' => $accountId ? (string) $accountId : 'all',
            ],
        ];
    }
}
