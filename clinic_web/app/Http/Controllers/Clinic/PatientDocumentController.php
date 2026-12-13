<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\StorePatientDocumentRequest;
use App\Models\Patient;
use App\Models\PatientDocument;
use App\Services\Patient\PatientService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PatientDocumentController extends Controller
{
    public function __construct(private readonly PatientService $patients) {}

    public function store(StorePatientDocumentRequest $request, Patient $patient): RedirectResponse
    {
        $this->authorize('update', $patient);

        $this->patients->addDocument(
            $patient,
            $request->file('file'),
            $request->safe()->except('file'),
            $request->user()->id,
        );

        return redirect()
            ->route('clinic.patients.show', ['patient' => $patient, 'tab' => 'documents'])
            ->with('status', 'Document uploaded.');
    }

    public function show(Patient $patient, PatientDocument $document): StreamedResponse
    {
        $this->authorize('view', $patient);
        abort_unless($document->patient_id === $patient->id, 404);

        $disk = $this->patients->documentDisk();
        abort_unless($disk->exists($document->file_path), 404);

        $extension = pathinfo($document->file_path, PATHINFO_EXTENSION);

        return $disk->download($document->file_path, Str::slug($document->title).'.'.$extension);
    }

    public function destroy(Patient $patient, PatientDocument $document): RedirectResponse
    {
        $this->authorize('update', $patient);
        abort_unless($document->patient_id === $patient->id, 404);

        $this->patients->removeDocument($document);

        return redirect()
            ->route('clinic.patients.show', ['patient' => $patient, 'tab' => 'documents'])
            ->with('status', 'Document removed.');
    }
}
