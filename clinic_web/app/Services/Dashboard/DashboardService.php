<?php

namespace App\Services\Dashboard;

use App\Enums\AppointmentStatus;
use App\Enums\InvoiceStatus;
use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class DashboardService
{
    /**
     * Headline numbers for the clinic dashboard. Doctors only see their own
     * appointments; revenue figures need the billing permission.
     *
     * @return array{
     *     today_appointments: int,
     *     total_patients: int,
     *     new_patients: int,
     *     returning_patients: int,
     *     today_revenue: string|null,
     *     pending_payments: string|null,
     *     upcoming_appointments: Collection<int, Appointment>,
     *     visit_stats: array{labels: array<int, string>, counts: array<int, int>}
     * }
     */
    public function metrics(User $user): array
    {
        $today = today();
        $doctorId = $user->isDoctor() ? $user->id : null;
        $showRevenue = $user->hasPermission('billing.view');

        $appointments = fn (): Builder => Appointment::query()
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->when($doctorId, fn (Builder $query) => $query->where('doctor_id', $doctorId));

        return [
            'today_appointments' => $appointments()->whereOnDate('appointment_date', $today)->count(),
            'total_patients' => Patient::query()->count(),
            'new_patients' => Patient::query()->whereOnDate('created_at', $today)->count(),
            'returning_patients' => $this->returningPatients(),
            'today_revenue' => $showRevenue ? $this->todayRevenue() : null,
            'pending_payments' => $showRevenue ? $this->pendingPayments() : null,
            'upcoming_appointments' => Appointment::query()
                ->with(['patient', 'doctor', 'token'])
                ->where('status', AppointmentStatus::Scheduled->value)
                ->whereDateFrom('appointment_date', $today)
                ->when($doctorId, fn (Builder $query) => $query->where('doctor_id', $doctorId))
                ->orderBy('appointment_date')
                ->orderBy('slot_time')
                ->orderBy('token_number')
                ->limit(10)
                ->get(),
            'visit_stats' => $this->visitStats($appointments, 7),
        ];
    }

    /**
     * Patients who have had more than one (non-cancelled) visit, which covers
     * anyone booked today who was also seen before.
     */
    private function returningPatients(): int
    {
        return Appointment::query()
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->groupBy('patient_id')
            ->havingRaw('count(*) > 1')
            ->pluck('patient_id')
            ->count();
    }

    private function todayRevenue(): string
    {
        $total = Invoice::query()
            ->where('status', InvoiceStatus::Paid->value)
            ->whereOnDate('paid_at', today())
            ->sum('amount_paid');

        return number_format((float) $total, 2, '.', '');
    }

    private function pendingPayments(): string
    {
        $total = Invoice::query()
            ->where('status', InvoiceStatus::Unpaid->value)
            ->sum('balance_due');

        return number_format((float) $total, 2, '.', '');
    }

    /**
     * Visits per day for the last $days days (oldest first), zero-filled.
     *
     * @param  callable(): Builder  $appointments
     * @return array{labels: array<int, string>, counts: array<int, int>}
     */
    private function visitStats(callable $appointments, int $days): array
    {
        $from = today()->subDays($days - 1);

        $perDay = $appointments()
            ->selectRaw('DATE(appointment_date) as day, count(*) as total')
            ->whereDateFrom('appointment_date', $from)
            ->whereDateTo('appointment_date', today())
            ->groupBy('day')
            ->pluck('total', 'day');

        $labels = [];
        $counts = [];

        for ($i = 0; $i < $days; $i++) {
            $day = $from->copy()->addDays($i);
            $labels[] = $day->format('d M');
            $counts[] = (int) ($perDay[$day->toDateString()] ?? 0);
        }

        return ['labels' => $labels, 'counts' => $counts];
    }
}
