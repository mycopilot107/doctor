<?php

namespace App\Services\Appointment;

use App\Enums\AppointmentStatus;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\AppointmentToken;
use App\Models\Doctor;
use App\Models\User;
use App\Services\Doctor\DoctorService;
use App\Services\Notification\NotificationDispatcher;
use App\Support\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class AppointmentService
{
    private const TOKEN_ATTEMPTS = 3;

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly DoctorService $doctors,
        private readonly NotificationDispatcher $notifications,
    ) {}

    /**
     * Filtered appointment list in queue order.
     *
     * @param  array{date?: string|null, doctor_id?: int|string|null, status?: string|null, patient_id?: int|string|null, q?: string|null}  $filters
     */
    public function query(array $filters = []): Builder
    {
        return Appointment::query()
            ->with(['patient', 'doctor', 'token'])
            ->when(! empty($filters['date']), fn (Builder $query) => $query->whereOnDate('appointment_date', $filters['date']))
            ->when(! empty($filters['doctor_id']), fn (Builder $query) => $query->where('doctor_id', $filters['doctor_id']))
            ->when(! empty($filters['patient_id']), fn (Builder $query) => $query->where('patient_id', $filters['patient_id']))
            ->when(trim((string) ($filters['q'] ?? '')) !== '', function (Builder $query) use ($filters): void {
                $like = '%'.addcslashes(trim((string) $filters['q']), '%_\\').'%';

                $query->whereHas('patient', fn (Builder $patient) => $patient
                    ->where('name', 'like', $like)
                    ->orWhere('mobile', 'like', $like)
                    ->orWhere('uhid', 'like', $like));
            })
            ->when(
                AppointmentStatus::tryFrom((string) ($filters['status'] ?? '')) !== null,
                fn (Builder $query) => $query->where('status', $filters['status']),
            )
            ->orderBy('appointment_date')
            ->orderBy('token_number');
    }

    /**
     * Active doctors of the current clinic (for pickers).
     *
     * @return Collection<int, User>
     */
    public function activeDoctors(): Collection
    {
        return User::query()
            ->where('clinic_id', $this->clinicId())
            ->where('role', UserRole::Doctor->value)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    /**
     * Next queue token for the clinic on a date (tokens restart each day).
     * Call inside a transaction so the row lock is held until commit.
     */
    public function nextTokenNumber(int $clinicId, CarbonInterface|string $date): int
    {
        $max = Appointment::withTrashed()
            ->where('clinic_id', $clinicId)
            ->whereOnDate('appointment_date', $date)
            ->lockForUpdate()
            ->max('token_number');

        return ((int) $max) + 1;
    }

    /**
     * Book an appointment and issue its queue token. Walk-ins are booked for
     * today and checked in straight away.
     *
     * @param  array<string, mixed>  $data  patient_id, doctor_id, appointment_date, slot_time?, notes?, walk_in?
     */
    public function create(array $data): Appointment
    {
        $clinicId = $this->clinicId();
        $isWalkIn = ! empty($data['walk_in']);

        if ($isWalkIn) {
            $data['appointment_date'] = today()->toDateString();
        } else {
            $this->assertBookable($data['doctor_id'], $data['appointment_date']);
        }

        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($clinicId, $data, $isWalkIn): Appointment {
                    $doctorProfile = $this->doctorProfile($data['doctor_id']);
                    $tokenNumber = $this->nextTokenNumber($clinicId, $data['appointment_date']);

                    $appointment = Appointment::create([
                        'clinic_id' => $clinicId,
                        'patient_id' => $data['patient_id'],
                        'doctor_id' => $data['doctor_id'],
                        'department_id' => $doctorProfile?->department_id,
                        'appointment_date' => $data['appointment_date'],
                        'slot_time' => $isWalkIn ? null : ($data['slot_time'] ?? null),
                        'notes' => $data['notes'] ?? null,
                        'status' => $isWalkIn ? AppointmentStatus::CheckedIn : AppointmentStatus::Scheduled,
                        'visit_type' => $isWalkIn ? 'walk_in' : 'opd',
                        'checked_in_at' => $isWalkIn ? now() : null,
                        'created_by' => $this->tenant->actor()?->id,
                        'token_number' => $tokenNumber,
                    ]);

                    AppointmentToken::create([
                        'clinic_id' => $clinicId,
                        'appointment_id' => $appointment->id,
                        'doctor_id' => $doctorProfile?->id,
                        'token_date' => $data['appointment_date'],
                        'token_number' => $tokenNumber,
                        'status' => 'waiting',
                    ]);

                    $this->notifications->appointmentBooked($appointment);

                    return $appointment->load('token');
                });
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= self::TOKEN_ATTEMPTS) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Reschedule / reassign. Only appointments still in "scheduled" can change.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Appointment $appointment, array $data): Appointment
    {
        if ($appointment->status !== AppointmentStatus::Scheduled) {
            throw ValidationException::withMessages([
                'status' => ['Only scheduled appointments can be edited.'],
            ]);
        }

        $this->assertBookable(
            $data['doctor_id'] ?? $appointment->doctor_id,
            $data['appointment_date'] ?? $appointment->appointment_date,
        );

        return DB::transaction(function () use ($appointment, $data): Appointment {
            $appointment = Appointment::lockForUpdate()->findOrFail($appointment->id);

            $previousDate = $appointment->appointment_date->toDateString();
            $previousSlot = $appointment->slotLabel();
            $previousDoctorId = $appointment->doctor_id;

            $attributes = collect($data)
                ->only(['patient_id', 'doctor_id', 'appointment_date', 'slot_time', 'notes'])
                ->all();

            $newDate = $attributes['appointment_date'] ?? null;

            if ($newDate !== null && ! $appointment->appointment_date->isSameDay($newDate)) {
                // A different day means a fresh position in that day's queue.
                $attributes['token_number'] = $this->nextTokenNumber($appointment->clinic_id, $newDate);
            }

            if (isset($attributes['doctor_id'])) {
                $attributes['department_id'] = $this->doctorProfile($attributes['doctor_id'])?->department_id;
            }

            $appointment->update($attributes);

            $tokenChanges = ['doctor_id' => $this->doctorProfile($appointment->doctor_id)?->id];

            if (isset($attributes['token_number'])) {
                $tokenChanges['token_number'] = $attributes['token_number'];
                $tokenChanges['token_date'] = $appointment->appointment_date;
            }

            AppointmentToken::query()->where('appointment_id', $appointment->id)->update($tokenChanges);

            $appointment->refresh();

            $isRescheduled = $appointment->appointment_date->toDateString() !== $previousDate
                || $appointment->slotLabel() !== $previousSlot
                || $appointment->doctor_id !== $previousDoctorId;

            if ($isRescheduled) {
                $this->notifications->appointmentRescheduled($appointment, $previousDate, $previousSlot);
            }

            return $appointment;
        });
    }

    /**
     * Move the appointment along the status workflow.
     *
     * @throws ValidationException
     */
    public function transition(Appointment $appointment, AppointmentStatus $next, ?string $note = null): Appointment
    {
        return DB::transaction(function () use ($appointment, $next, $note): Appointment {
            $locked = Appointment::lockForUpdate()->findOrFail($appointment->id);

            if (! $locked->status->canTransitionTo($next)) {
                throw ValidationException::withMessages([
                    'status' => [sprintf(
                        'Cannot move an appointment from "%s" to "%s".',
                        $locked->status->label(),
                        $next->label(),
                    )],
                ]);
            }

            $attributes = ['status' => $next];

            if ($next === AppointmentStatus::CheckedIn) {
                $attributes['checked_in_at'] = now();
            }

            if ($next === AppointmentStatus::Completed) {
                $attributes['completed_at'] = now();
            }

            if ($next === AppointmentStatus::Cancelled && filled($note)) {
                $attributes['notes'] = trim(($locked->notes ? $locked->notes."\n" : '').'Cancelled: '.$note);
            }

            $locked->update($attributes);

            $this->syncTokenStatus($locked, $next);

            if ($next === AppointmentStatus::Cancelled) {
                $this->notifications->appointmentCancelled($locked);
            }

            return $locked;
        });
    }

    /**
     * Bring the appointment to "in consultation", checking the patient in on
     * the way if that has not happened yet.
     *
     * @throws ValidationException
     */
    public function startConsultation(Appointment $appointment): Appointment
    {
        $appointment = Appointment::lockForUpdate()->findOrFail($appointment->id);

        if ($appointment->status === AppointmentStatus::InConsult) {
            return $appointment;
        }

        if ($appointment->status === AppointmentStatus::Scheduled) {
            $appointment = $this->transition($appointment, AppointmentStatus::CheckedIn);
        }

        return $this->transition($appointment, AppointmentStatus::InConsult);
    }

    /**
     * Appointments of a day grouped into the OPD board columns.
     *
     * @return array{waiting: SupportCollection, in_consult: SupportCollection, completed: SupportCollection, cancelled: SupportCollection}
     */
    public function opdBoard(CarbonInterface|string $date, int|string|null $doctorId = null): array
    {
        $appointments = $this->query(['date' => Carbon::parse($date)->toDateString(), 'doctor_id' => $doctorId])
            ->reorder('token_number')
            ->get();

        return [
            'waiting' => $appointments->filter(fn (Appointment $appointment): bool => in_array(
                $appointment->status,
                [AppointmentStatus::Scheduled, AppointmentStatus::CheckedIn],
                true,
            ))->values(),
            'in_consult' => $appointments->where('status', AppointmentStatus::InConsult)->values(),
            'completed' => $appointments->where('status', AppointmentStatus::Completed)->values(),
            'cancelled' => $appointments->where('status', AppointmentStatus::Cancelled)->values(),
        ];
    }

    /**
     * Non-cancelled appointment counts per day (Y-m-d => count) for a range.
     *
     * @return SupportCollection<string, int>
     */
    public function dailyCounts(CarbonInterface $from, CarbonInterface $to, int|string|null $doctorId = null): SupportCollection
    {
        return Appointment::query()
            ->selectRaw('DATE(appointment_date) as day, count(*) as total')
            ->whereDateFrom('appointment_date', $from->toDateString())
            ->whereDateTo('appointment_date', $to->toDateString())
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->when($doctorId, fn (Builder $query) => $query->where('doctor_id', $doctorId))
            ->groupBy('day')
            ->pluck('total', 'day')
            ->map(fn ($total): int => (int) $total);
    }

    /**
     * Appointments between two dates grouped by Y-m-d (calendar / week list).
     *
     * @return SupportCollection<string, SupportCollection<int, Appointment>>
     */
    public function betweenDates(CarbonInterface $from, CarbonInterface $to, int|string|null $doctorId = null): SupportCollection
    {
        return Appointment::query()
            ->with(['patient', 'doctor', 'token'])
            ->whereDateFrom('appointment_date', $from->toDateString())
            ->whereDateTo('appointment_date', $to->toDateString())
            ->when($doctorId, fn (Builder $query) => $query->where('doctor_id', $doctorId))
            ->orderBy('appointment_date')
            ->orderBy('slot_time')
            ->orderBy('token_number')
            ->get()
            ->groupBy(fn (Appointment $appointment): string => $appointment->appointment_date->toDateString());
    }

    /**
     * Refuse bookings on clinic holidays or while the doctor is on leave.
     *
     * @throws ValidationException
     */
    private function assertBookable(int|string $doctorUserId, CarbonInterface|string $date): void
    {
        if ($this->doctors->isClinicHoliday($date)) {
            throw ValidationException::withMessages([
                'appointment_date' => ['The clinic is closed on this date (holiday).'],
            ]);
        }

        $profile = $this->doctorProfile($doctorUserId);

        if ($profile !== null && $this->doctors->isOnLeave($profile, $date)) {
            throw ValidationException::withMessages([
                'doctor_id' => ['The selected doctor is on leave on this date.'],
            ]);
        }
    }

    private function doctorProfile(int|string $doctorUserId): ?Doctor
    {
        return Doctor::query()->where('user_id', $doctorUserId)->first();
    }

    private function syncTokenStatus(Appointment $appointment, AppointmentStatus $status): void
    {
        $token = match ($status) {
            AppointmentStatus::InConsult => ['status' => 'called', 'called_at' => now()],
            AppointmentStatus::Completed => ['status' => 'served'],
            AppointmentStatus::Cancelled => ['status' => 'skipped'],
            default => null,
        };

        if ($token !== null) {
            AppointmentToken::query()->where('appointment_id', $appointment->id)->update($token);
        }
    }

    private function clinicId(): int
    {
        return $this->tenant->id() ?? throw new RuntimeException('No clinic in the current context.');
    }
}
