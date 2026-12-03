<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ExpenseCategory;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class FinancialPostingDateTest extends TestCase
{
    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        // Isolate the financial routes from the MySQL-only library full-text migration.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        foreach ([
            '001_create_users_table',
            '2026_11_10_235500_add_username_to_users_table',
            '016_create_teachers_table',
            '027a_create_accounts_table',
            '027b_create_expense_categories_table',
            '027c_create_income_categories_table',
            '027d_create_transactions_table',
            '037_create_activity_logs_table',
            '2025_12_18_062906_create_salary_payments_table',
            '2025_12_18_063632_create_provident_fund_transactions_table',
            '2026_01_15_093619_create_staff_welfare_loans_table',
            '2026_01_15_093628_create_staff_welfare_loan_installments_table',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        $this->travelTo(Carbon::parse('2026-12-02 18:01:00', 'UTC'));
        $this->account = Account::create([
            'account_name' => 'Cash', 'account_number' => '001',
            'account_type' => 'cash', 'current_balance' => 10000,
        ]);
    }

    private function signIn(string $roleName): User
    {
        $user = User::factory()->create();
        $role = new Role(['name' => $roleName]);
        $role->setRelation('permissions', collect([new Permission(['name' => 'manage_accounting'])]));
        $user->setRelation('roles', collect([$role]));
        $this->actingAs($user);

        return $user;
    }

    private function teacher(User $user, string $employeeId): Teacher
    {
        return Teacher::create([
            'user_id' => $user->id, 'employee_id' => $employeeId, 'first_name' => 'Test', 'last_name' => 'Teacher',
            'date_of_birth' => '1990-01-01', 'gender' => 'female', 'phone' => '01234567890',
            'present_address' => 'Dhaka', 'joining_date' => '2020-01-01', 'salary' => 1000,
        ]);
    }

    public static function expenseDates(): array
    {
        return [
            ['Admin', '2026-12-02', false], ['Admin', '2026-12-03', true], ['Admin', '2026-12-04', false],
            ['Accountant', '2026-12-02', false], ['Super Admin', '2026-12-02', true],
            ['Super Admin', '2026-12-03', true], ['Super Admin', '2026-12-04', false],
            ['Admin', '2026-12-03T00:00:00Z', false],
        ];
    }

    public function test_an_open_admin_form_is_rechecked_when_dhaka_crosses_midnight(): void
    {
        $this->signIn('Admin');
        $this->travelTo(Carbon::parse('2026-12-02 17:59:00', 'UTC'));
        $this->withoutVite();
        $props = $this->get(route('accounting.transactions.create'))->assertOk()->viewData('page')['props'];
        $this->assertSame('2026-12-02', $props['postingToday']);
        $this->assertFalse($props['auth']['user']['is_super_admin']);

        $this->travel(2)->minutes();
        $this->postJson(route('accounting.transactions.store'), [
            'account_id' => $this->account->id, 'type' => 'expense', 'amount' => 100,
            'expense_category_id' => ExpenseCategory::create(['name' => 'Supplies', 'code' => 'SUP'])->id,
            'transaction_date' => $props['postingToday'],
        ])->assertUnprocessable()->assertJsonValidationErrors('transaction_date');
        $this->assertDatabaseEmpty('transactions');
    }

    #[DataProvider('expenseDates')]
    public function test_expense_date_controls_both_the_ledger_and_the_balance(string $role, string $date, bool $allowed): void
    {
        $this->signIn($role);
        $category = ExpenseCategory::create(['name' => 'Supplies', 'code' => 'SUP']);
        $response = $this->postJson(route('accounting.transactions.store'), [
            'account_id' => $this->account->id, 'expense_category_id' => $category->id,
            'transaction_date' => $date, 'type' => 'expense', 'amount' => 100,
        ]);

        if ($allowed) {
            $response->assertRedirect()->assertSessionHas('success');
            $this->assertDatabaseHas('transactions', ['type' => 'expense', 'transaction_date' => $date]);
        } else {
            $response->assertUnprocessable()->assertJsonValidationErrors('transaction_date');
            $this->assertDatabaseEmpty('transactions');
        }
        $this->assertEquals($allowed ? 9900 : 10000, $this->account->fresh()->current_balance);
    }

    public function test_rejected_batch_has_no_side_effects_and_last_months_salary_can_be_paid_today(): void
    {
        $user = $this->signIn('Admin');
        $teacher = $this->teacher($user, 'T1');
        $secondTeacher = $this->teacher($user, 'T2');
        $payment = [
            'month' => 11, 'year' => 2026, 'account_id' => $this->account->id, 'payment_method' => 'cash',
        ];
        $this->postJson(route('salary-payments.bulk'), $payment + [
            'teacher_ids' => [$teacher->id, $secondTeacher->id], 'payment_date' => '2026-12-02',
        ])->assertUnprocessable()->assertJsonValidationErrors('payment_date');

        foreach (['salary_payments', 'provident_fund_transactions', 'transactions'] as $table) {
            $this->assertDatabaseEmpty($table);
        }
        $this->assertEquals(10000, $this->account->fresh()->current_balance);
        $this->post(route('salary-payments.store'), $payment + [
            'staff_id' => $teacher->id, 'base_salary' => 1000, 'payment_date' => '2026-12-03',
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('salary_payments', ['month' => 11, 'payment_date' => '2026-12-03']);
    }

    public function test_loan_date_is_checked_independently_of_the_installment_schedule(): void
    {
        $teacher = $this->teacher($this->signIn('Admin'), 'T1');
        $loan = [
            'teacher_id' => $teacher->id, 'account_id' => $this->account->id, 'loan_amount' => 2000,
            'installment_amount' => 1000, 'first_installment_date' => '2027-01-03',
        ];
        $this->postJson(route('accounting.welfare-loans.store'), $loan + ['loan_date' => '2026-12-02'])
            ->assertUnprocessable()->assertJsonValidationErrors('loan_date');
        $this->assertDatabaseEmpty('staff_welfare_loans');
        $this->post(route('accounting.welfare-loans.store'), $loan + ['loan_date' => '2026-12-03'])
            ->assertSessionHas('success');
        $installment = DB::table('staff_welfare_loan_installments')->whereDate('due_date', '2027-01-03')->firstOrFail();
        $id = DB::table('staff_welfare_loans')->value('id');
        $this->post(route('accounting.welfare-loans.cancel', $id))->assertForbidden();
        $this->post(route('salary-payments.bulk-change-month'))->assertForbidden();
        $this->assertEquals(8000, $this->account->fresh()->current_balance);

        $this->travelTo(Carbon::parse('2027-01-05 09:00:00', 'Asia/Dhaka'));
        $payment = ['account_id' => $this->account->id, 'payment_method' => 'cash'];
        $payUrl = route('accounting.welfare-loans.installments.pay', $installment->id);
        $this->postJson($payUrl, $payment + ['paid_date' => '2027-01-03'])
            ->assertUnprocessable()->assertJsonValidationErrors('paid_date');
        $this->post($payUrl, $payment + ['paid_date' => '2027-01-05'])->assertSessionHas('success');
        $this->assertDatabaseHas('transactions', ['type' => 'income', 'transaction_date' => '2027-01-05']);
        $this->assertEquals(9000, $this->account->fresh()->current_balance);
    }
}
