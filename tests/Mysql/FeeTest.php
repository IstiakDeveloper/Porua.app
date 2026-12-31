<?php

use App\Http\Middleware\AutoGenerateMonthlyFees;
use App\Models\AcademicYear;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Batch;
use App\Models\Course;
use App\Models\FeeCollection;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\FeeWaiver;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Setting;
use App\Models\Student;
use App\Models\Transaction;
use App\Services\Fee\MonthlyBilling;
use Carbon\Carbon;

require_once __DIR__.'/AttendanceHelpers.php';

function structure(SchoolClass $class, FeeType $type, float $amount, array $values = []): FeeStructure
{
    return FeeStructure::create($values + ['class_id' => $class->id, 'fee_type_id' => $type->id, 'academic_year_id' => test()->year->id,
        'amount' => $amount, 'due_date' => '2026-04-30', 'late_fee' => 0, 'late_fee_days' => 0]);
}

function collectFee(Student $student, array $items)
{
    return test()->post('/fee-collections', $items + ['student_id' => $student->id, 'account_id' => test()->bank->id,
        'payment_method' => 'cash', 'payment_date' => today()->toDateString()]);
}

function saveReceipt(FeeCollection $row, array $changes = [])
{
    $lines = FeeCollection::where('receipt_number', $row->receipt_number)->get()
        ->map(fn ($r) => ['id' => $r->id, 'amount' => $r->amount, 'late_fee' => $r->late_fee, 'discount' => $r->discount])->all();

    return test()->put("/fee-collections/{$row->id}", $changes + ['account_id' => test()->bank->id, 'payment_method' => 'cash',
        'payment_date' => today()->toDateString(), 'academic_year_id' => $row->academic_year_id, 'lines' => $lines]);
}

function balance(): float
{
    return (float) test()->bank->fresh()->current_balance;
}

beforeEach(function () {
    at('09:00:00', '2027-01-01');
    $this->oldYear = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => false, 'status' => 'active']);
    $this->year = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'is_current' => true, 'status' => 'active']);
    $this->class = SchoolClass::create(['name' => 'One', 'numeric_value' => 1, 'order' => 1, 'status' => 'active']);
    $this->section = Section::create(['class_id' => $this->class->id, 'name' => 'A', 'capacity' => 50, 'status' => 'active']);
    $this->monthly = FeeType::create(['name' => 'Monthly', 'code' => '001', 'frequency' => 'monthly', 'status' => 'active']);
    $this->admission = FeeType::create(['name' => 'Admission', 'code' => '002', 'frequency' => 'yearly', 'status' => 'active']);
    $this->monthlyFee = structure($this->class, $this->monthly, 1000);
    $this->admissionFee = structure($this->class, $this->admission, 3000);
    $this->bank = Account::create(['account_name' => 'Prime Bank', 'account_number' => '1', 'account_type' => 'bank', 'opening_balance' => 0, 'current_balance' => 0, 'status' => 'active']);
    // The real middleware loads the models; only the automatic billing is started by hand.
    $this->withoutMiddleware(AutoGenerateMonthlyFees::class)->actingAs($this->boss = superAdmin());
    $this->billing = app(MonthlyBilling::class);
});

afterEach(fn () => Carbon::setTestNow());

test('a bill uses the student own fee and is due on the 10th of its month', function () {
    $own = newStudent('1', ['monthly_fee' => 500]);
    $class = newStudent('2');
    expect($this->billing->generate(2027, 1))->toBe(['created' => 2, 'skipped' => 0, 'errors' => 0])
        ->and($this->billing->generate(2027, 1)['created'])->toBe(0);
    expect(FeeCollection::where('student_id', $own->id)->sole())->total_amount->toBe('500.00')->is_overdue->toBeFalse()
        ->and(FeeCollection::where('student_id', $class->id)->sole()->total_amount)->toBe('1000.00')
        ->and(FeeCollection::distinct()->pluck('payment_date')->map->toDateString()->all())->toBe(['2027-01-10']);

    at('09:00:00', '2027-01-10');
    expect($this->billing->updateOverdue())->toBe(0)->and(FeeCollection::first()->is_overdue)->toBeFalse();
    at('09:00:00', '2027-01-11');
    expect($this->billing->updateOverdue())->toBe(2)->and(FeeCollection::where('status', 'overdue')->sum('late_fee'))->toEqual(0);
});

test('the due day can be changed and nothing is billed outside the session', function () {
    newStudent('1');
    Setting::set('monthly_fee_due_day', '15');
    expect($this->billing->generate(2026, 12)['created'])->toBe(0);
    $this->artisan('fees:generate-monthly')->assertSuccessful();
    expect(FeeCollection::sole()->payment_date->toDateString())->toBe('2027-01-15');
});

