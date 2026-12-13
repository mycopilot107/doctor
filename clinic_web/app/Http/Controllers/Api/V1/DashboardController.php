<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AppointmentStatus;
use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AppointmentResource;
use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        $today = now()->toDateString();
        $user = $request->user();
        $canSeeBilling = $user->hasPermission('billing.view') || $user->isClinicOwner();

        $summary = [
            'patients_total' => Patient::query()->count(),
            'appointments_today' => Appointment::query()
                ->whereOnDate('appointment_date', $today)
                ->count(),
            'appointments_pending' => Appointment::query()
                ->whereOnDate('appointment_date', $today)
                ->whereIn('status', [
                    AppointmentStatus::Scheduled,
                    AppointmentStatus::CheckedIn,
                    AppointmentStatus::InConsult,
                ])
                ->count(),
            // Billing figures stay null for roles without billing access.
            'invoices_unpaid' => $canSeeBilling
                ? Invoice::query()->where('status', InvoiceStatus::Unpaid)->count()
                : null,
            'revenue_today' => $canSeeBilling
                ? (float) Invoice::query()
                    ->where('status', InvoiceStatus::Paid)
                    ->whereOnDate('paid_at', $today)
                    ->sum('total')
                : null,
        ];

        if ($user->isDoctor()) {
            $summary += $this->doctorExtras($request, $today);
        }

        return response()->json(['data' => $summary]);
    }

    /**
     * Doctor-only figures, always scoped to the authenticated doctor.
     * `today_earnings` stays null unless the user may see billing figures.
     *
     * @return array<string, mixed>
     */
    private function doctorExtras(Request $request, string $today): array
    {
        $user = $request->user();

        $ownAppointments = fn (): Builder => Appointment::query()->where('doctor_id', $user->id);
        $canSeeEarnings = $user->hasPermission('billing.view') || $user->isClinicOwner();

        $upcoming = $ownAppointments()
            ->with(['patient', 'doctor'])
            ->whereIn('status', [AppointmentStatus::Scheduled, AppointmentStatus::CheckedIn])
            ->whereDateFrom('appointment_date', $today)
            ->orderBy('appointment_date')
            ->orderBy('slot_time')
            ->orderBy('token_number')
            ->limit(5)
            ->get();

        return [
            'today_appointments' => $ownAppointments()
                ->whereOnDate('appointment_date', $today)
                ->where('status', '!=', AppointmentStatus::Cancelled)
                ->count(),
            'waiting_patients' => $ownAppointments()
                ->whereOnDate('appointment_date', $today)
                ->where('status', AppointmentStatus::CheckedIn)
                ->count(),
            'completed_consultations_today' => $ownAppointments()
                ->whereOnDate('appointment_date', $today)
                ->where('status', AppointmentStatus::Completed)
                ->count(),
            'upcoming' => AppointmentResource::collection($upcoming)->resolve($request),
            'today_earnings' => $canSeeEarnings
                ? (float) Invoice::query()
                    ->where('status', InvoiceStatus::Paid)
                    ->whereOnDate('paid_at', $today)
                    ->whereHas('appointment', fn (Builder $appointment) => $appointment->where('doctor_id', $user->id))
                    ->sum('total')
                : null,
        ];
    }
}
