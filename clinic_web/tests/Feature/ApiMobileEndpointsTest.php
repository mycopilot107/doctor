<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\ClinicStatus;
use App\Enums\InvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\ClinicUser;
use App\Models\Doctor;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\PatientDocument;
use App\Models\PatientMedicalHistory;
use App\Models\Plan;
use App\Models\Prescription;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Patient\PatientService;
use App\Support\TenantContext;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Endpoints added for the Flutter doctor app: richer /auth/me, clinic
 * switching, password/profile self-service, doctor dashboard, patient
 * detail and digital prescriptions.
 */
class ApiMobileEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private Clinic $secondClinic;

    private User $owner;

    private User $doctor;

    private User $reception;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PermissionSeeder::class, PlanSeeder::class]);

        $this->clinic = $this->makeClinic('Demo Clinic', 'demo');
        $this->secondClinic = $this->makeClinic('Second Clinic', 'second');

        $this->owner = $this->makeUser(UserRole::ClinicOwner, 'owner@t.test', '9000000001');
        $this->doctor = $this->makeUser(UserRole::Doctor, 'doc@t.test', '9000000002');
        $this->reception = $this->makeUser(UserRole::Receptionist, 'rec@t.test', '9000000003');

        Doctor::create([
            'clinic_id' => $this->clinic->id,
            'user_id' => $this->doctor->id,
            'registration_no' => 'REG-4242',
            'qualification' => 'MBBS, MD',
            'specialization' => 'General Medicine',
            'consultation_fee' => 500,
            'slot_duration_minutes' => 20,
        ]);

        $this->addMembership($this->doctor, $this->clinic, true);
        $this->addMembership($this->doctor, $this->secondClinic, false);

        app(TenantContext::class)->set($this->clinic->id, $this->owner);
        $this->patient = app(PatientService::class)->create([
            'name' => 'Asha Rao',
            'mobile' => '9876543210',
            'gender' => 'female',
            'dob' => '1990-01-01',
        ]);
    }

    private function makeClinic(string $name, string $slug): Clinic
    {
        $clinic = Clinic::create([
            'name' => $name,
            'slug' => $slug,
            'status' => ClinicStatus::Active,
            'phone' => '0800111222',
            'address' => '1 Main Street',
            'timings' => ['mon' => ['open' => '09:00', 'close' => '17:00']],
            'default_consultation_fee' => 300,
        ]);

        Subscription::withoutGlobalScopes()->create([
            'clinic_id' => $clinic->id,
            'plan_id' => Plan::where('slug', 'premium')->value('id'),
            'status' => SubscriptionStatus::Active,
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);

        return $clinic;
    }

    private function makeUser(UserRole $role, string $email, string $mobile): User
    {
        return User::create([
            'name' => $role->label().' '.$mobile,
            'email' => $email,
            'mobile' => $mobile,
            'password' => 'password',
            'role' => $role,
            'clinic_id' => $this->clinic->id,
            'is_active' => true,
        ]);
    }

    private function addMembership(User $user, Clinic $clinic, bool $primary): ClinicUser
    {
        return ClinicUser::create([
            'clinic_id' => $clinic->id,
            'user_id' => $user->id,
            'role_id' => Role::where('slug', $user->role->value)->value('id'),
            'is_primary' => $primary,
            'is_active' => true,
            'joined_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function prescriptionPayload(array $overrides = []): array
    {
        return array_merge([
            'patient_id' => $this->patient->id,
            'diagnosis' => 'Typed diagnosis',
            'symptoms' => 'Typed symptoms',
            'items' => [
                ['medicine_name' => 'Typed Medicine A', 'dosage' => '1 tab', 'frequency' => '1-0-1', 'food_timing' => 'after_food'],
                ['medicine_name' => 'Typed Medicine B'],
            ],
        ], $overrides);
    }

    private function makeAppointment(AppointmentStatus $status, ?User $doctor = null, ?string $date = null): Appointment
    {
        app(TenantContext::class)->set($this->clinic->id, $this->owner);

        return Appointment::create([
            'clinic_id' => $this->clinic->id,
            'patient_id' => $this->patient->id,
            'doctor_id' => ($doctor ?? $this->doctor)->id,
            'appointment_date' => $date ?? today()->toDateString(),
            'slot_time' => '10:00:00',
            'status' => $status,
            'token_number' => Appointment::withoutGlobalScopes()->count() + 1,
        ]);
    }

    public function test_login_then_me_returns_permissions_doctor_profile_clinic_and_memberships(): void
    {
        $login = $this->postJson('/api/v1/auth/login', ['login' => 'doc@t.test', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('user.doctor_profile.registration_no', 'REG-4242');

        $this->withToken($login->json('token'))
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.role', 'doctor')
            ->assertJsonPath('data.doctor_profile.specialization', 'General Medicine')
            ->assertJsonPath('data.doctor_profile.qualification', 'MBBS, MD')
            ->assertJsonPath('data.doctor_profile.slot_duration_minutes', 20)
            ->assertJsonPath('data.doctor_profile.consultation_fee', '500.00')
            ->assertJsonPath('data.clinic.address', '1 Main Street')
            ->assertJsonPath('data.clinic.phone', '0800111222')
            ->assertJsonPath('data.clinic.default_consultation_fee', '300.00')
            ->assertJsonPath('data.clinic.timings.mon.open', '09:00')
            ->assertJsonStructure(['data' => ['clinic' => ['logo_url']]])
            ->assertJsonFragment(['prescriptions.create'])
            ->assertJsonCount(2, 'data.memberships')
            ->assertJsonPath('data.memberships.0.clinic_id', $this->clinic->id)
            ->assertJsonPath('data.memberships.0.clinic_name', 'Demo Clinic')
            ->assertJsonPath('data.memberships.0.role_slug', 'doctor')
            ->assertJsonPath('data.memberships.0.is_primary', true);
    }

    public function test_non_doctor_has_null_doctor_profile(): void
    {
        Sanctum::actingAs($this->reception);

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.doctor_profile', null)
            ->assertJsonPath('data.permissions', fn ($permissions) => in_array('appointments.create', $permissions, true)
                && ! in_array('prescriptions.create', $permissions, true));
    }

    public function test_clinics_lists_memberships_and_select_clinic_switches_active_clinic(): void
    {
        Sanctum::actingAs($this->doctor);

        $this->getJson('/api/v1/auth/clinics')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.clinic_id', $this->secondClinic->id);

        $this->postJson('/api/v1/auth/select-clinic', ['clinic_id' => $this->secondClinic->id])
            ->assertOk()
            ->assertJsonPath('data.clinic_id', $this->secondClinic->id)
            ->assertJsonPath('data.clinic.name', 'Second Clinic');

        $this->assertSame($this->secondClinic->id, $this->doctor->fresh()->clinic_id);
    }

    public function test_select_clinic_rejects_clinics_the_user_does_not_belong_to(): void
    {
        $stranger = $this->makeClinic('Stranger Clinic', 'stranger');

        Sanctum::actingAs($this->doctor);

        $this->postJson('/api/v1/auth/select-clinic', ['clinic_id' => $stranger->id])->assertForbidden();
        $this->postJson('/api/v1/auth/select-clinic', [])->assertUnprocessable();

        $this->assertSame($this->clinic->id, $this->doctor->fresh()->clinic_id);
    }

    public function test_select_clinic_is_skipped_for_super_admin(): void
    {
        $admin = User::create([
            'name' => 'Root',
            'email' => 'root@t.test',
            'password' => 'password',
            'role' => UserRole::SuperAdmin,
            'is_active' => true,
        ]);

        Sanctum::actingAs($admin);

        $this->postJson('/api/v1/auth/select-clinic', ['clinic_id' => $this->clinic->id])->assertUnprocessable();
        $this->assertNull($admin->fresh()->clinic_id);
    }

    public function test_change_password_validates_and_updates_password(): void
    {
        Sanctum::actingAs($this->doctor);

        $this->putJson('/api/v1/auth/password', [
            'current_password' => 'wrong-password',
            'password' => 'new-secret-123',
            'password_confirmation' => 'new-secret-123',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->putJson('/api/v1/auth/password', [
            'current_password' => 'password',
            'password' => 'new-secret-123',
            'password_confirmation' => 'mismatch',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->putJson('/api/v1/auth/password', [
            'current_password' => 'password',
            'password' => 'new-secret-123',
            'password_confirmation' => 'new-secret-123',
        ])->assertOk();

        $this->postJson('/api/v1/auth/login', ['login' => 'doc@t.test', 'password' => 'password'])
            ->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', ['login' => 'doc@t.test', 'password' => 'new-secret-123'])
            ->assertOk();
    }

    public function test_change_password_can_revoke_other_tokens_but_keeps_current(): void
    {
        $this->doctor->createToken('other-device');
        $currentToken = $this->doctor->createToken('this-device')->plainTextToken;

        $this->withToken($currentToken)->putJson('/api/v1/auth/password', [
            'current_password' => 'password',
            'password' => 'new-secret-123',
            'password_confirmation' => 'new-secret-123',
            'revoke_other_tokens' => true,
        ])->assertOk();

        $this->assertSame(1, $this->doctor->tokens()->count());
        $this->assertSame('this-device', $this->doctor->tokens()->first()->name);
    }

    public function test_doctor_can_update_profile_and_doctor_profile(): void
    {
        Sanctum::actingAs($this->doctor);

        $this->putJson('/api/v1/auth/profile', ['name' => 'Dr. Updated', 'mobile' => '9111111111'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Dr. Updated')
            ->assertJsonPath('data.mobile', '9111111111');

        $this->putJson('/api/v1/auth/profile', ['mobile' => $this->reception->mobile])
            ->assertUnprocessable()->assertJsonValidationErrors('mobile');

        $this->putJson('/api/v1/doctor-profile', [
            'specialization' => 'Cardiology',
            'qualification' => 'DM',
            'registration_no' => 'REG-9999',
            'consultation_fee' => 750,
        ])
            ->assertOk()
            ->assertJsonPath('data.doctor_profile.specialization', 'Cardiology')
            ->assertJsonPath('data.doctor_profile.registration_no', 'REG-9999')
            ->assertJsonPath('data.doctor_profile.consultation_fee', '750.00');

        $this->assertDatabaseHas('doctors', ['user_id' => $this->doctor->id, 'qualification' => 'DM']);
    }

    public function test_doctor_profile_update_is_doctor_only(): void
    {
        Sanctum::actingAs($this->reception);

        $this->putJson('/api/v1/doctor-profile', ['specialization' => 'Cardiology'])->assertForbidden();
    }

    public function test_doctor_dashboard_includes_doctor_fields_and_keeps_existing_ones(): void
    {
        $this->makeAppointment(AppointmentStatus::Scheduled);
        $this->makeAppointment(AppointmentStatus::CheckedIn);
        $this->makeAppointment(AppointmentStatus::Completed);
        $this->makeAppointment(AppointmentStatus::Cancelled);
        $this->makeAppointment(AppointmentStatus::Scheduled, null, today()->addDay()->toDateString());

        $otherDoctor = $this->makeUser(UserRole::Doctor, 'doc2@t.test', '9000000004');
        $this->makeAppointment(AppointmentStatus::CheckedIn, $otherDoctor);

        Sanctum::actingAs($this->doctor);

        $response = $this->getJson('/api/v1/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('data.today_appointments', 3)
            ->assertJsonPath('data.waiting_patients', 1)
            ->assertJsonPath('data.completed_consultations_today', 1)
            ->assertJsonPath('data.today_earnings', null)
            ->assertJsonCount(3, 'data.upcoming')
            ->assertJsonPath('data.upcoming.0.patient.name', 'Asha Rao')
            ->assertJsonStructure(['data' => [
                'patients_total', 'appointments_today', 'appointments_pending', 'invoices_unpaid', 'revenue_today',
            ]]);

        $this->assertArrayHasKey('today_earnings', $response->json('data'));
    }

    public function test_doctor_earnings_are_limited_to_billing_authorized_users(): void
    {
        $appointment = $this->makeAppointment(AppointmentStatus::Completed);

        Invoice::create([
            'clinic_id' => $this->clinic->id,
            'patient_id' => $this->patient->id,
            'appointment_id' => $appointment->id,
            'invoice_no' => 'INV-1',
            'subtotal' => 400,
            'total' => 400,
            'status' => InvoiceStatus::Paid,
            'paid_at' => now(),
        ]);

        Sanctum::actingAs($this->doctor);
        $this->getJson('/api/v1/dashboard/summary')->assertJsonPath('data.today_earnings', null);

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/dashboard/summary')->assertJsonMissingPath('data.today_earnings');
    }

    public function test_appointment_status_patch_accepts_queue_statuses_and_aliases(): void
    {
        $appointment = $this->makeAppointment(AppointmentStatus::Scheduled);

        Sanctum::actingAs($this->doctor);

        $this->patchJson("/api/v1/appointments/{$appointment->id}/status", ['status' => 'arrived'])
            ->assertOk()
            ->assertJsonPath('data.status', 'checked_in')
            ->assertJsonPath('data.patient.name', 'Asha Rao')
            ->assertJsonPath('data.slot_time', '10:00')
            ->assertJsonStructure(['data' => ['token_number', 'checked_in_at']]);

        $this->patchJson("/api/v1/appointments/{$appointment->id}/status", ['status' => 'start'])
            ->assertOk()->assertJsonPath('data.status', 'in_consult');

        $this->patchJson("/api/v1/appointments/{$appointment->id}/status", ['status' => 'completed'])
            ->assertOk()->assertJsonPath('data.status', 'completed');

        $this->patchJson("/api/v1/appointments/{$appointment->id}/status", ['status' => 'bogus'])
            ->assertUnprocessable();
    }

    public function test_patient_show_is_enriched_with_clinical_context(): void
    {
        app(TenantContext::class)->set($this->clinic->id, $this->owner);

        PatientMedicalHistory::create([
            'clinic_id' => $this->clinic->id,
            'patient_id' => $this->patient->id,
            'condition_name' => 'Hypertension',
            'status' => 'active',
        ]);
        PatientAllergy::create([
            'clinic_id' => $this->clinic->id,
            'patient_id' => $this->patient->id,
            'allergen' => 'Penicillin',
            'severity' => 'severe',
        ]);
        PatientDocument::create([
            'clinic_id' => $this->clinic->id,
            'patient_id' => $this->patient->id,
            'title' => 'Blood report',
            'document_type' => 'lab_report',
            'file_path' => 'patient-documents/secret.pdf',
        ]);
        $this->makeAppointment(AppointmentStatus::Completed);

        Sanctum::actingAs($this->doctor);
        $this->postJson('/api/v1/prescriptions', $this->prescriptionPayload())->assertCreated();

        $response = $this->getJson("/api/v1/patients/{$this->patient->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Asha Rao')
            ->assertJsonPath('data.medical_histories.0.condition_name', 'Hypertension')
            ->assertJsonPath('data.allergies.0.allergen', 'Penicillin')
            ->assertJsonPath('data.recent_appointments.0.status', 'completed')
            ->assertJsonCount(1, 'data.recent_prescriptions')
            ->assertJsonPath('data.documents.0.title', 'Blood report')
            ->assertJsonPath('data.documents.0.document_type', 'lab_report');

        $this->assertStringNotContainsString('secret.pdf', $response->getContent());

        $this->getJson("/api/v1/patients/{$this->patient->id}/prescriptions")
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_doctor_can_create_list_show_update_finalize_and_download_prescription(): void
    {
        Sanctum::actingAs($this->doctor);

        $id = $this->postJson('/api/v1/prescriptions', $this->prescriptionPayload())
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.patient.name', 'Asha Rao')
            ->assertJsonPath('data.doctor_id', $this->doctor->id)
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.medicine_name', 'Typed Medicine A')
            ->json('data.id');

        $this->assertStringStartsWith('RX-', Prescription::findOrFail($id)->prescription_no);

        $this->getJson("/api/v1/prescriptions/{$id}")->assertOk()->assertJsonPath('data.can_edit', true);

        $this->putJson("/api/v1/prescriptions/{$id}", $this->prescriptionPayload([
            'diagnosis' => 'Updated diagnosis',
            'items' => [['medicine_name' => 'Only Medicine']],
        ]))
            ->assertOk()
            ->assertJsonPath('data.diagnosis', 'Updated diagnosis')
            ->assertJsonCount(1, 'data.items');

        $this->postJson("/api/v1/prescriptions/{$id}/finalize", [])->assertUnprocessable();

        $this->postJson("/api/v1/prescriptions/{$id}/finalize", ['doctor_confirms_content' => true])
            ->assertOk()
            ->assertJsonPath('data.status', 'final')
            ->assertJsonPath('data.can_edit', false);

        $this->putJson("/api/v1/prescriptions/{$id}", $this->prescriptionPayload())->assertForbidden();

        $this->getJson('/api/v1/prescriptions?status=final&patient_id='.$this->patient->id.'&date='.today()->toDateString().'&q=Asha')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $id);

        $this->getJson('/api/v1/prescriptions?status=draft')->assertOk()->assertJsonCount(0, 'data');

        $pdf = $this->get("/api/v1/prescriptions/{$id}/pdf", ['Accept' => 'application/pdf']);
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringContainsString('RX-', $pdf->headers->get('Content-Disposition'));
    }

    public function test_prescription_can_be_created_and_finalized_in_one_call(): void
    {
        Sanctum::actingAs($this->doctor);

        $this->postJson('/api/v1/prescriptions', $this->prescriptionPayload(['action' => 'finalize']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('doctor_confirms_content');

        $this->postJson('/api/v1/prescriptions', $this->prescriptionPayload([
            'action' => 'finalize',
            'doctor_confirms_content' => true,
        ]))->assertCreated()->assertJsonPath('data.status', 'final');
    }

    public function test_only_doctors_can_write_prescriptions_and_validation_applies(): void
    {
        Sanctum::actingAs($this->reception);
        $this->postJson('/api/v1/prescriptions', $this->prescriptionPayload())->assertForbidden();

        Sanctum::actingAs($this->doctor);
        $this->postJson('/api/v1/prescriptions', ['patient_id' => $this->patient->id])
            ->assertUnprocessable()->assertJsonValidationErrors('items');
    }

    public function test_clinic_owner_can_view_but_other_doctors_cannot_edit_prescriptions(): void
    {
        Sanctum::actingAs($this->doctor);
        $id = $this->postJson('/api/v1/prescriptions', $this->prescriptionPayload())->assertCreated()->json('data.id');

        $otherDoctor = $this->makeUser(UserRole::Doctor, 'doc2@t.test', '9000000004');

        Sanctum::actingAs($otherDoctor);
        $this->putJson("/api/v1/prescriptions/{$id}", $this->prescriptionPayload())->assertForbidden();
        $this->getJson('/api/v1/prescriptions')->assertOk()->assertJsonCount(0, 'data');

        Sanctum::actingAs($this->reception);
        $this->getJson("/api/v1/prescriptions/{$id}")->assertForbidden();

        Sanctum::actingAs($this->owner);
        $this->getJson("/api/v1/prescriptions/{$id}")->assertOk();
        $this->getJson('/api/v1/prescriptions')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_prescriptions_are_isolated_between_clinics(): void
    {
        Sanctum::actingAs($this->doctor);
        $id = $this->postJson('/api/v1/prescriptions', $this->prescriptionPayload())->assertCreated()->json('data.id');

        $foreignDoctor = User::create([
            'name' => 'Foreign Doctor',
            'email' => 'foreign@t.test',
            'password' => 'password',
            'role' => UserRole::Doctor,
            'clinic_id' => $this->secondClinic->id,
            'is_active' => true,
        ]);

        Sanctum::actingAs($foreignDoctor);
        $this->getJson("/api/v1/prescriptions/{$id}")->assertNotFound();
        $this->get("/api/v1/prescriptions/{$id}/pdf")->assertNotFound();
    }
}
