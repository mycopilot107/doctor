<?php

namespace Tests\Feature;

use App\Enums\ClinicStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Mail\PrescriptionSharedMail;
use App\Models\Clinic;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\Followup;
use App\Models\Patient;
use App\Models\Plan;
use App\Models\Prescription;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Patient\PatientService;
use App\Support\TenantContext;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Digital prescriptions: drafts, finalization, amendments, PDF and sharing.
 * All clinical content in these tests is typed in as the "doctor" would.
 */
class DigitalPrescriptionTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private User $owner;

    private User $doctor;

    private User $otherDoctor;

    private User $reception;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PermissionSeeder::class, PlanSeeder::class]);

        $this->clinic = Clinic::create(['name' => 'Demo Clinic', 'slug' => 'demo', 'status' => ClinicStatus::Active, 'phone' => '0800111222']);

        Subscription::withoutGlobalScopes()->create([
            'clinic_id' => $this->clinic->id,
            'plan_id' => Plan::where('slug', 'premium')->value('id'),
            'status' => SubscriptionStatus::Active,
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);

        $this->owner = $this->makeUser(UserRole::ClinicOwner, 'owner@t.test', '9000000001');
        $this->doctor = $this->makeUser(UserRole::Doctor, 'doc@t.test', '9000000002');
        $this->otherDoctor = $this->makeUser(UserRole::Doctor, 'doc2@t.test', '9000000004');
        $this->reception = $this->makeUser(UserRole::Receptionist, 'rec@t.test', '9000000003');

        Doctor::create([
            'clinic_id' => $this->clinic->id,
            'user_id' => $this->doctor->id,
            'registration_no' => 'REG-4242',
            'qualification' => 'MBBS, MD',
            'specialization' => 'General Medicine',
        ]);

        app(TenantContext::class)->set($this->clinic->id, $this->owner);
        $this->patient = app(PatientService::class)->create([
            'name' => 'Asha Rao',
            'mobile' => '9876543210',
            'email' => 'asha@t.test',
            'gender' => 'female',
            'dob' => '1990-01-01',
        ]);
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

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'patient_id' => $this->patient->id,
            'symptoms' => 'Typed symptoms',
            'diagnosis' => 'Typed diagnosis',
            'clinical_notes' => 'Typed notes',
            'lab_recommendations' => 'Typed lab advice',
            'follow_up_date' => today()->addDays(7)->toDateString(),
            'follow_up_instructions' => 'Typed follow-up',
            'items' => [
                [
                    'medicine_name' => 'Typed Medicine A',
                    'dosage' => '1 tab',
                    'frequency' => '1-0-1',
                    'duration' => '5 days',
                    'food_timing' => 'after_food',
                    'instructions' => 'Typed instruction',
                ],
                ['medicine_name' => 'Typed Medicine B', 'food_timing' => 'before_food'],
            ],
        ], $overrides);
    }

    private function createDraft(?User $doctor = null, array $overrides = []): Prescription
    {
        $this->actingAs($doctor ?? $this->doctor)
            ->post(route('clinic.prescriptions.store'), $this->payload($overrides))->assertSessionHasNoErrors()
            ->assertRedirect();

        return Prescription::latest('id')->firstOrFail();
    }

    private function finalized(?User $doctor = null): Prescription
    {
        $prescription = $this->createDraft($doctor);

        $this->actingAs($doctor ?? $this->doctor)
            ->post(route('clinic.prescriptions.finalize', $prescription), ['doctor_confirms_content' => 1])
            ->assertRedirect();

        return $prescription->refresh();
    }

    private function makeConsultation(): Consultation
    {
        Sanctum::actingAs($this->reception);
        $appointmentId = $this->postJson('/api/v1/appointments', [
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'appointment_date' => today()->toDateString(),
        ])->assertCreated()->json('data.id');
        $this->patchJson("/api/v1/appointments/{$appointmentId}/status", ['status' => 'checked_in'])->assertOk();

        Sanctum::actingAs($this->doctor);
        $id = $this->postJson('/api/v1/consultations', ['appointment_id' => $appointmentId])
            ->assertCreated()->json('data.id');

        return Consultation::findOrFail($id);
    }

    public function test_doctor_can_create_draft_with_medicines_and_food_timing(): void
    {
        $this->actingAs($this->doctor)
            ->post(route('clinic.prescriptions.store'), $this->payload())
            ->assertRedirect();

        $prescription = Prescription::with('items')->firstOrFail();

        $this->assertSame('RX-00001', $prescription->prescription_no);
        $this->assertSame('draft', $prescription->status);
        $this->assertSame($this->doctor->id, $prescription->doctor_id);
        $this->assertSame('Typed diagnosis', $prescription->diagnosis);
        $this->assertSame(['after_food', 'before_food'], $prescription->items->pluck('food_timing')->all());
        $this->assertSame('After food', $prescription->items->first()->foodTimingLabel());
        $this->assertDatabaseHas('prescription_audits', ['prescription_id' => $prescription->id, 'action' => 'created']);

        $this->get(route('clinic.prescriptions.show', $prescription))
            ->assertOk()
            ->assertSee('RX-00001')
            ->assertSee('Typed Medicine A')
            ->assertSee('After food');
    }

    public function test_medicine_name_and_food_timing_are_validated(): void
    {
        $this->actingAs($this->doctor)
            ->post(route('clinic.prescriptions.store'), $this->payload([
                'items' => [['dosage' => '1 tab'], ['medicine_name' => 'X', 'food_timing' => 'whenever']],
            ]))
            ->assertSessionHasErrors(['items.0.medicine_name', 'items.1.food_timing']);

        $this->assertSame(0, Prescription::count());
    }

    public function test_draft_can_be_updated_and_numbers_increment(): void
    {
        $draft = $this->createDraft();

        $this->put(route('clinic.prescriptions.update', $draft), $this->payload([
            'diagnosis' => 'Revised diagnosis',
            'items' => [['medicine_name' => 'Replacement Medicine', 'food_timing' => 'anytime']],
        ]))->assertRedirect(route('clinic.prescriptions.show', $draft));

        $draft->refresh()->load('items');
        $this->assertSame('Revised diagnosis', $draft->diagnosis);
        $this->assertSame(['Replacement Medicine'], $draft->items->pluck('medicine_name')->all());
        $this->assertDatabaseHas('prescription_audits', ['prescription_id' => $draft->id, 'action' => 'updated']);

        $this->assertSame('RX-00002', $this->createDraft()->prescription_no);
    }

    public function test_finalize_sets_status_signature_and_schedules_followup(): void
    {
        $draft = $this->createDraft();

        // Confirmation checkbox is mandatory.
        $this->post(route('clinic.prescriptions.finalize', $draft))->assertSessionHasErrors('doctor_confirms_content');
        $this->assertSame('draft', $draft->refresh()->status);

        $this->post(route('clinic.prescriptions.finalize', $draft), ['doctor_confirms_content' => 1])
            ->assertRedirect(route('clinic.prescriptions.show', $draft));

        $draft->refresh();
        $this->assertSame('RX-00001', $draft->prescription_no);
        $this->assertSame('final', $draft->status);
        $this->assertSame($this->doctor->name, $draft->doctor_signature_name);
        $this->assertNotNull($draft->finalized_at);
        $this->assertSame($this->doctor->id, $draft->finalized_by);
        $this->assertDatabaseHas('prescription_audits', ['prescription_id' => $draft->id, 'action' => 'finalized']);

        $followup = Followup::firstOrFail();
        $this->assertSame($this->patient->id, $followup->patient_id);
        $this->assertSame(today()->addDays(7)->toDateString(), $followup->followup_date->toDateString());
    }

    public function test_save_and_finalize_from_the_create_form(): void
    {
        $this->actingAs($this->doctor)
            ->post(route('clinic.prescriptions.store'), $this->payload(['action' => 'finalize']))
            ->assertSessionHasErrors('doctor_confirms_content');

        $this->post(route('clinic.prescriptions.store'), $this->payload(['action' => 'finalize', 'doctor_confirms_content' => 1]))
            ->assertRedirect();

        $this->assertSame('final', Prescription::firstOrFail()->status);
    }

    public function test_cannot_update_after_finalize(): void
    {
        $prescription = $this->finalized();

        $this->put(route('clinic.prescriptions.update', $prescription), $this->payload(['diagnosis' => 'Tampered']))
            ->assertForbidden();
        $this->get(route('clinic.prescriptions.edit', $prescription))->assertForbidden();

        $this->assertSame('Typed diagnosis', $prescription->refresh()->diagnosis);
        $this->assertCount(2, $prescription->items);
    }

    public function test_amend_creates_linked_prescription_and_audits_both(): void
    {
        $original = $this->finalized();

        $this->get(route('clinic.prescriptions.amend', $original))->assertOk()->assertSee('Reason for amendment');

        $this->post(route('clinic.prescriptions.amend.store', $original), $this->payload([
            'diagnosis' => 'Amended diagnosis',
            'amendment_reason' => 'Corrected diagnosis',
            'doctor_confirms_content' => 1,
            'items' => [['medicine_name' => 'Amended Medicine', 'food_timing' => 'with_food']],
        ]))->assertRedirect();

        $amendment = Prescription::with('items')->latest('id')->firstOrFail();

        $this->assertNotSame($original->id, $amendment->id);
        $this->assertSame('RX-00002', $amendment->prescription_no);
        $this->assertSame($original->id, $amendment->amended_from_id);
        $this->assertSame('Corrected diagnosis', $amendment->amendment_reason);
        $this->assertSame('final', $amendment->status);
        $this->assertSame('Amended diagnosis', $amendment->diagnosis);
        $this->assertSame(['Amended Medicine'], $amendment->items->pluck('medicine_name')->all());

        $original->refresh();
        $this->assertSame('amended', $original->status);
        $this->assertSame('Typed diagnosis', $original->diagnosis);
        $this->assertCount(2, $original->items);
        $this->assertTrue($original->amendments->contains($amendment));
        $this->assertTrue($amendment->amendedFrom->is($original));

        $this->assertDatabaseHas('prescription_audits', ['prescription_id' => $original->id, 'action' => 'amended']);
        $this->assertDatabaseHas('prescription_audits', ['prescription_id' => $amendment->id, 'action' => 'amended']);

        // The original is no longer amendable; only the treating doctor may amend.
        $this->get(route('clinic.prescriptions.amend', $original))->assertForbidden();
        $this->actingAs($this->otherDoctor)
            ->get(route('clinic.prescriptions.amend', $amendment))->assertForbidden();

        $this->actingAs($this->doctor)->get(route('clinic.prescriptions.show', $original))
            ->assertOk()->assertSee('RX-00002');
    }

    public function test_amendment_requires_reason_and_confirmation(): void
    {
        $original = $this->finalized();

        $this->post(route('clinic.prescriptions.amend.store', $original), $this->payload())
            ->assertSessionHasErrors(['amendment_reason', 'doctor_confirms_content']);

        $this->assertSame('final', $original->refresh()->status);
        $this->assertSame(1, Prescription::count());
    }

    public function test_pdf_download_returns_pdf_and_is_audited(): void
    {
        $prescription = $this->finalized();

        $response = $this->get(route('clinic.prescriptions.pdf', $prescription))->assertOk();

        $this->assertStringContainsString('application/pdf', $response->headers->get('content-type'));
        $this->assertStringContainsString('RX-00001.pdf', $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertDatabaseHas('prescription_audits', ['prescription_id' => $prescription->id, 'action' => 'pdf_downloaded']);
    }

    public function test_print_layout_shows_clinic_doctor_patient_and_disclaimer(): void
    {
        $prescription = $this->finalized();

        $this->get(route('clinic.prescriptions.print', $prescription))
            ->assertOk()
            ->assertSee('Demo Clinic')
            ->assertSee('0800111222')
            ->assertSee('MBBS, MD')
            ->assertSee('Reg. No: REG-4242')
            ->assertSee('Asha Rao')
            ->assertSee($this->patient->uhid)
            ->assertSee('RX-00001')
            ->assertSee('Typed diagnosis')
            ->assertSee('Typed Medicine A')
            ->assertSee('After food')
            ->assertSee('Typed lab advice')
            ->assertSee('Prescription content is entered and approved by the treating doctor. This system does not generate medical advice.');
    }

    public function test_receptionist_cannot_create_finalize_or_read_prescriptions(): void
    {
        $prescription = $this->finalized();

        $this->actingAs($this->reception)
            ->get(route('clinic.prescriptions.create'))->assertForbidden();
        $this->post(route('clinic.prescriptions.store'), $this->payload())->assertForbidden();
        $this->post(route('clinic.prescriptions.finalize', $prescription), ['doctor_confirms_content' => 1])->assertForbidden();
        $this->assertSame(1, Prescription::count());

        // The receptionist role has no prescriptions.view permission by default.
        $this->get(route('clinic.prescriptions.index'))->assertForbidden();
        $this->get(route('clinic.prescriptions.show', $prescription))->assertForbidden();
        $this->get(route('clinic.prescriptions.pdf', $prescription))->assertForbidden();
        $this->post(route('clinic.prescriptions.share', $prescription), ['email' => 'a@t.test'])->assertForbidden();
    }

    public function test_create_form_has_no_autofilled_clinical_content(): void
    {
        $consultation = $this->makeConsultation();
        $consultation->update(['diagnosis' => 'Existing consultation diagnosis', 'notes' => 'Existing consultation notes']);

        foreach ([route('clinic.prescriptions.create'), route('clinic.prescriptions.create', ['consultation_id' => $consultation->id])] as $url) {
            $html = $this->actingAs($this->doctor)->get($url)->assertOk()
                ->assertSee('This system does not generate medical advice.')
                ->assertDontSee('Existing consultation diagnosis')
                ->assertDontSee('Existing consultation notes')
                ->getContent();

            foreach (['symptoms', 'diagnosis', 'clinical_notes', 'lab_recommendations', 'follow_up_instructions'] as $field) {
                $this->assertMatchesRegularExpression('/<textarea id="'.$field.'"[^>]*>\s*<\/textarea>/', $html, "{$field} should be empty");
            }

            $this->assertMatchesRegularExpression('/name="items\[0\]\[medicine_name\]" value=""/', $html);
            $this->assertDoesNotMatchRegularExpression('/name="follow_up_date"[^>]*value="[^"]+"/', $html);
        }
    }

    public function test_creating_from_consultation_fills_only_empty_consultation_fields(): void
    {
        $consultation = $this->makeConsultation();

        $this->actingAs($this->doctor)
            ->post(route('clinic.prescriptions.store'), $this->payload(['consultation_id' => $consultation->id, 'patient_id' => null]))
            ->assertRedirect();

        $prescription = Prescription::firstOrFail();
        $this->assertSame($consultation->id, $prescription->consultation_id);
        $this->assertSame($this->patient->id, $prescription->patient_id);

        $consultation->refresh();
        $this->assertSame('Typed diagnosis', $consultation->diagnosis);
        $this->assertSame('Typed notes', $consultation->notes);

        // A second prescription for the same live consultation is refused; the form redirects to the existing draft.
        $this->get(route('clinic.prescriptions.create', ['consultation_id' => $consultation->id]))
            ->assertRedirect(route('clinic.prescriptions.edit', $prescription));
        $this->post(route('clinic.prescriptions.store'), $this->payload(['consultation_id' => $consultation->id]))
            ->assertSessionHasErrors('consultation_id');
    }

    public function test_consultation_prescription_lines_keep_working_with_food_timing(): void
    {
        $consultation = $this->makeConsultation();

        Sanctum::actingAs($this->doctor);
        $this->postJson("/api/v1/consultations/{$consultation->id}/prescriptions", [
            'medicine_name' => 'Typed Medicine',
            'food_timing' => 'with_food',
        ])->assertCreated()->assertJsonPath('data.food_timing', 'with_food');

        $this->postJson("/api/v1/consultations/{$consultation->id}/prescriptions", [
            'medicine_name' => 'Typed Medicine',
            'food_timing' => 'bogus',
        ])->assertStatus(422);

        $this->actingAs($this->doctor)
            ->post(route('clinic.consultations.prescriptions.store', $consultation), [
                'medicine_name' => 'Second Medicine',
                'food_timing' => 'before_food',
            ])->assertRedirect();

        $prescription = Prescription::where('consultation_id', $consultation->id)->firstOrFail();
        $this->assertSame('draft', $prescription->status);
        $this->assertNotNull($prescription->prescription_no);
        $this->assertSame(['with_food', 'before_food'], $prescription->items->pluck('food_timing')->all());

        $this->get(route('clinic.consultations.show', $consultation))
            ->assertOk()
            ->assertSee('Open digital prescription')
            ->assertSee('Before food')
            ->assertSee(route('clinic.prescriptions.pdf', $prescription), false);

        // Once finalized, lines can no longer be added through the consultation.
        $this->post(route('clinic.prescriptions.finalize', $prescription), ['doctor_confirms_content' => 1])->assertRedirect();
        $this->post(route('clinic.consultations.prescriptions.store', $consultation), ['medicine_name' => 'Late'])->assertForbidden();
    }

    public function test_history_filters(): void
    {
        $first = $this->finalized();
        $second = $this->createDraft($this->otherDoctor);

        $this->actingAs($this->owner);

        $this->get(route('clinic.prescriptions.index'))->assertOk()->assertSee('RX-00001')->assertSee('RX-00002');
        $this->get(route('clinic.prescriptions.index', ['status' => 'final']))->assertSee('RX-00001')->assertDontSee('RX-00002');
        $this->get(route('clinic.prescriptions.index', ['doctor_id' => $this->otherDoctor->id]))->assertSee('RX-00002')->assertDontSee('RX-00001');
        $this->get(route('clinic.prescriptions.index', ['q' => '00002']))->assertSee('RX-00002')->assertDontSee('RX-00001');
        $this->get(route('clinic.prescriptions.index', ['patient_id' => $this->patient->id, 'from' => today()->toDateString(), 'to' => today()->toDateString()]))
            ->assertSee('RX-00001')->assertSee('RX-00002');
        $this->get(route('clinic.prescriptions.index', ['from' => today()->addDay()->toDateString()]))
            ->assertDontSee('RX-00001');

        // A doctor only sees their own prescriptions.
        $this->actingAs($this->doctor)->get(route('clinic.prescriptions.index'))
            ->assertSee('RX-00001')->assertDontSee('RX-00002');
        $this->assertTrue($first->isFinal() && $second->isDraft());
    }

    public function test_share_emails_pdf_to_patient_or_typed_address_and_is_audited(): void
    {
        Mail::fake();

        $draft = $this->createDraft();
        $this->post(route('clinic.prescriptions.share', $draft), [])->assertForbidden();

        $prescription = $this->finalized();

        $this->post(route('clinic.prescriptions.share', $prescription), ['email' => 'not-an-email'])
            ->assertSessionHasErrors('email');

        $this->post(route('clinic.prescriptions.share', $prescription))->assertRedirect();
        Mail::assertSent(PrescriptionSharedMail::class, fn (PrescriptionSharedMail $mail): bool => $mail->hasTo('asha@t.test')
            && count($mail->attachments()) === 1
            && str_starts_with($mail->pdfContent, '%PDF'));

        $this->post(route('clinic.prescriptions.share', $prescription), ['email' => 'guardian@t.test'])->assertRedirect();
        Mail::assertSent(PrescriptionSharedMail::class, fn (PrescriptionSharedMail $mail): bool => $mail->hasTo('guardian@t.test'));

        $this->assertSame(2, $prescription->audits()->where('action', 'shared')->count());
    }

    public function test_prescriptions_are_isolated_between_clinics(): void
    {
        $prescription = $this->finalized();

        $other = Clinic::create(['name' => 'Other', 'slug' => 'other', 'status' => ClinicStatus::Active]);
        Subscription::withoutGlobalScopes()->create([
            'clinic_id' => $other->id,
            'plan_id' => Plan::where('slug', 'premium')->value('id'),
            'status' => SubscriptionStatus::Active,
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);
        $stranger = User::create([
            'name' => 'Stranger', 'email' => 'x@t.test', 'mobile' => '9333333333', 'password' => 'password',
            'role' => UserRole::Doctor, 'clinic_id' => $other->id, 'is_active' => true,
        ]);

        $this->actingAs($stranger)->get(route('clinic.prescriptions.show', $prescription))->assertNotFound();
        $this->get(route('clinic.prescriptions.pdf', $prescription))->assertNotFound();
    }
}