test('the late fee is added once, after the grace days', function () {
    $this->monthlyFee->update(['late_fee' => 50, 'late_fee_days' => 5]);
    newStudent('1');
    $this->billing->generate(2027, 1);
    foreach (['2027-01-15' => '1000.00', '2027-01-16' => '1050.00', '2027-02-20' => '1050.00'] as $day => $total) {
        at('09:00:00', $day);
        $this->artisan('fees:update-overdue')->assertSuccessful();
        expect(FeeCollection::sole()->total_amount)->toBe($total);
    }
});

test('saving a receipt unchanged never reopens the session fee', function () {
    $student = newStudent('1');
    collectFee($student, ['fee_structures' => [['fee_structure_id' => $this->admissionFee->id]]])->assertSessionHas('success');
    $row = FeeCollection::sole();
    saveReceipt($row)->assertSessionHas('success');
    expect($row->fresh()->year)->toBeNull()->and(balance())->toBe(3000.0)
        ->and(Transaction::sole()->description)->toStartWith('Admission from')->not->toContain('Dec');
    collectFee($student, ['fee_structures' => [['fee_structure_id' => $this->admissionFee->id]]])->assertSessionHas('error');
    expect(FeeCollection::count())->toBe(1)->and(balance())->toBe(3000.0);
});

test('months of two sessions keep their years when a receipt is edited', function () {
    $student = newStudent('1');
    $old = structure($this->class, $this->monthly, 1000, ['academic_year_id' => $this->oldYear->id]);
    collectFee($student, ['fee_structures' => [['fee_structure_id' => $old->id, 'month' => 12, 'year' => 2026],
        ['fee_structure_id' => $this->monthlyFee->id, 'month' => 1, 'year' => 2027]]])->assertSessionHas('success');
    saveReceipt(FeeCollection::where('month', 12)->sole())->assertSessionHas('success');
    expect(FeeCollection::orderBy('year')->get()->map(fn ($r) => [$r->month, $r->year, $r->academic_year_id])->all())
        ->toBe([[12, 2026, $this->oldYear->id], [1, 2027, $this->year->id]])->and(balance())->toBe(2000.0);
});

test('a receipt can still be moved to another session, but not onto a paid one', function () {
    $student = newStudent('1');
    $old = structure($this->class, $this->monthly, 1000, ['academic_year_id' => $this->oldYear->id]);
    collectFee($student, ['fee_structures' => [['fee_structure_id' => $old->id, 'month' => 1, 'year' => 2026]]]);
    $row = FeeCollection::sole();
    saveReceipt($row, ['academic_year_id' => $this->year->id])->assertSessionHas('success');
    expect($row->fresh())->year->toBe(2027)->academic_year_id->toBe($this->year->id);
    collectFee($student, ['fee_structures' => [['fee_structure_id' => $old->id, 'month' => 1, 'year' => 2026]]])->assertSessionHas('success');
    saveReceipt(FeeCollection::where('year', 2026)->sole(), ['academic_year_id' => $this->year->id])->assertSessionHas('error');
    expect(FeeCollection::where('year', 2026)->count())->toBe(1)->and(balance())->toBe(2000.0);
});

test('deleting a receipt takes its money out of the ledger', function () {
    collectFee(newStudent('1'), ['fee_structures' => [['fee_structure_id' => $this->admissionFee->id], ['fee_structure_id' => $this->monthlyFee->id, 'month' => 1, 'year' => 2027]]]);
    expect(balance())->toBe(4000.0);
    $this->delete('/fee-collections/'.FeeCollection::first()->id)->assertSessionHas('success');
    expect(FeeCollection::count())->toBe(0)->and(Transaction::count())->toBe(0)->and(balance())->toBe(0.0);
});

test('the income of a receipt cannot be deleted or edited in accounting', function () {
    collectFee(newStudent('1'), ['fee_structures' => [['fee_structure_id' => $this->admissionFee->id]]]);
    $income = Transaction::sole();
    $this->delete("/accounting/transactions/{$income->id}")->assertSessionHas('error');
    $this->put("/accounting/transactions/{$income->id}", ['account_id' => $this->bank->id, 'type' => 'income', 'income_category_id' => $income->income_category_id,
        'amount' => 1, 'transaction_date' => today()->toDateString()])->assertSessionHas('error');
    expect(Transaction::sole()->amount)->toBe('3000.00')->and(balance())->toBe(3000.0);
});

test('a bill of another student cannot be paid', function () {
    newStudent('1');
    $this->billing->generate(2027, 1);
    $bill = FeeCollection::sole();
    collectFee(newStudent('2'), ['pending_fees' => [['id' => $bill->id]]])->assertSessionHas('error');
    expect($bill->fresh()->status)->toBe('pending')->and(balance())->toBe(0.0);
});

test('only fee staff can read or resync dues', function () {
    $student = newStudent('1');
    $urls = ["/api/fee-collections/student-dues?student_id={$student->id}", "/api/fee-collections/resync-student-dues?student_id={$student->id}", "/api/fee-structures?class_id={$this->class->id}"];
    foreach ($urls as $url) {
        $this->actingAs($student->user)->getJson($url)->assertForbidden();
    }
    $role = Role::create(['name' => 'Accountant', 'slug' => 'accountant']);
    $role->permissions()->attach(Permission::firstOrCreate(['slug' => 'manage_fees'], ['name' => 'manage_fees']));
    ($clerk = newUser('Clerk'))->roles()->attach($role);
    $this->flushSession();
    foreach ($urls as $url) {
        $this->actingAs($clerk)->getJson($url)->assertOk();
    }
});

