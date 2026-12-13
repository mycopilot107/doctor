<?php

namespace App\Http\Controllers\Clinic;

use App\Enums\PlanFeature;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\ReportFilterRequest;
use App\Services\Report\ReportService;
use App\Services\Subscription\PlanAccessService;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly PlanAccessService $plans,
    ) {}

    public function index(ReportFilterRequest $request): View
    {
        $user = $request->user();
        $from = $request->from();
        $to = $request->to();

        // Doctors only see figures for their own visits.
        $advanced = $this->plans->hasFeature($user->clinic, PlanFeature::AdvancedReports);
        $report = $this->reports->build($from, $to, $user->isDoctor() ? $user->id : null, $advanced);

        return view('clinic.reports.index', [
            'report' => $report,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'scopedToDoctor' => $user->isDoctor(),
            'advanced' => $advanced,
            'canUpgrade' => $user->isClinicOwner(),
        ]);
    }
}
