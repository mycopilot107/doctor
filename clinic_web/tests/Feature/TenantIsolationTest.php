<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\ClinicStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\TenantContext;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinicA;

    private Clinic $clinicB;

    private User $doctorA;

    private User $doctorB;

    private Patient $patientA;

    private Patient $patientB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PermissionSeeder::class, PlanSeeder::class]);

        $this->clinicA = $this->makeClinic('clinic-a');
        $this->clinicB = $this->makeClinic('clinic-b');

        $this->doctorA = $this->makeUser($this->clinicA, UserRole::Doctor, 'doc-a@t.test', '9111111111');
        $this->doctorB = $this->makeUser($this->clinicB, UserRole::Doctor, 'doc-b@t.test', '9222222222');

        $this->patientA = $this->makePatient($this->clinicA, 'A-00001', 'Patient A', '9333333333');
        $this->patientB = $this->makePatient($this->clinicB, 'B-00001', 'Patient B', '9444444444');
    }

    private function makeClinic(string $slug): Clinic
    {
        $clinic = Clinic::create([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'status' => ClinicStatus::Active,
        ]);

        Subscription::withoutGlobalScopes()->create([
            'clinic_id' => $clinic->id,
            'plan_id' => Plan::query()->value('id'),
            'status' => SubscriptionStatus::Active,
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);

        return $clinic;
    }

    private function makeUser(Clinic $clinic, UserRole $role, string $email, string $mobile): User
    {
        return User::create([
            'name' => $role->label(),
            'email' => $email,
            'mobile' => $mobile,
            'password' => 'password',
            'role' => $role,
            'clinic_id' => $clinic->id,
            'is_active' => true,
        ]);
    }

    private function makePatient(Clinic $clinic, string $uhid, string $name, string $mobile): Patient
    {
        return Patient::withoutGlobalScopes()->create([
            'clinic_id' => $clinic->id,
            'uhid' => $uhid,
            'name' => $name,
            'mobile' => $mobile,
            'gender' => 'male',
        ]);
    }

    public function test_api_patient_list_is_scoped_to_authenticated_clinic(): void
    {
        Sanctum::actingAs($this->doctorA);

        $response = $this->getJson('/api/v1/patients');

        $response->assertOk();
        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertContains($this->patientA->id, $ids);
        $this->assertNotContains($this->patientB->id, $ids);
    }

    public function test_api_cannot_view_patient_from_another_clinic(): void
    {
        Sanctum::actingAs($this->doctorA);

        $this->getJson('/api/v1/patients/'.$this->patientB->id)
            ->assertNotFound();
    }

    public function test_api_cannot_view_appointment_from_another_clinic(): void
    {
        $appointmentB = Appointment::withoutGlobalScopes()->create([
            'clinic_id' => $this->clinicB->id,
            'patient_id' => $this->patientB->id,
            'doctor_id' => $this->doctorB->id,
            'appointment_date' => now()->toDateString(),
            'status' => AppointmentStatus::Scheduled,
            'token_number' => 1,
        ]);

        Sanctum::actingAs($this->doctorA);

        $this->getJson('/api/v1/appointments/'.$appointmentB->id)
            ->assertNotFound();
    }

    public function test_belongs_to_clinic_global_scope_hides_foreign_rows(): void
    {
        app(TenantContext::class)->set($this->clinicA->id, $this->doctorA);

        $visible = Patient::query()->pluck('id')->all();

        $this->assertSame([$this->patientA->id], $visible);
    }

    public function test_device_token_registration_requires_auth(): void
    {
        $this->postJson('/api/v1/device-tokens', [
            'token' => 'test-fcm-token',
            'platform' => 'android',
        ])->assertUnauthorized();

        Sanctum::actingAs($this->doctorA);

        $this->postJson('/api/v1/device-tokens', [
            'token' => 'test-fcm-token',
            'platform' => 'android',
        ])->assertCreated();
    }

    public function test_login_rejects_inactive_user(): void
    {
        $this->doctorA->update(['is_active' => false]);

        $this->postJson('/api/v1/auth/login', [
            'login' => 'doc-a@t.test',
            'password' => 'password',
        ])->assertStatus(422);
    }
}