test('a waiver is saved and lowers new monthly bills', function (string $type, float $value, string $total) {
    $student = newStudent('1');
    $data = ['student_id' => $student->id, 'waiver_type' => $type, 'waiver_amount' => $value, 'reason' => 'Orphan', 'valid_from' => '2027-01-01', 'valid_to' => '2027-01-31', 'status' => 'active'];
    $this->post('/fee-waivers', $data)->assertSessionHasNoErrors()->assertSessionHas('success');
    $this->put('/fee-waivers/'.FeeWaiver::sole()->id, $data)->assertSessionHas('success');
    $this->get('/fee-waivers')->assertOk();
    $this->billing->generate(2027, 1);
    $this->billing->generate(2027, 2);
    expect(FeeCollection::where('month', 1)->sole()->total_amount)->toBe($total)->and(FeeCollection::where('month', 2)->sole()->total_amount)->toBe('1000.00');
})->with([['percentage', 25, '750.00'], ['fixed_amount', 300, '700.00'], ['fixed_amount', 5000, '0.00']]);

test('a coaching fee opens its receipt', function () {
    $student = newStudent('1');
    $batch = Batch::create(['course_id' => Course::create(['name' => 'Math'])->id, 'name' => 'B1']);
    $this->post('/coaching/fees', ['student_id' => $student->id, 'batch_id' => $batch->id, 'collection_mode' => 'monthly', 'month' => 1, 'year' => 2027, 'amount' => 500,
        'paid_amount' => 500, 'payment_date' => today()->toDateString(), 'payment_method' => 'cash', 'account_id' => $this->bank->id])
        ->assertRedirect('/fee-collections/'.FeeCollection::sole()->id.'/receipt');
    expect(balance())->toBe(500.0);
});

test('clearing dues needs the own password and skips deleted students', function () {
    $this->boss->update(['password' => bcrypt('right')]);
    newStudent('1');
    $gone = newStudent('2');
    $this->billing->generate(2027, 1);
    $gone->delete();
    $this->post('/fee-collections/clear-all-dues', ['academic_year_id' => $this->year->id, 'password' => 'wrong'])->assertSessionHasErrors('password');
    $years = collect($this->get('/fee-collections')->viewData('page')['props']['academicYears'])->pluck('dues_count', 'id');
    expect($years[$this->year->id])->toBe(1);
    $this->post('/fee-collections/clear-all-dues', ['academic_year_id' => $this->year->id, 'password' => 'right'])->assertSessionHasNoErrors();
    expect(FeeCollection::where('status', 'paid')->count())->toBe(1)->and(FeeCollection::where('status', 'pending')->count())->toBe(1);
});

test('the activity log keeps what was done', function () {
    collectFee(newStudent('1'), ['fee_structures' => [['fee_structure_id' => $this->admissionFee->id]]]);
    expect(ActivityLog::latest('id')->first())->description->toContain('Receipt: RCP-')->model_type->toBe(FeeCollection::class);
    $this->get('/activity-logs')->assertOk();
});

test('the monthly fee follows the class, but a special fee stays', function () {
    $english = SchoolClass::create(['name' => 'One English', 'numeric_value' => 1, 'order' => 2, 'status' => 'active']);
    structure($english, $this->monthly, 1200);
    [$normal, $special, $empty] = [newStudent('1', ['monthly_fee' => 1000]), newStudent('2', ['monthly_fee' => 500]), newStudent('3')];
    $after = fn ($student) => $student->monthlyFeeAfterMove($english->id, $this->year->id);
    expect($after($normal))->toEqual(1200)->and($after($special))->toEqual(500)->and($after($empty))->toBeNull();
});

test('bills of the old generator are repaired once', function () {
    $student = newStudent('1', ['monthly_fee' => 500]);
    FeeCollection::create(['receipt_number' => 'FEE-1', 'student_id' => $student->id, 'fee_type_id' => $this->monthly->id, 'academic_year_id' => $this->year->id, 'month' => 1, 'year' => 2027,
        'amount' => 1000, 'late_fee' => 0, 'discount' => 0, 'total_amount' => 1000, 'paid_amount' => 0, 'payment_date' => '2026-04-30', 'status' => 'overdue',
        'remarks' => MonthlyBilling::REMARK, 'collected_by' => $this->boss->id]);
    expect($this->billing->repairUnpaid())->toBe(1)->and($this->billing->repairUnpaid())->toBe(0);
    expect(FeeCollection::sole())->total_amount->toBe('500.00')->status->toBe('pending')->and(FeeCollection::sole()->payment_date->toDateString())->toBe('2027-01-10');
});
