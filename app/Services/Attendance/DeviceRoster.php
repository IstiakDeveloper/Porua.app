<?php

namespace App\Services\Attendance;

use App\Models\AcademicYear;
use App\Models\AttendancePin;
use App\Models\OtherStaff;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** Who belongs on the attendance machines, and which number each person uses. */
class DeviceRoster
{
    /** Numbers for people whose own ID is not numeric or is already taken. */
    private const FIRST_ALLOCATED_PIN = 900001;

    public const MODELS = ['student' => Student::class, 'teacher' => Teacher::class, 'staff' => OtherStaff::class];

    public function currentYear(): ?AcademicYear
    {
        return AcademicYear::query()->where('is_current', true)->first();
    }

    /** @return array<string, Builder> */
    private function queries(): array
    {
        return [
            'student' => Student::query()->where('status', 'active')
                ->where('academic_year_id', $this->currentYear()?->id ?? 0),
            'teacher' => Teacher::query()->where('status', 'active'),
            'staff' => OtherStaff::query()->where('status', 'active'),
        ];
    }

    public function isEligible(string $type, Model $person): bool
    {
        return $this->queries()[$type]->whereKey($person->getKey())->exists();
    }

    public function find(string $type, int $id): ?Model
    {
        return self::MODELS[$type]::withTrashed()->find($id);
    }

    /**
     * Everyone who should be on the machines, keyed by pin key.
     *
     * @return Collection<string, array{type: string, id: int, pin: string, name: string, code: string, class_id: ?int}>
     */
    public function people(): Collection
    {
        return Cache::lock('attendance-pins', 30)->block(20, function () {
            $pins = AttendancePin::query()->get();
            $byPerson = $pins->keyBy(fn ($pin) => $pin->person_type.':'.$pin->person_id);
            $taken = $pins->pluck('pin_key')->flip()->all();
            $people = collect();

            // Staff come first: their short numbers are already in use on the machine.
            foreach (['teacher', 'staff', 'student'] as $type) {
                foreach ($this->queries()[$type]->orderBy('id')->get() as $person) {
                    $row = $byPerson->get($type.':'.$person->id) ?? $this->assign($type, $person, $taken);
                    $people->put($row->pin_key, [
                        'type' => $type,
                        'id' => (int) $person->id,
                        'pin' => $row->pin,
                        'name' => $this->name($type, $person),
                        'code' => $this->code($type, $person),
                        'class_id' => $type === 'student' ? (int) $person->class_id : null,
                    ]);
                }
            }

            return $people;
        });
    }

    private function assign(string $type, Model $person, array &$taken): AttendancePin
    {
        $pin = trim($this->code($type, $person));

        if (! preg_match('/^\d{1,9}$/', $pin) || (int) $pin === 0 || isset($taken[AttendancePin::key($pin)])) {
            $next = self::FIRST_ALLOCATED_PIN;
            while (isset($taken[(string) $next])) {
                $next++;
            }
            $pin = (string) $next;
        }

        $taken[AttendancePin::key($pin)] = true;

        return AttendancePin::query()->create([
            'pin' => $pin,
            'pin_key' => AttendancePin::key($pin),
            'person_type' => $type,
            'person_id' => $person->getKey(),
        ]);
    }

    public function code(string $type, Model $person): string
    {
        return (string) ($type === 'student' ? $person->admission_number : $person->employee_id);
    }

    public function name(string $type, Model $person): string
    {
        $name = $type === 'staff' ? $person->name : trim($person->first_name.' '.$person->last_name);

        // The machine font has no Bangla.
        if (preg_match('/[^\x20-\x7E]/', (string) $name) && $type === 'student' && filled($person->name_en)) {
            $name = $person->name_en;
        }

        return trim((string) $name) ?: $this->code($type, $person);
    }
}
