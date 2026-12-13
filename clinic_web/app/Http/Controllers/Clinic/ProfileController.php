<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\UpdateClinicProfileRequest;
use App\Models\Clinic;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(TenantContext $tenant): View
    {
        $this->authorize('manage-clinic-settings');

        return view('clinic.profile.edit', [
            'clinic' => Clinic::findOrFail($tenant->id()),
            'weekdays' => Clinic::weekdayLabels(),
        ]);
    }

    public function update(UpdateClinicProfileRequest $request, TenantContext $tenant): RedirectResponse
    {
        $this->authorize('manage-clinic-settings');

        $clinic = Clinic::findOrFail($tenant->id());
        $data = collect($request->validated())->except(['logo', 'remove_logo'])->all();

        if ($request->hasFile('logo')) {
            $this->deleteLogo($clinic);
            $data['logo_path'] = $request->file('logo')->store('clinic-logos', 'public');
        } elseif ($request->boolean('remove_logo')) {
            $this->deleteLogo($clinic);
            $data['logo_path'] = null;
        }

        if (! ($data['gst_enabled'] ?? false)) {
            $data['gst_percent'] = $data['gst_percent'] ?? 0;
        }

        $clinic->update($data);

        return redirect()
            ->route('clinic.profile.edit')
            ->with('status', 'Clinic profile updated.');
    }

    private function deleteLogo(Clinic $clinic): void
    {
        if ($clinic->logo_path !== null) {
            Storage::disk('public')->delete($clinic->logo_path);
        }
    }
}
