<?php

namespace Tests\Feature;

use App\Enums\ClinicStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\ClinicHoliday;
use App\Models\Doctor;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Appointment\AppointmentService;
use App\Services\Patient\PatientService;
use App\Support\TenantContext;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Web UI coverage for the clinic area: dashboard, patients, appointments,
 * OPD queue, billing, doctors, profile and role restrictions.
 */
class ClinicWebAppTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private User $owner;

    private User $doctor;

    private User $reception;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PermissionSeeder::class, PlanSeeder::class]);

        $this->clinic = Clinic::create(['name' => 'Demo', 'slug' => 'demo', 'status' => ClinicStatus::Active]);

        Subscription::withoutGlobalScopes()->create([
            'clinic_id' => $this->clinic->id,
            'plan_id' => Plan::where('slug', 'premium')->value('id'),
            'status' => SubscriptionStatus::Active,
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);

        $this->owner = $this->makeUser(UserRole::ClinicOwner, 'owner@t.test', '9000000001');
        $this->doctor = $this->makeUser(UserRole::Doctor, 'doc@t.test', '9000000002');
        $this->reception = $this->makeUser(UserRole::Receptionist, 'rec@t.test', '9000000003');
    }

    private function makeUser(UserRole $role, string $email, ?string $mobile = null): User
    {
        return User::create([
            'name' => $role->label(),
            'email' => $email,
            'mobile' => $mobile,
            'password' => 'password',
            'role' => $role,
            'clinic_id' => $this->clinic->id,
            'is_active' => true,
        ]);
    }

    private function makePatient(string $mobile = '9876543210'): Patient
    {
        app(TenantContext::class)->set($this->clinic->id, $this->owner);

        return app(PatientService::class)->create(['name' => 'Asha Rao', 'mobile' => $mobile]);
    }

    /**
     * Create a doctor (login + profile) through the Doctors screen.
     */
    private function createDoctorViaWeb(string $email = 'new.doc@t.test', string $mobile = '9111111111', string $registration = 'REG-1'): Doctor
    {
        $this->actingAs($this->owner)->post(route('clinic.doctors.store'), [
            'name' => 'Meera Nair',
            'email' => $email,
            'mobile' => $mobile,
            'password' => 'secret-pass-1',
            'specialization' => 'Paediatrics',
            'qualification' => 'MBBS, MD',
            'registration_no' => $registration,
            'consultation_fee' => 600,
            'slot_duration_minutes' => 20,
        ])->assertRedirect();

        return Doctor::query()->whereHas('user', fn ($query) => $query->where('email', $email))->firstOrFail();
    }

    public function test_owner_can_open_dashboard_with_metrics(): void
    {
        $patient = $this->makePatient();

        $this->actingAs($this->owner)
            ->post(route('clinic.appointments.store'), [
                'patient_id' => $patient->id,
                'doctor_id' => $this->doctor->id,
                'appointment_date' => today()->toDateString(),
            ])->assertRedirect();

        $this->get(route('clinic.dashboard'))
            ->assertOk()
            ->assertSee('Appointments today')
            ->assertSee('Revenue today')
            ->assertSee('Upcoming appointments')
            ->assertSee('visitsChart');
    }

    public function test_register_patient_with_emergency_contact(): void
    {
        $this->actingAs($this->reception)->post(route('clinic.patients.store'), [
            'name' => 'Ravi Kumar',
            'mobile' => '9988776655',
            'gender' => 'male',
            'blood_group' => 'O+',
            'emergency_contact_name' => 'Sita Kumar',
            'emergency_contact_mobile' => '9977665544',
            'id_proof_type' => 'aadhaar',
            'id_proof_number' => '1234 5678 9012',
            'notes' => 'Prefers morning slots',
        ])->assertRedirect();

        $this->assertDatabaseHas('patients', [
            'clinic_id' => $this->clinic->id,
            'name' => 'Ravi Kumar',
            'blood_group' => 'O+',
            'emergency_contact_name' => 'Sita Kumar',
            'emergency_contact_mobile' => '9977665544',
            'id_proof_type' => 'aadhaar',
        ]);

        $patient = Patient::where('mobile', '9988776655')->firstOrFail();
        $this->get(route('clinic.patients.show', $patient))
            ->assertOk()
            ->assertSee('Sita Kumar')
            ->assertSee('Medical History');

        $this->post(route('clinic.patients.store'), [
            'name' => 'Bad Contact', 'mobile' => '9988776600', 'emergency_contact_mobile' => 'abc',
        ])->assertSessionHasErrors('emergency_contact_mobile');
    }

    public function test_patient_index_filters_by_gender_and_search(): void
    {
        $this->actingAs($this->owner);
        $this->post(route('clinic.patients.store'), ['name' => 'Anita Roy', 'mobile' => '9000011111', 'gender' => 'female']);
        $this->post(route('clinic.patients.store'), ['name' => 'Arun Roy', 'mobile' => '9000022222', 'gender' => 'male']);

        $this->get(route('clinic.patients.index', ['gender' => 'female']))
            ->assertOk()->assertSee('Anita Roy')->assertDontSee('Arun Roy');

        $this->get(route('clinic.patients.index', ['q' => 'Arun', 'from' => today()->toDateString(), 'to' => today()->toDateString()]))
            ->assertOk()->assertSee('Arun Roy')->assertDontSee('Anita Roy');
    }

    public function test_patient_history_allergies_and_documents(): void
    {
        Storage::fake('local');
        $patient = $this->makePatient();
        $this->actingAs($this->doctor);

        $this->post(route('clinic.patients.histories.store', $patient), [
            'condition_name' => 'Hypertension', 'status' => 'chronic',
        ])->assertRedirect(route('clinic.patients.show', ['patient' => $patient, 'tab' => 'history']));
        $history = $patient->medicalHistories()->firstOrFail();

        $this->post(route('clinic.patients.allergies.store', $patient), [
            'allergen' => 'Penicillin', 'severity' => 'severe', 'reaction' => 'Rash',
        ])->assertRedirect();
        // Duplicate active allergen is rejected.
        $this->post(route('clinic.patients.allergies.store', $patient), [
            'allergen' => 'Penicillin', 'severity' => 'mild',
        ])->assertSessionHasErrors('allergen');
        $allergy = $patient->allergies()->firstOrFail();

        $this->post(route('clinic.patients.documents.store', $patient), [
            'title' => 'Blood report',
            'file' => UploadedFile::fake()->create('report.pdf', 100, 'application/pdf'),
        ])->assertRedirect();
        $document = $patient->documents()->firstOrFail();
        Storage::disk('local')->assertExists($document->file_path);

        $this->get(route('clinic.patients.show', ['patient' => $patient, 'tab' => 'allergies']))
            ->assertOk()->assertSee('Penicillin')->assertSee('Severe allergy');
        $this->get(route('clinic.patients.documents.show', [$patient, $document]))->assertOk();

        $this->delete(route('clinic.patients.histories.destroy', [$patient, $history]))->assertRedirect();
        $this->delete(route('clinic.patients.allergies.destroy', [$patient, $allergy]))->assertRedirect();
        $this->delete(route('clinic.patients.documents.destroy', [$patient, $document]))->assertRedirect();

        $this->assertSoftDeleted('patient_medical_histories', ['id' => $history->id]);
        $this->assertSoftDeleted('patient_allergies', ['id' => $allergy->id]);
        $this->assertSoftDeleted('patient_documents', ['id' => $document->id]);

        // Re-adding a removed allergen restores it instead of violating the unique index.
        $this->post(route('clinic.patients.allergies.store', $patient), [
            'allergen' => 'Penicillin', 'severity' => 'mild',
        ])->assertRedirect();
        $this->assertSame(1, $patient->allergies()->count());

        // Records of another patient cannot be removed through this patient.
        $other = $this->makePatient('9123456780');
        $this->delete(route('clinic.patients.histories.destroy', [$other, $history->id]))->assertNotFound();
    }

    public function test_book_appointment_gets_token(): void
    {
        $patient = $this->makePatient();
        $doctor = $this->createDoctorViaWeb();

        $response = $this->actingAs($this->reception)->post(route('clinic.appointments.store'), [
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->user_id,
            'appointment_date' => today()->toDateString(),
            'slot_time' => '10:30',
        ]);

        $appointment = Appointment::firstOrFail();
        $response->assertRedirect(route('clinic.appointments.show', $appointment))
            ->assertSessionHas('status', fn (string $message): bool => str_contains($message, 'Token #1'));

        $this->assertSame(1, $appointment->token_number);
        $this->assertDatabaseHas('appointment_tokens', [
            'appointment_id' => $appointment->id,
            'doctor_id' => $doctor->id,
            'token_number' => 1,
            'status' => 'waiting',
        ]);

        // The second booking of the day gets the next token.
        $this->post(route('clinic.appointments.store'), [
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->user_id,
            'appointment_date' => today()->toDateString(),
        ])->assertRedirect();
        $this->assertDatabaseHas('appointment_tokens', ['token_number' => 2]);
    }

    public function test_walk_in_is_checked_in_today_and_reschedule_moves_token(): void
    {
        $patient = $this->makePatient();
        $this->actingAs($this->reception);

        $this->post(route('clinic.appointments.store'), [
            'patient_id' => $patient->id,
            'doctor_id' => $this->doctor->id,
            'walk_in' => '1',
        ])->assertRedirect();

        $walkIn = Appointment::firstOrFail();
        $this->assertSame('walk_in', $walkIn->visit_type);
        $this->assertSame('checked_in', $walkIn->status->value);
        $this->assertTrue($walkIn->appointment_date->isToday());
        $this->assertNotNull($walkIn->checked_in_at);

        $this->post(route('clinic.appointments.store'), [
            'patient_id' => $patient->id,
            'doctor_id' => $this->doctor->id,
            'appointment_date' => today()->toDateString(),
        ])->assertRedirect();
        $booked = Appointment::where('visit_type', 'opd')->firstOrFail();
        $this->assertSame(2, $booked->token_number);

        // Rescheduling to another day restarts that day's queue and moves the token row.
        $tomorrow = today()->addDay()->toDateString();
        $this->put(route('clinic.appointments.update', $booked), ['appointment_date' => $tomorrow])->assertRedirect();
        $booked->refresh();
        $this->assertSame(1, $booked->token_number);
        $this->assertDatabaseHas('appointment_tokens', ['appointment_id' => $booked->id, 'token_number' => 1]);

        // Cancelling skips the token.
        $this->patch(route('clinic.appointments.status', $booked), ['status' => 'cancelled', 'note' => 'Patient called'])
            ->assertRedirect();
        $this->assertDatabaseHas('appointment_tokens', ['appointment_id' => $booked->id, 'status' => 'skipped']);
    }

    public function test_appointment_calendar_and_filters_render(): void
    {
        $patient = $this->makePatient();
        $this->actingAs($this->owner)->post(route('clinic.appointments.store'), [
            'patient_id' => $patient->id,
            'doctor_id' => $this->doctor->id,
            'appointment_date' => today()->toDateString(),
        ]);

        $this->get(route('clinic.appointments.calendar'))->assertOk()->assertSee(today()->format('F Y'));
        $this->get(route('clinic.appointments.calendar', ['view' => 'week']))->assertOk()->assertSee('Asha Rao');
        $this->get(route('clinic.appointments.index', ['q' => 'Asha']))->assertOk()->assertSee('Asha Rao');
        $this->get(route('clinic.appointments.index', ['q' => 'nobody-here']))->assertOk()->assertDontSee('Asha Rao');
    }

    public function test_opd_page_loads_and_advances_queue(): void
    {
        $patient = $this->makePatient();
        $this->actingAs($this->reception)->post(route('clinic.appointments.store'), [
            'patient_id' => $patient->id,
            'doctor_id' => $this->doctor->id,
            'appointment_date' => today()->toDateString(),
        ]);
        $appointment = Appointment::firstOrFail();

        $this->get(route('clinic.opd.index'))
            ->assertOk()
            ->assertSee('Waiting')
            ->assertSee('In consultation')
            ->assertSee('Completed')
            ->assertSee('Asha Rao');

        $this->patch(route('clinic.appointments.status', $appointment), ['status' => 'checked_in'])->assertRedirect();
        $this->patch(route('clinic.appointments.status', $appointment), ['status' => 'in_consult'])->assertRedirect();
        $this->assertDatabaseHas('appointment_tokens', ['appointment_id' => $appointment->id, 'status' => 'called']);

        $this->get(route('clinic.opd.index'))->assertOk()->assertSee('Asha Rao');
        $this->assertSame(1, $appointment->fresh()->token_number);

        // The doctor completes it; timestamps and the token follow.
        $this->actingAs($this->doctor)
            ->patch(route('clinic.appointments.status', $appointment), ['status' => 'completed'])->assertRedirect();
        $appointment->refresh();
        $this->assertNotNull($appointment->completed_at);
        $this->assertDatabaseHas('appointment_tokens', ['appointment_id' => $appointment->id, 'status' => 'served']);

        $this->get(route('clinic.opd.index', ['date' => today()->subDay()->toDateString()]))->assertOk();
    }

    public function test_create_invoice_with_discount_and_pay_issues_receipt(): void
    {
        $this->clinic->update(['gst_enabled' => true, 'gst_percent' => 10, 'default_consultation_fee' => 400]);
        $patient = $this->makePatient();

        $this->actingAs($this->reception)->get(route('clinic.invoices.create'))
            ->assertOk()
            ->assertSee('Consultation fee')
            ->assertSee('value="10"', false);

        $this->post(route('clinic.invoices.store'), [
            'patient_id' => $patient->id,
            'discount' => 100,
            'tax_percent' => 10,
            'items' => [
                ['description' => 'Consultation', 'qty' => 1, 'amount' => 500],
                ['description' => 'Injection', 'qty' => 1, 'amount' => 500],
            ],
        ])->assertRedirect();

        $invoice = Invoice::firstOrFail();
        // total = subtotal - discount + tax, tax on the discounted amount.
        $this->assertSame('1000.00', $invoice->subtotal);
        $this->assertSame('100.00', $invoice->discount);
        $this->assertSame('10.00', $invoice->tax_percent);
        $this->assertSame('90.00', $invoice->tax);
        $this->assertSame('990.00', $invoice->total);
        $this->assertSame('990.00', $invoice->balance_due);

        $this->get(route('clinic.invoices.index', ['outstanding' => 1]))->assertOk()->assertSee('INV-00001');

        $this->post(route('clinic.invoices.pay', $invoice), ['payment_method' => 'upi'])->assertRedirect();

        $invoice->refresh();
        $this->assertSame('RCP-00001', $invoice->receipt_no);
        $this->assertSame('paid', $invoice->status->value);
        $this->assertSame('0.00', $invoice->balance_due);
        $this->assertSame('990.00', $invoice->amount_paid);
        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id,
            'amount' => '990.00',
            'status' => 'completed',
            'received_by' => $this->reception->id,
            'payment_method_id' => PaymentMethod::where('code', 'upi')->value('id'),
        ]);

        $this->get(route('clinic.invoices.show', $invoice))
            ->assertOk()->assertSee('RCP-00001')->assertSee('Payment Receipt')->assertSee('Discount');
        $this->get(route('clinic.invoices.index', ['outstanding' => 1]))->assertOk()->assertDontSee('INV-00001');

        // Discounts never exceed the subtotal.
        $this->post(route('clinic.invoices.store'), [
            'patient_id' => $patient->id,
            'discount' => 5000,
            'items' => [['description' => 'Dressing', 'qty' => 1, 'amount' => 200]],
        ])->assertRedirect();
        $this->assertSame('0.00', Invoice::latest('id')->first()->total);

        // A second paid invoice gets the next receipt number.
        $second = Invoice::latest('id')->first();
        $this->post(route('clinic.invoices.pay', $second), ['payment_method' => 'cash'])->assertRedirect();
        $this->assertSame('RCP-00002', $second->fresh()->receipt_no);
    }

    public function test_doctor_create_builds_login_profile_and_membership(): void
    {
        $doctor = $this->createDoctorViaWeb();

        $this->assertDatabaseHas('users', [
            'email' => 'new.doc@t.test', 'role' => 'doctor', 'clinic_id' => $this->clinic->id,
        ]);
        $this->assertDatabaseHas('doctors', [
            'id' => $doctor->id,
            'clinic_id' => $this->clinic->id,
            'specialization' => 'Paediatrics',
            'registration_no' => 'REG-1',
            'slot_duration_minutes' => 20,
        ]);
        $this->assertDatabaseHas('clinic_users', [
            'clinic_id' => $this->clinic->id,
            'user_id' => $doctor->user_id,
            'role_id' => Role::where('slug', 'doctor')->value('id'),
        ]);

        // Duplicate registration number / email are rejected.
        $this->post(route('clinic.doctors.store'), [
            'name' => 'Dup', 'email' => 'dup@t.test', 'password' => 'secret-pass-1',
            'registration_no' => 'REG-1', 'slot_duration_minutes' => 15,
        ])->assertSessionHasErrors('registration_no');

        $this->get(route('clinic.doctors.index', ['q' => 'Meera']))->assertOk()->assertSee('Meera Nair');
        $this->get(route('clinic.doctors.show', $doctor))->assertOk()->assertSee('Paediatrics');
        $this->get(route('clinic.doctors.edit', $doctor))->assertOk();

        $this->put(route('clinic.doctors.update', $doctor), [
            'name' => 'Meera N', 'email' => 'new.doc@t.test', 'specialization' => 'Neonatology',
            'registration_no' => 'REG-1', 'slot_duration_minutes' => 30, 'is_active' => 1,
        ])->assertRedirect(route('clinic.doctors.show', $doctor));
        $this->assertSame('Neonatology', $doctor->fresh()->specialization);
        $this->assertSame('Meera N', $doctor->user->fresh()->name);

        // Deactivation flips the login and profile; the doctor leaves the booking list.
        $this->patch(route('clinic.doctors.deactivate', $doctor))->assertRedirect();
        $this->assertFalse($doctor->fresh()->is_active);
        $this->assertFalse($doctor->user->fresh()->is_active);
        $this->assertNotContains(
            $doctor->user_id,
            app(AppointmentService::class)->activeDoctors()->pluck('id')->all()
        );

        $this->patch(route('clinic.doctors.activate', $doctor))->assertRedirect();
        $this->assertTrue($doctor->fresh()->is_active);
    }

    public function test_doctor_schedule_leave_and_availability(): void
    {
        $doctor = $this->createDoctorViaWeb();
        $monday = today()->next('Monday');

        $this->get(route('clinic.doctors.schedule.edit', $doctor))->assertOk();

        $this->put(route('clinic.doctors.schedule.update', $doctor), [
            'days' => [
                '1' => ['enabled' => '1', 'start_time' => '09:00', 'end_time' => '13:00', 'max_patients' => 20],
                '2' => ['enabled' => '0', 'start_time' => '09:00', 'end_time' => '17:00'],
            ],
        ])->assertRedirect(route('clinic.doctors.show', $doctor));
        $this->assertSame(1, $doctor->schedules()->count());

        $this->put(route('clinic.doctors.schedule.update', $doctor), [
            'days' => ['1' => ['enabled' => '1', 'start_time' => '13:00', 'end_time' => '09:00']],
        ])->assertSessionHasErrors('days.1.end_time');

        $this->getJson(route('clinic.doctors.availability', [$doctor, 'date' => $monday->toDateString()]))
            ->assertOk()
            ->assertJsonPath('available', true)
            ->assertJsonPath('schedules.0.start', '09:00');

        $this->post(route('clinic.leaves.store'), [
            'doctor_id' => $doctor->id,
            'start_date' => $monday->toDateString(),
            'end_date' => $monday->toDateString(),
            'reason' => 'Conference',
            'status' => 'approved',
        ])->assertRedirect(route('clinic.leaves.index'));
        $leave = $doctor->leaves()->firstOrFail();

        $this->getJson(route('clinic.doctors.availability', [$doctor, 'date' => $monday->toDateString()]))
            ->assertOk()->assertJsonPath('available', false)->assertJsonPath('on_leave', true);

        $this->get(route('clinic.leaves.index'))->assertOk()->assertSee('Conference');
        $this->get(route('clinic.leaves.edit', $leave))->assertOk();

        // Bookings on a leave day are refused.
        $patient = $this->makePatient();
        $this->post(route('clinic.appointments.store'), [
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->user_id,
            'appointment_date' => $monday->toDateString(),
        ])->assertSessionHasErrors('doctor_id');

        $this->delete(route('clinic.leaves.destroy', $leave))->assertRedirect();
        $this->assertSoftDeleted('doctor_leaves', ['id' => $leave->id]);
    }

    public function test_clinic_profile_update_and_holidays(): void
    {
        Storage::fake('public');
        $this->actingAs($this->owner);

        $this->get(route('clinic.profile.edit'))->assertOk()->assertSee('Clinic timings');

        $this->put(route('clinic.profile.update'), [
            'name' => 'Sunrise Clinic',
            'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
            'address' => '12 MG Road',
            'phone' => '9000012345',
            'email' => 'hello@sunrise.test',
            'website' => 'https://sunrise.test',
            'gstin' => '27aapfu0939f1zv',
            'default_consultation_fee' => 450,
            'gst_enabled' => '1',
            'gst_percent' => 12,
            'timings' => [
                'mon' => ['closed' => '0', 'open' => '09:00', 'close' => '18:00'],
                'sun' => ['closed' => '1', 'open' => '', 'close' => ''],
            ],
        ])->assertRedirect(route('clinic.profile.edit'));

        $clinic = $this->clinic->fresh();
        $this->assertSame('Sunrise Clinic', $clinic->name);
        $this->assertSame('27AAPFU0939F1ZV', $clinic->gstin);
        $this->assertSame('450.00', $clinic->default_consultation_fee);
        $this->assertTrue($clinic->gst_enabled);
        $this->assertSame('12.00', $clinic->gst_percent);
        $this->assertSame('18:00', $clinic->timings['mon']['close']);
        $this->assertTrue($clinic->timings['sun']['closed']);
        $this->assertStringStartsWith('clinic-logos/', $clinic->logo_path);
        Storage::disk('public')->assertExists($clinic->logo_path);

        $this->put(route('clinic.profile.update'), ['name' => 'Sunrise Clinic', 'gst_enabled' => '1'])
            ->assertSessionHasErrors('gst_percent');

        // Holidays: create, update, delete; duplicates on one date are refused.
        $date = today()->addDays(10)->toDateString();
        $this->post(route('clinic.holidays.store'), ['holiday_date' => $date, 'title' => 'Founders day'])
            ->assertRedirect(route('clinic.holidays.index'));
        $this->post(route('clinic.holidays.store'), ['holiday_date' => $date, 'title' => 'Again'])
            ->assertSessionHasErrors('holiday_date');
        $holiday = ClinicHoliday::firstOrFail();

        $this->get(route('clinic.holidays.index', ['year' => today()->addDays(10)->year]))->assertOk()->assertSee('Founders day');
        $this->put(route('clinic.holidays.update', $holiday), [
            'holiday_date' => $date, 'title' => 'Founders day (updated)', 'is_recurring_yearly' => '1',
        ])->assertRedirect();
        $this->assertTrue($holiday->fresh()->is_recurring_yearly);

        // No bookings on a holiday.
        $patient = $this->makePatient();
        $this->post(route('clinic.appointments.store'), [
            'patient_id' => $patient->id, 'doctor_id' => $this->doctor->id, 'appointment_date' => $date,
        ])->assertSessionHasErrors('appointment_date');

        $this->delete(route('clinic.holidays.destroy', $holiday))->assertRedirect();
        $this->assertDatabaseMissing('clinic_holidays', ['id' => $holiday->id]);
    }

    public function test_receptionist_is_forbidden_from_admin_areas(): void
    {
        $this->actingAs($this->reception);

        foreach ([
            route('clinic.staff.index'),
            route('clinic.staff.create'),
            route('clinic.doctors.index'),
            route('clinic.doctors.create'),
            route('clinic.leaves.index'),
            route('clinic.profile.edit'),
            route('clinic.holidays.index'),
            route('clinic.reports.index'),
            route('clinic.subscription.show'),
        ] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->post(route('clinic.staff.store'), [
            'name' => 'X', 'email' => 'x@t.test', 'password' => 'password1', 'role' => 'receptionist',
        ])->assertForbidden();
        $this->post(route('clinic.doctors.store'), [])->assertForbidden();
        $this->put(route('clinic.profile.update'), ['name' => 'Hacked'])->assertForbidden();
        $this->assertSame('Demo', $this->clinic->fresh()->name);

        // But the front desk screens work, and the sidebar hides admin links.
        $this->get(route('clinic.dashboard'))
            ->assertOk()
            ->assertSee('OPD Queue')
            ->assertDontSee('Clinic Profile')
            ->assertDontSee('Reports');
        $this->get(route('clinic.opd.index'))->assertOk();
        $this->get(route('clinic.invoices.index'))->assertOk();
    }

    public function test_staff_create_builds_membership_and_profile_for_clinic_assistant(): void
    {
        $this->actingAs($this->owner);

        $this->get(route('clinic.staff.create'))->assertOk()->assertSee('Clinic Assistant');

        $this->post(route('clinic.staff.store'), [
            'name' => 'Helper One',
            'email' => 'helper@t.test',
            'mobile' => '9222222222',
            'password' => 'secret-pass-1',
            'role' => 'clinic_assistant',
        ])->assertRedirect(route('clinic.staff.index'));

        $helper = User::where('email', 'helper@t.test')->firstOrFail();
        $this->assertSame(UserRole::ClinicAssistant, $helper->role);
        $this->assertDatabaseHas('clinic_users', [
            'clinic_id' => $this->clinic->id,
            'user_id' => $helper->id,
            'role_id' => Role::where('slug', 'clinic_assistant')->value('id'),
        ]);
        $this->assertDatabaseHas('staff', ['clinic_id' => $this->clinic->id, 'user_id' => $helper->id, 'designation' => 'Clinic Assistant']);

        // Edit shows the role's permissions read-only.
        $this->get(route('clinic.staff.edit', $helper->id))
            ->assertOk()
            ->assertSee('Register patients')
            ->assertSee('Book appointments')
            ->assertDontSee('Create invoices');

        $this->get(route('clinic.staff.index', ['role' => 'clinic_assistant']))->assertOk()->assertSee('Helper One');

        // Role change keeps the membership in step; deactivate/activate sync the profile.
        $this->put(route('clinic.staff.update', $helper->id), ['role' => 'receptionist'])->assertRedirect();
        $this->assertDatabaseHas('clinic_users', [
            'user_id' => $helper->id,
            'role_id' => Role::where('slug', 'receptionist')->value('id'),
        ]);

        $this->patch(route('clinic.staff.deactivate', $helper->id))->assertRedirect();
        $this->assertDatabaseHas('staff', ['user_id' => $helper->id, 'is_active' => false]);
        $this->patch(route('clinic.staff.activate', $helper->id))->assertRedirect();
        $this->assertDatabaseHas('clinic_users', ['user_id' => $helper->id, 'is_active' => true]);

        // The staff form no longer offers doctors, but the doctor's login is still editable.
        $this->get(route('clinic.staff.edit', $this->doctor->id))->assertOk();
    }

    public function test_clinic_assistant_has_front_desk_permissions_only(): void
    {
        $assistant = $this->makeUser(UserRole::ClinicAssistant, 'assistant@t.test', '9333333333');

        $this->assertTrue($assistant->hasPermission('patients.view'));
        $this->assertTrue($assistant->hasPermission('patients.create'));
        $this->assertTrue($assistant->hasPermission('appointments.view'));
        $this->assertTrue($assistant->hasPermission('appointments.create'));
        $this->assertFalse($assistant->hasPermission('billing.view'));
        $this->assertFalse($assistant->hasPermission('patients.update'));

        $this->actingAs($assistant);
        $this->get(route('clinic.patients.index'))->assertOk();
        $this->get(route('clinic.appointments.create'))->assertOk();
        $this->get(route('clinic.invoices.index'))->assertForbidden();
        $this->get(route('clinic.staff.index'))->assertForbidden();
    }

    public function test_reports_show_revenue_by_doctor_method_and_status(): void
    {
        $patient = $this->makePatient();
        $this->actingAs($this->owner)->post(route('clinic.appointments.store'), [
            'patient_id' => $patient->id,
            'doctor_id' => $this->doctor->id,
            'appointment_date' => today()->toDateString(),
        ]);
        $appointment = Appointment::firstOrFail();

        $this->post(route('clinic.invoices.store'), [
            'appointment_id' => $appointment->id,
            'items' => [['description' => 'Consultation', 'qty' => 1, 'amount' => 700]],
        ])->assertRedirect();
        $this->post(route('clinic.invoices.pay', Invoice::firstOrFail()), ['payment_method' => 'card'])->assertRedirect();

        $this->get(route('clinic.reports.index'))
            ->assertOk()
            ->assertSee('Daily revenue')
            ->assertSee('Doctor-wise revenue')
            ->assertSee('₹700.00')
            ->assertSee('Card')
            ->assertSee($this->doctor->name)
            ->assertSee('Appointments by status');

        $this->get(route('clinic.reports.index', ['from' => today()->addDay()->toDateString(), 'to' => today()->toDateString()]))
            ->assertSessionHasErrors('to');

        // Doctors only see their own figures; receptionists have no access.
        $this->actingAs($this->doctor)->get(route('clinic.reports.index'))->assertOk()->assertSee('your visits only');
        $this->actingAs($this->reception)->get(route('clinic.reports.index'))->assertForbidden();
    }

    public function test_clinic_pages_render_inside_clinic_layout(): void
    {
        $this->actingAs($this->owner);
        $patient = $this->makePatient();

        foreach ([
            'clinic.dashboard', 'clinic.opd.index', 'clinic.patients.index', 'clinic.appointments.index',
            'clinic.appointments.calendar', 'clinic.consultations.index', 'clinic.doctors.index', 'clinic.leaves.index',
            'clinic.staff.index', 'clinic.invoices.index', 'clinic.reports.index', 'clinic.profile.edit',
            'clinic.holidays.index', 'clinic.subscription.show',
        ] as $name) {
            $this->get(route($name))
                ->assertOk()
                ->assertSee('sa-sidebar', false)
                ->assertSee('confirmModal', false);
        }

        $this->get(route('clinic.patients.show', $patient))->assertOk();
    }
}
