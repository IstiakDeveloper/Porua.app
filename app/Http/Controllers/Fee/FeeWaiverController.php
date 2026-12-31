<?php

namespace App\Http\Controllers\Fee;

use App\Http\Controllers\Controller;
use App\Models\FeeWaiver;
use App\Models\Student;
use Illuminate\Http\Request;
use Inertia\Inertia;

class FeeWaiverController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('manage_fees');

        $waivers = FeeWaiver::with(['student.user:id,name', 'student.schoolClass:id,name'])
            ->whereHas('student')
            ->when($request->waiver_type, fn ($q) => $q->where('waiver_type', $request->waiver_type))
            ->latest()
            ->paginate(20)->withQueryString()
            ->through(fn (FeeWaiver $waiver) => [
                'id' => $waiver->id,
                'student' => $this->studentOption($waiver->student),
                'waiver_type' => $waiver->waiver_type,
                'waiver_amount' => (float) $waiver->waiver_value,
                'reason' => $waiver->description ?: $waiver->reason,
                'valid_from' => $waiver->valid_from->toDateString(),
                'valid_to' => $waiver->valid_to?->toDateString(),
                'status' => $waiver->status,
            ]);

        return Inertia::render('Fees/Waivers/Index', [
            'feeWaivers' => $waivers,
            'students' => Student::with(['user:id,name', 'schoolClass:id,name'])->where('status', 'active')->get()
                ->map(fn (Student $student) => $this->studentOption($student)),
            'filters' => $request->only(['waiver_type']),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('manage_fees');

        $waiver = FeeWaiver::create($this->validated($request) + ['approved_by' => $request->user()->id]);

        logActivity('create', "Created fee waiver for {$waiver->student->full_name}", FeeWaiver::class, $waiver->id);

        return redirect()->route('fee-waivers.index')
            ->with('success', 'Fee waiver created successfully');
    }

    public function update(Request $request, FeeWaiver $feeWaiver)
    {
        $this->authorize('manage_fees');

        $feeWaiver->update($this->validated($request));

        logActivity('update', "Updated fee waiver of {$feeWaiver->student?->full_name}", FeeWaiver::class, $feeWaiver->id);

        return redirect()->route('fee-waivers.index')
            ->with('success', 'Fee waiver updated successfully');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'student_id' => 'required|exists:students,id',
            'waiver_type' => 'required|in:percentage,fixed_amount',
            'waiver_amount' => ['required', 'numeric', 'gt:0', ...($request->waiver_type === 'percentage' ? ['max:100'] : [])],
            'reason' => 'required|string|max:1000',
            'valid_from' => 'required|date',
            'valid_to' => 'required|date|after_or_equal:valid_from',
            'status' => 'required|in:active,expired,cancelled',
        ]);

        return [
            'student_id' => $data['student_id'],
            'academic_year_id' => Student::findOrFail($data['student_id'])->academic_year_id,
            'waiver_type' => $data['waiver_type'],
            'waiver_value' => $data['waiver_amount'],
            'reason' => 'other',
            'description' => $data['reason'],
            'valid_from' => $data['valid_from'],
            'valid_to' => $data['valid_to'],
            'status' => $data['status'],
        ];
    }

    private function studentOption(Student $student): array
    {
        return [
            'id' => $student->id,
            'user' => ['name' => $student->user->name ?? $student->full_name],
            'admission_number' => $student->admission_number,
            'school_class' => ['name' => $student->schoolClass->name ?? ''],
        ];
    }

    public function destroy(FeeWaiver $feeWaiver)
    {
        $this->authorize('manage_fees');

        $feeWaiver->delete();

        logActivity('delete', "Deleted fee waiver", FeeWaiver::class, $feeWaiver->id);

        return redirect()->route('fee-waivers.index')
            ->with('success', 'Fee waiver deleted successfully');
    }
}
