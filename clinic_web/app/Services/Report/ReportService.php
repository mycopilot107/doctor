<?php

namespace App\Services\Report;

use App\Enums\AppointmentStatus;
use App\Enums\InvoiceStatus;
use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Patient;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReportService
{
    /**
     * Clinic report for a date range. Pass a doctor user id to limit the
     * report to that doctor's visits and the invoices billed for them. The
     * monthly trend and doctor-wise revenue are only built when $advanced.
     *
     * @return array<string, mixed>
     */
    public function build(CarbonInterface $from, CarbonInterface $to, ?int $doctorId = null, bool $advanced = true): array
    {
        $paidInvoices = fn (): Builder => Invoice::query()
            ->where('invoices.status', InvoiceStatus::Paid->value)
            ->whereDateFrom('invoices.paid_at', $from->toDateString())
            ->whereDateTo('invoices.paid_at', $to->toDateString())
            ->when($doctorId, fn (Builder $query) => $query->whereIn(
                'invoices.appointment_id',
                Appointment::query()->where('doctor_id', $doctorId)->select('id'),
            ));

        $appointments = fn (): Builder => Appointment::query()
            ->whereDateFrom('appointment_date', $from->toDateString())
            ->whereDateTo('appointment_date', $to->toDateString())
            ->when($doctorId, fn (Builder $query) => $query->where('doctor_id', $doctorId));

        $totalRevenue = (float) $paidInvoices()->sum('invoices.amount_paid');
        $doctorRevenue = $advanced ? $this->doctorRevenue($paidInvoices, $doctorId) : collect();

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'total_revenue' => $totalRevenue,
            'paid_invoice_count' => $paidInvoices()->count(),
            'outstanding' => (float) Invoice::query()->where('status', InvoiceStatus::Unpaid->value)->sum('balance_due'),
            'daily_revenue' => $this->revenueBy($paidInvoices, $this->dayExpression('invoices.paid_at')),
            'monthly_revenue' => $advanced ? $this->revenueBy($paidInvoices, $this->monthExpression('invoices.paid_at')) : collect(),
            'doctor_revenue' => $doctorRevenue,
            'unassigned_revenue' => $advanced ? max($totalRevenue - (float) $doctorRevenue->sum('revenue'), 0) : 0,
            'advanced' => $advanced,
            'payment_methods' => $this->paymentMethods($paidInvoices),
            'patients' => [
                'new' => Patient::query()
                    ->whereDateFrom('created_at', $from->toDateString())
                    ->whereDateTo('created_at', $to->toDateString())
                    ->count(),
                'total' => Patient::query()->count(),
                'seen' => $appointments()
                    ->where('status', '!=', AppointmentStatus::Cancelled->value)
                    ->distinct()
                    ->count('patient_id'),
            ],
            'appointments_total' => $appointments()->count(),
            'appointments_by_status' => $this->appointmentsByStatus($appointments),
        ];
    }

    /**
     * @param  callable(): Builder  $paidInvoices
     * @return Collection<int, object{period: string, invoices: int, revenue: float}>
     */
    private function revenueBy(callable $paidInvoices, string $expression): Collection
    {
        return $paidInvoices()
            ->selectRaw("{$expression} as period, count(*) as invoices, sum(invoices.amount_paid) as revenue")
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->map(fn ($row): object => (object) [
                'period' => (string) $row->period,
                'invoices' => (int) $row->invoices,
                'revenue' => (float) $row->revenue,
            ]);
    }

    /**
     * Revenue per doctor via the visit each invoice was billed for.
     *
     * @param  callable(): Builder  $paidInvoices
     * @return Collection<int, object{doctor_id: int, doctor: string, invoices: int, revenue: float}>
     */
    private function doctorRevenue(callable $paidInvoices, ?int $doctorId): Collection
    {
        return $paidInvoices()
            ->join('appointments', 'appointments.id', '=', 'invoices.appointment_id')
            ->join('users', 'users.id', '=', 'appointments.doctor_id')
            ->when($doctorId, fn (Builder $query) => $query->where('appointments.doctor_id', $doctorId))
            ->selectRaw('users.id as doctor_id, users.name as doctor, count(invoices.id) as invoices, sum(invoices.amount_paid) as revenue')
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('revenue')
            ->get()
            ->map(fn ($row): object => (object) [
                'doctor_id' => (int) $row->doctor_id,
                'doctor' => (string) $row->doctor,
                'invoices' => (int) $row->invoices,
                'revenue' => (float) $row->revenue,
            ]);
    }

    /**
     * @param  callable(): Builder  $paidInvoices
     * @return Collection<int, object{method: string, label: string, invoices: int, revenue: float}>
     */
    private function paymentMethods(callable $paidInvoices): Collection
    {
        return $paidInvoices()
            ->selectRaw('invoices.payment_method as method, count(*) as invoices, sum(invoices.amount_paid) as revenue')
            ->groupBy('invoices.payment_method')
            ->orderByDesc('revenue')
            ->get()
            ->map(fn ($row): object => (object) [
                'method' => (string) $row->method,
                'label' => Invoice::PAYMENT_METHODS[(string) $row->method] ?? ($row->method ?: 'Unspecified'),
                'invoices' => (int) $row->invoices,
                'revenue' => (float) $row->revenue,
            ]);
    }

    /**
     * Counts for every status (zero-filled), keyed by status value.
     *
     * @param  callable(): Builder  $appointments
     * @return array<string, array{label: string, badge: string, count: int}>
     */
    private function appointmentsByStatus(callable $appointments): array
    {
        $counts = $appointments()
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $result = [];

        foreach (AppointmentStatus::cases() as $status) {
            $result[$status->value] = [
                'label' => $status->label(),
                'badge' => $status->badgeClass(),
                'count' => (int) ($counts[$status->value] ?? 0),
            ];
        }

        return $result;
    }

    private function dayExpression(string $column): string
    {
        return "DATE({$column})";
    }

    private function monthExpression(string $column): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', {$column})"
            : "DATE_FORMAT({$column}, '%Y-%m')";
    }
}
