<?php

namespace App\Services\Doctor;

use App\Enums\UserRole;
use App\Models\ClinicHoliday;
use App\Models\ClinicUser;
use App\Models\Doctor;
use App\Models\DoctorLeave;
use App\Models\User;
use App\Services\Staff\ClinicMembershipService;
use App\Services\Subscription\PlanAccessService;
use App\Support\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DoctorService
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly ClinicMembershipService $memberships,
        private readonly PlanAccessService $plans,
    ) {}

    /**
     * @param  array{q?: string|null, status?: string|null, department_id?: int|string|null}  $filters
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $term = trim((string) ($filters['q'] ?? ''));

        return Doctor::query()
            ->with(['user', 'department'])
            ->when($term !== '', function (Builder $query) use ($term): void {
                $like = '%'.addcslashes($term, '%_\\').'%';

                $query->where(function (Builder $inner) use ($like): void {
                    $inner->where('specialization', 'like', $like)
                        ->orWhere('registration_no', 'like', $like)
                        ->orWhereHas('user', fn (Builder $user) => $user
                            ->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like));
                });
            })
            ->when(($filters['status'] ?? '') === 'active', fn (Builder $query) => $query->where('is_active', true))
            ->when(($filters['status'] ?? '') === 'inactive', fn (Builder $query) => $query->where('is_active', false))
            ->when(! empty($filters['department_id']), fn (Builder $query) => $query->where('department_id', $filters['department_id']))
            ->orderByDesc('is_active')
            ->orderBy(
                User::query()->select('name')->whereColumn('users.id', 'doctors.user_id')->limit(1),
            )
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Create the login (role doctor), the clinic membership and the doctor profile.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Doctor
    {
        $clinicId = $this->clinicId();

        return DB::transaction(function () use ($clinicId, $data): Doctor {
            if ($data['is_active'] ?? true) {
                $this->plans->assertCanAddMember($clinicId, UserRole::Doctor);
            }

            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'] ?? null,
                'mobile' => $data['mobile'] ?? null,
                'password' => $data['password'],
                'role' => UserRole::Doctor,
                'clinic_id' => $clinicId,
                'is_active' => $data['is_active'] ?? true,
            ]);

            return $this->createProfile($user, $data);
        });
    }

    /**
     * Doctor profile + clinic membership for an existing doctor login (used
     * by the staff API, which creates doctors as plain users).
     *
     * @param  array<string, mixed>  $data
     */
    public function createProfile(User $user, array $data = []): Doctor
    {
        $clinicId = $this->clinicId();

        $this->memberships->sync($user);

        return Doctor::create([
            'clinic_id' => $clinicId,
            'user_id' => $user->id,
            'department_id' => $data['department_id'] ?? null,
            'registration_no' => $data['registration_no'] ?? null,
            'specialization' => $data['specialization'] ?? null,
            'qualification' => $data['qualification'] ?? null,
            'experience_years' => $data['experience_years'] ?? null,
            'consultation_fee' => $data['consultation_fee'] ?? null,
            'slot_duration_minutes' => $data['slot_duration_minutes'] ?? 15,
            'is_active' => $user->is_active,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Doctor $doctor, array $data): Doctor
    {
        return DB::transaction(function () use ($doctor, $data): Doctor {
            $user = $doctor->user;

            $userAttributes = collect($data)->only(['name', 'email', 'mobile'])->all();

            if (! empty($data['password'])) {
                $userAttributes['password'] = $data['password'];
            }

            $user->update($userAttributes);

            $doctor->update(collect($data)->only([
                'department_id',
                'registration_no',
                'specialization',
                'qualification',
                'experience_years',
                'consultation_fee',
                'slot_duration_minutes',
            ])->all());

            if (array_key_exists('is_active', $data)) {
                $this->setActive($doctor, (bool) $data['is_active']);
            }

            return $doctor->refresh()->load('user');
        });
    }

    public function setActive(Doctor $doctor, bool $active): Doctor
    {
        DB::transaction(function () use ($doctor, $active): void {
            if ($active && ! $doctor->is_active) {
                $this->plans->assertCanAddMember($doctor->clinic_id, UserRole::Doctor);
            }

            $doctor->update(['is_active' => $active]);
            $doctor->user->update(['is_active' => $active]);

            ClinicUser::query()
                ->where('user_id', $doctor->user_id)
                ->update(['is_active' => $active]);
        });

        if (! $active) {
            // Revoke API tokens so deactivation takes effect immediately.
            $doctor->user->tokens()->delete();
        }

        return $doctor;
    }

    /**
     * Replace the weekly schedule. $days is keyed by weekday (0 = Sunday).
     *
     * @param  array<int|string, array{enabled?: mixed, start_time?: string|null, end_time?: string|null, max_patients?: int|string|null}>  $days
     */
    public function syncSchedules(Doctor $doctor, array $days): void
    {
        DB::transaction(function () use ($doctor, $days): void {
            $doctor->schedules()->delete();

            foreach ($days as $weekday => $day) {
                if (empty($day['enabled']) || empty($day['start_time']) || empty($day['end_time'])) {
                    continue;
                }

                $doctor->schedules()->create([
                    'clinic_id' => $doctor->clinic_id,
                    'weekday' => (int) $weekday,
                    'start_time' => $day['start_time'],
                    'end_time' => $day['end_time'],
                    'max_patients' => $day['max_patients'] ?? null,
                    'is_active' => true,
                ]);
            }
        });
    }

    /**
     * Whether the doctor is on (approved) leave on the date.
     */
    public function isOnLeave(Doctor $doctor, CarbonInterface|string $date): bool
    {
        $day = Carbon::parse($date)->toDateString();

        return DoctorLeave::query()
            ->where('doctor_id', $doctor->id)
            ->where('status', 'approved')
            ->whereDateTo('start_date', $day)
            ->whereDateFrom('end_date', $day)
            ->exists();
    }

    /**
     * Whether the clinic is closed for a holiday on the date.
     */
    public function isClinicHoliday(CarbonInterface|string $date): bool
    {
        $day = Carbon::parse($date);

        return ClinicHoliday::query()
            ->where(function (Builder $query) use ($day): void {
                $query->whereOnDate('holiday_date', $day->toDateString())
                    ->orWhere(function (Builder $recurring) use ($day): void {
                        $recurring->where('is_recurring_yearly', true)
                            ->whereMonth('holiday_date', $day->month)
                            ->whereDay('holiday_date', $day->day);
                    });
            })
            ->exists();
    }

    /**
     * Availability of a doctor on a date: schedule slots plus any leave / holiday.
     *
     * @return array{date: string, weekday: string, available: bool, reason: string|null, is_holiday: bool, on_leave: bool, schedules: array<int, array{start: string, end: string, max_patients: int|null}>}
     */
    public function availability(Doctor $doctor, CarbonInterface|string $date): array
    {
        $day = Carbon::parse($date);

        $schedules = $doctor->schedules()
            ->where('weekday', $day->dayOfWeek)
            ->where('is_active', true)
            ->orderBy('start_time')
            ->get()
            ->map(fn ($schedule): array => [
                'start' => $schedule->startLabel(),
                'end' => $schedule->endLabel(),
                'max_patients' => $schedule->max_patients,
            ])
            ->all();

        $isHoliday = $this->isClinicHoliday($day);
        $onLeave = $this->isOnLeave($doctor, $day);

        $reason = match (true) {
            ! $doctor->is_active => 'Doctor is inactive.',
            $isHoliday => 'Clinic holiday.',
            $onLeave => 'Doctor is on leave.',
            $schedules === [] => 'No schedule for this weekday.',
            default => null,
        };

        return [
            'date' => $day->toDateString(),
            'weekday' => $day->format('l'),
            'available' => $reason === null,
            'reason' => $reason,
            'is_holiday' => $isHoliday,
            'on_leave' => $onLeave,
            'schedules' => $schedules,
        ];
    }

    private function clinicId(): int
    {
        return $this->tenant->id() ?? throw new RuntimeException('No clinic in the current context.');
    }
}
