<?php

namespace Tests\Feature;

use App\Enums\ClinicStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\ClinicHoliday;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\DoctorLeave;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\PatientDocument;
use App\Models\PatientMedicalHistory;
use App\Models\Plan;
use App\Models\Prescription;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Models\WhatsAppMessage;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * IDOR / broken access control: every tenant-bound web and API route must
 * answer 404 for another clinic's records, and must not change them.
 */
class CrossClinicAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $ownerA;

    private User $doctorA;

    private Clinic $clinicB;

    private User $ownerB;

    private User $doctorB;

    private User $receptionB;

    /**
     * Records owned by clinic B, keyed by route parameter name.
     *
     * @var array<string, mixed>
     */
    private array $foreign = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seed([PermissionSeeder::class, PlanSeeder::class]);

        $clinicA = $this->makeClinic('clinic-a');
        $this->ownerA = $this->makeUser($clinicA, UserRole::ClinicOwner, 'owner-a@t.test', '9100000001');
        $this->doctorA = $this->makeUser($clinicA, UserRole::Doctor, 'doc-a@t.test', '9100000002');

        $this->clinicB = $this->makeClinic('clinic-b');
        $this->ownerB = $this->makeUser($this->clinicB, UserRole::ClinicOwner, 'owner-b@t.test', '9200000001');
        $this->doctorB = $this->makeUser($this->clinicB, UserRole::Doctor, 'doc-b@t.test', '9200000002');
        $this->receptionB = $this->makeUser($this->clinicB, UserRole::Receptionist, 'rec-b@t.test', '9200000003');

        $this->seedClinicBRecords();

        // Clinic B's flash messages must not bleed into clinic A's requests.
        $this->flushSession();
    }

    private function makeClinic(string $slug): Clinic
    {
        $clinic = Clinic::create(['name' => ucfirst($slug), 'slug' => $slug, 'status' => ClinicStatus::Active]);

        Subscription::withoutGlobalScopes()->create([
            'clinic_id' => $clinic->id,
            'plan_id' => Plan::where('slug', 'premium')->value('id'),
            'status' => SubscriptionStatus::Active,
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);

        return $clinic;
    }

    private function makeUser(Clinic $clinic, UserRole $role, string $email, string $mobile): User
    {
        return User::create([
            'name' => $role->label().' '.$clinic->slug,
            'email' => $email,
            'mobile' => $mobile,
            'password' => 'password',
            'role' => $role,
            'clinic_id' => $clinic->id,
            'is_active' => true,
        ]);
    }

    /**
     * Build clinic B's data through its own users, the same way the app does.
     */
    private function seedClinicBRecords(): void
    {
        Sanctum::actingAs($this->receptionB);
        $patientId = $this->postJson('/api/v1/patients', ['name' => 'Foreign Patient', 'mobile' => '9300000001'])
            ->assertCreated()->json('data.id');
        $appointmentId = $this->postJson('/api/v1/appointments', [
            'patient_id' => $patientId,
            'doctor_id' => $this->doctorB->id,
            'appointment_date' => today()->toDateString(),
        ])->assertCreated()->json('data.id');
        $this->patchJson("/api/v1/appointments/{$appointmentId}/status", ['status' => 'checked_in'])->assertOk();

        Sanctum::actingAs($this->doctorB);
        $consultationId = $this->postJson('/api/v1/consultations', ['appointment_id' => $appointmentId])
            ->assertCreated()->json('data.id');
        $prescriptionId = $this->postJson('/api/v1/prescriptions', [
            'patient_id' => $patientId,
            'diagnosis' => 'Foreign diagnosis',
            'items' => [['medicine_name' => 'Foreign Medicine']],
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->ownerB);
        $invoiceId = $this->postJson('/api/v1/invoices', [
            'patient_id' => $patientId,
            'items' => [['description' => 'Consultation', 'qty' => 1, 'amount' => 500]],
        ])->assertCreated()->json('data.id');

        $this->actingAs($this->ownerB)->post(route('clinic.patients.documents.store', $patientId), [
            'title' => 'Foreign report',
            'file' => UploadedFile::fake()->create('report.pdf', 20, 'application/pdf'),
        ])->assertRedirect();

        $this->actingAs($this->ownerB)->post(route('clinic.doctors.store'), [
            'name' => 'Foreign Doctor',
            'email' => 'foreign.doc@t.test',
            'mobile' => '9200000009',
            'password' => 'secret-pass-1',
            'specialization' => 'General',
            'registration_no' => 'REG-B',
            'consultation_fee' => 500,
            'slot_duration_minutes' => 15,
        ])->assertRedirect();

        $doctor = Doctor::withoutGlobalScopes()->where('clinic_id', $this->clinicB->id)->firstOrFail();
        $patient = Patient::withoutGlobalScopes()->findOrFail($patientId);
        $consultation = Consultation::withoutGlobalScopes()->findOrFail($consultationId);

        $this->foreign = [
            'patient' => $patient,
            'appointment' => Appointment::withoutGlobalScopes()->findOrFail($appointmentId),
            'consultation' => $consultation,
            'prescription' => Prescription::withoutGlobalScopes()->findOrFail($prescriptionId),
            'prescriptionItem' => Prescription::withoutGlobalScopes()->findOrFail($prescriptionId)->items()->withoutGlobalScopes()->firstOrFail(),
            'invoice' => Invoice::withoutGlobalScopes()->findOrFail($invoiceId),
            'document' => PatientDocument::withoutGlobalScopes()->where('patient_id', $patientId)->firstOrFail(),
            'doctor' => $doctor,
            'staff' => $this->receptionB,
            'history' => PatientMedicalHistory::withoutGlobalScopes()->create([
                'clinic_id' => $this->clinicB->id,
                'patient_id' => $patientId,
                'condition_name' => 'Foreign condition',
            ]),
            'allergy' => PatientAllergy::withoutGlobalScopes()->create([
                'clinic_id' => $this->clinicB->id,
                'patient_id' => $patientId,
                'allergen' => 'Foreign allergen',
            ]),
            'holiday' => ClinicHoliday::withoutGlobalScopes()->create([
                'clinic_id' => $this->clinicB->id,
                'holiday_date' => today()->addDays(10)->toDateString(),
                'title' => 'Foreign holiday',
            ]),
            'leave' => DoctorLeave::withoutGlobalScopes()->create([
                'clinic_id' => $this->clinicB->id,
                'doctor_id' => $doctor->id,
                'start_date' => today()->addDays(3)->toDateString(),
                'end_date' => today()->addDays(4)->toDateString(),
            ]),
            'message' => WhatsAppMessage::factory()->create(['clinic_id' => $this->clinicB->id]),
            'subscriptionInvoice' => $this->makeSubscriptionInvoice(),
        ];
    }

    private function makeSubscriptionInvoice(): SubscriptionInvoice
    {
        $subscription = Subscription::withoutGlobalScopes()->where('clinic_id', $this->clinicB->id)->firstOrFail();

        $payment = SubscriptionPayment::withoutGlobalScopes()->create([
            'subscription_id' => $subscription->id,
            'clinic_id' => $this->clinicB->id,
            'transaction_no' => 'TXN-B-1',
            'amount' => 2948.82,
            'currency' => 'INR',
            'gateway' => 'razorpay',
            'status' => 'success',
            'paid_at' => now(),
        ]);

        return SubscriptionInvoice::factory()->create([
            'clinic_id' => $this->clinicB->id,
            'subscription_id' => $subscription->id,
            'transaction_id' => $payment->id,
        ]);
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: array<string, string>}>
     */
    private function webRoutes(): array
    {
        return [
            ['get', 'clinic.patients.show', ['patient' => 'patient']],
            ['get', 'clinic.patients.edit', ['patient' => 'patient']],
            ['put', 'clinic.patients.update', ['patient' => 'patient']],
            ['delete', 'clinic.patients.destroy', ['patient' => 'patient']],
            ['post', 'clinic.patients.histories.store', ['patient' => 'patient']],
            ['delete', 'clinic.patients.histories.destroy', ['patient' => 'patient', 'history' => 'history']],
            ['post', 'clinic.patients.allergies.store', ['patient' => 'patient']],
            ['delete', 'clinic.patients.allergies.destroy', ['patient' => 'patient', 'allergy' => 'allergy']],
            ['post', 'clinic.patients.documents.store', ['patient' => 'patient']],
            ['get', 'clinic.patients.documents.show', ['patient' => 'patient', 'document' => 'document']],
            ['delete', 'clinic.patients.documents.destroy', ['patient' => 'patient', 'document' => 'document']],
            ['post', 'clinic.patients.consent.store', ['patient' => 'patient']],
            ['get', 'clinic.appointments.show', ['appointment' => 'appointment']],
            ['get', 'clinic.appointments.edit', ['appointment' => 'appointment']],
            ['put', 'clinic.appointments.update', ['appointment' => 'appointment']],
            ['patch', 'clinic.appointments.status', ['appointment' => 'appointment']],
            ['get', 'clinic.consultations.show', ['consultation' => 'consultation']],
            ['get', 'clinic.consultations.edit', ['consultation' => 'consultation']],
            ['put', 'clinic.consultations.update', ['consultation' => 'consultation']],
            ['post', 'clinic.consultations.prescriptions.store', ['consultation' => 'consultation']],
            ['delete', 'clinic.prescription-items.destroy', ['prescriptionItem' => 'prescriptionItem']],
            ['get', 'clinic.prescriptions.show', ['prescription' => 'prescription']],
            ['get', 'clinic.prescriptions.edit', ['prescription' => 'prescription']],
            ['put', 'clinic.prescriptions.update', ['prescription' => 'prescription']],
            ['post', 'clinic.prescriptions.finalize', ['prescription' => 'prescription']],
            ['get', 'clinic.prescriptions.amend', ['prescription' => 'prescription']],
            ['get', 'clinic.prescriptions.pdf', ['prescription' => 'prescription']],
            ['get', 'clinic.prescriptions.print', ['prescription' => 'prescription']],
            ['post', 'clinic.prescriptions.share', ['prescription' => 'prescription']],
            ['get', 'clinic.invoices.show', ['invoice' => 'invoice']],
            ['get', 'clinic.invoices.edit', ['invoice' => 'invoice']],
            ['put', 'clinic.invoices.update', ['invoice' => 'invoice']],
            ['patch', 'clinic.invoices.issue', ['invoice' => 'invoice']],
            ['post', 'clinic.invoices.pay', ['invoice' => 'invoice']],
            ['patch', 'clinic.invoices.cancel', ['invoice' => 'invoice']],
            ['get', 'clinic.doctors.show', ['doctor' => 'doctor']],
            ['get', 'clinic.doctors.edit', ['doctor' => 'doctor']],
            ['put', 'clinic.doctors.update', ['doctor' => 'doctor']],
            ['patch', 'clinic.doctors.deactivate', ['doctor' => 'doctor']],
            ['get', 'clinic.doctors.availability', ['doctor' => 'doctor']],
            ['get', 'clinic.doctors.schedule.edit', ['doctor' => 'doctor']],
            ['put', 'clinic.doctors.schedule.update', ['doctor' => 'doctor']],
            ['put', 'clinic.holidays.update', ['holiday' => 'holiday']],
            ['delete', 'clinic.holidays.destroy', ['holiday' => 'holiday']],
            ['get', 'clinic.leaves.edit', ['leave' => 'leave']],
            ['put', 'clinic.leaves.update', ['leave' => 'leave']],
            ['delete', 'clinic.leaves.destroy', ['leave' => 'leave']],
            ['post', 'clinic.notifications.retry', ['message' => 'message']],
            ['get', 'clinic.subscription.invoices.download', ['invoice' => 'subscriptionInvoice']],
        ];
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function apiRoutes(): array
    {
        return [
            ['get', '/api/v1/patients/{patient}'],
            ['put', '/api/v1/patients/{patient}'],
            ['delete', '/api/v1/patients/{patient}'],
            ['get', '/api/v1/patients/{patient}/prescriptions'],
            ['get', '/api/v1/appointments/{appointment}'],
            ['put', '/api/v1/appointments/{appointment}'],
            ['patch', '/api/v1/appointments/{appointment}/status'],
            ['get', '/api/v1/consultations/{consultation}'],
            ['put', '/api/v1/consultations/{consultation}'],
            ['post', '/api/v1/consultations/{consultation}/prescriptions'],
            ['delete', '/api/v1/prescription-items/{prescriptionItem}'],
            ['get', '/api/v1/prescriptions/{prescription}'],
            ['put', '/api/v1/prescriptions/{prescription}'],
            ['post', '/api/v1/prescriptions/{prescription}/finalize'],
            ['get', '/api/v1/prescriptions/{prescription}/pdf'],
            ['get', '/api/v1/invoices/{invoice}'],
            ['put', '/api/v1/invoices/{invoice}'],
            ['post', '/api/v1/invoices/{invoice}/issue'],
            ['post', '/api/v1/invoices/{invoice}/pay'],
            ['post', '/api/v1/invoices/{invoice}/cancel'],
            ['get', '/api/v1/staff/{staff}'],
            ['put', '/api/v1/staff/{staff}'],
            ['get', '/api/v1/subscription/invoices/{subscriptionInvoice}'],
        ];
    }

    private function assertClinicBUntouched(): void
    {
        $patient = Patient::withoutGlobalScopes()->find($this->foreign['patient']->id);

        $this->assertNotNull($patient, 'Foreign patient was deleted.');
        $this->assertSame('Foreign Patient', $patient->name);
        $this->assertSame('draft', Prescription::withoutGlobalScopes()->find($this->foreign['prescription']->id)->status);
        $this->assertSame(
            $this->foreign['invoice']->status,
            Invoice::withoutGlobalScopes()->find($this->foreign['invoice']->id)->status,
        );
        $this->assertTrue(User::find($this->receptionB->id)->is_active);
        $this->assertNotNull(PatientDocument::withoutGlobalScopes()->find($this->foreign['document']->id));
        $this->assertSame(1, PatientMedicalHistory::withoutGlobalScopes()->where('patient_id', $patient->id)->count());
        $this->assertSame(1, PatientAllergy::withoutGlobalScopes()->where('patient_id', $patient->id)->count());
    }

    public function test_web_routes_hide_other_clinics_records(): void
    {
        foreach ([$this->ownerA, $this->doctorA] as $user) {
            foreach ($this->webRoutes() as [$method, $name, $parameters]) {
                $url = route($name, array_map(fn (string $key) => $this->foreign[$key], $parameters));

                $response = $this->actingAs($user)->{$method}($url, ['name' => 'Hijacked', 'status' => 'cancelled']);

                $this->assertContains(
                    $response->status(),
                    [403, 404],
                    "{$user->role->value} {$method} {$name} returned {$response->status()}",
                );
                $this->assertStringNotContainsString('Foreign Patient', (string) $response->getContent(), "{$name} leaked data");
            }
        }

        $this->assertClinicBUntouched();
    }

    public function test_api_routes_hide_other_clinics_records(): void
    {
        foreach ([$this->ownerA, $this->doctorA] as $user) {
            Sanctum::actingAs($user);

            foreach ($this->apiRoutes() as [$method, $uri]) {
                $url = preg_replace_callback('/\{(\w+)\}/', fn (array $match) => (string) $this->foreign[$match[1]]->getKey(), $uri);

                $response = $this->json($method, $url, ['name' => 'Hijacked', 'status' => 'cancelled', 'is_active' => false]);

                $this->assertContains(
                    $response->status(),
                    [403, 404],
                    "{$user->role->value} {$method} {$uri} returned {$response->status()}",
                );
                $this->assertStringNotContainsString('Foreign Patient', (string) $response->getContent(), "{$uri} leaked data");
            }
        }

        $this->assertClinicBUntouched();
    }

    public function test_list_endpoints_never_include_other_clinics_rows(): void
    {
        Sanctum::actingAs($this->ownerA);

        foreach (['/api/v1/patients', '/api/v1/appointments', '/api/v1/consultations', '/api/v1/prescriptions', '/api/v1/invoices', '/api/v1/staff'] as $uri) {
            $response = $this->getJson($uri.'?per_page=100')->assertOk();

            $this->assertStringNotContainsString('Foreign', (string) $response->getContent(), "{$uri} leaked clinic B rows");
        }

        foreach (['clinic.patients.index', 'clinic.appointments.index', 'clinic.prescriptions.index', 'clinic.invoices.index', 'clinic.staff.index', 'clinic.doctors.index'] as $name) {
            $this->actingAs($this->ownerA)->get(route($name, ['date' => today()->toDateString()]))
                ->assertOk()
                ->assertDontSee('Foreign Patient')
                ->assertDontSee('Foreign Doctor');
        }
    }

    public function test_foreign_ids_in_payloads_are_rejected(): void
    {
        $foreignPatient = $this->foreign['patient']->id;

        Sanctum::actingAs($this->ownerA);
        $this->postJson('/api/v1/appointments', [
            'patient_id' => $foreignPatient,
            'doctor_id' => $this->doctorA->id,
            'appointment_date' => today()->toDateString(),
        ])->assertUnprocessable()->assertJsonValidationErrors('patient_id');

        $this->postJson('/api/v1/appointments', [
            'patient_id' => $foreignPatient,
            'doctor_id' => $this->doctorB->id,
            'appointment_date' => today()->toDateString(),
        ])->assertUnprocessable()->assertJsonValidationErrors(['patient_id', 'doctor_id']);

        $this->postJson('/api/v1/invoices', [
            'patient_id' => $foreignPatient,
            'items' => [['description' => 'X', 'qty' => 1, 'amount' => 1]],
        ])->assertUnprocessable()->assertJsonValidationErrors('patient_id');

        $this->postJson('/api/v1/invoices', [
            'appointment_id' => $this->foreign['appointment']->id,
            'items' => [['description' => 'X', 'qty' => 1, 'amount' => 1]],
        ])->assertUnprocessable()->assertJsonValidationErrors('appointment_id');

        Sanctum::actingAs($this->doctorA);
        $this->postJson('/api/v1/consultations', ['appointment_id' => $this->foreign['appointment']->id])
            ->assertUnprocessable();
        $this->postJson('/api/v1/prescriptions', [
            'patient_id' => $foreignPatient,
            'diagnosis' => 'X',
            'items' => [['medicine_name' => 'X']],
        ])->assertUnprocessable()->assertJsonValidationErrors('patient_id');
        $this->postJson('/api/v1/prescriptions', [
            'consultation_id' => $this->foreign['consultation']->id,
            'diagnosis' => 'X',
            'items' => [['medicine_name' => 'X']],
        ])->assertUnprocessable()->assertJsonValidationErrors('consultation_id');

        $this->assertSame(0, Appointment::withoutGlobalScopes()->where('patient_id', $foreignPatient)->where('clinic_id', '!=', $this->clinicB->id)->count());
        $this->assertSame(1, Invoice::withoutGlobalScopes()->where('patient_id', $foreignPatient)->count());
    }

    public function test_clinic_id_in_payload_cannot_plant_records_in_another_clinic(): void
    {
        Sanctum::actingAs($this->ownerA);

        $id = $this->postJson('/api/v1/patients', [
            'name' => 'Planted',
            'mobile' => '9400000001',
            'clinic_id' => $this->clinicB->id,
        ])->assertCreated()->json('data.id');

        $this->assertSame($this->ownerA->clinic_id, Patient::withoutGlobalScopes()->findOrFail($id)->clinic_id);

        $this->putJson('/api/v1/patients/'.$id, ['name' => 'Planted', 'mobile' => '9400000001', 'clinic_id' => $this->clinicB->id])->assertOk();
        $this->assertSame($this->ownerA->clinic_id, Patient::withoutGlobalScopes()->findOrFail($id)->clinic_id);
    }

    public function test_user_cannot_switch_into_a_clinic_they_do_not_belong_to(): void
    {
        Sanctum::actingAs($this->ownerA);

        $this->postJson('/api/v1/auth/select-clinic', ['clinic_id' => $this->clinicB->id])->assertForbidden();
        $this->assertSame($this->ownerA->clinic_id, $this->ownerA->fresh()->clinic_id);

        // The X-Clinic-Id header is only honoured for super admins.
        $this->withHeader('X-Clinic-Id', (string) $this->clinicB->id)
            ->getJson('/api/v1/patients/'.$this->foreign['patient']->id)
            ->assertNotFound();
    }
}
