<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\StoreClinicHolidayRequest;
use App\Http\Requests\Clinic\UpdateClinicHolidayRequest;
use App\Models\ClinicHoliday;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HolidayController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('manage-clinic-settings');

        $year = (int) $request->query('year', today()->year);

        return view('clinic.holidays.index', [
            'holidays' => ClinicHoliday::query()
                ->where(fn ($query) => $query
                    ->whereYear('holiday_date', $year)
                    ->orWhere('is_recurring_yearly', true))
                ->orderBy('holiday_date')
                ->paginate(20)
                ->withQueryString(),
            'year' => $year,
        ]);
    }

    public function store(StoreClinicHolidayRequest $request): RedirectResponse
    {
        $this->authorize('manage-clinic-settings');

        ClinicHoliday::create($request->validated());

        return redirect()
            ->route('clinic.holidays.index')
            ->with('status', 'Holiday added.');
    }

    public function update(UpdateClinicHolidayRequest $request, ClinicHoliday $holiday): RedirectResponse
    {
        $this->authorize('manage-clinic-settings');

        $holiday->update($request->validated());

        return redirect()
            ->route('clinic.holidays.index')
            ->with('status', 'Holiday updated.');
    }

    public function destroy(ClinicHoliday $holiday): RedirectResponse
    {
        $this->authorize('manage-clinic-settings');

        $holiday->delete();

        return redirect()
            ->route('clinic.holidays.index')
            ->with('status', 'Holiday removed.');
    }
}
