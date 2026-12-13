<?php

namespace App\Services\Notification;

use App\Enums\ConsentStatus;
use App\Models\Patient;
use App\Models\PatientNotificationConsent;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;

/**
 * WhatsApp opt-in / opt-out. Consent history is append-only; the current
 * state is mirrored on the patient row for fast eligibility checks.
 */
class PatientConsentService
{
    /**
     * Record a consent decision. A repeat of the current state is ignored so
     * the history only contains real changes.
     */
    public function record(
        Patient $patient,
        ConsentStatus $status,
        string $source,
        ?int $recordedBy = null,
        ?string $notes = null,
    ): ?PatientNotificationConsent {
        if ($status === ConsentStatus::Unknown || $patient->whatsapp_consent_status === $status) {
            return null;
        }

        return DB::transaction(function () use ($patient, $status, $source, $recordedBy, $notes): PatientNotificationConsent {
            $now = now();

            $consent = PatientNotificationConsent::create([
                'clinic_id' => $patient->clinic_id,
                'patient_id' => $patient->id,
                'channel' => 'whatsapp',
                'status' => $status,
                'source' => $source,
                'recorded_by' => $recordedBy,
                'notes' => $notes,
                'recorded_at' => $now,
            ]);

            $patient->forceFill([
                'whatsapp_consent_status' => $status,
                'whatsapp_consent_at' => $now,
            ])->save();

            return $consent;
        });
    }

    public function hasOptedIn(Patient $patient): bool
    {
        return $patient->whatsapp_consent_status === ConsentStatus::OptedIn;
    }

    /**
     * Apply a patient's own WhatsApp reply (STOP / START) to every patient
     * record that uses this number, in any clinic. Runs without a tenant
     * context (webhook).
     *
     * @return int Number of patient records changed
     */
    public function recordFromInbound(string $whatsAppId, ConsentStatus $status): int
    {
        $changed = 0;
        $suffix = PhoneNumber::nationalSignificant($whatsAppId);

        if (strlen($suffix) < 10) {
            return 0;
        }

        Patient::withoutGlobalScopes()
            ->where('mobile', 'like', '%'.$suffix)
            ->orWhere('mobile', 'like', '%'.substr($suffix, 0, 5).'%'.substr($suffix, 5))
            ->get()
            ->filter(fn (Patient $patient): bool => PhoneNumber::toWhatsAppId($patient->mobile) === $whatsAppId)
            ->each(function (Patient $patient) use ($status, &$changed): void {
                if ($this->record($patient, $status, 'patient_reply', null, 'Reply received on WhatsApp') !== null) {
                    $changed++;
                }
            });

        return $changed;
    }
}
