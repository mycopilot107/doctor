<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\StorePlanRequest;
use App\Http\Requests\SuperAdmin\UpdatePlanRequest;
use App\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PlanController extends Controller
{
    public function index(): View
    {
        return view('superadmin.plans.index', [
            'plans' => Plan::query()->orderBy('price_monthly')->get(),
        ]);
    }

    public function create(): View
    {
        return view('superadmin.plans.create', ['plan' => new Plan(['is_active' => true])]);
    }

    public function store(StorePlanRequest $request): RedirectResponse
    {
        $plan = Plan::create($request->validated());

        return redirect()
            ->route('superadmin.plans.index')
            ->with('status', "Plan \"{$plan->name}\" created.");
    }

    public function edit(Plan $plan): View
    {
        return view('superadmin.plans.edit', ['plan' => $plan]);
    }

    public function update(UpdatePlanRequest $request, Plan $plan): RedirectResponse
    {
        $plan->update($request->validated());

        return redirect()
            ->route('superadmin.plans.index')
            ->with('status', "Plan \"{$plan->name}\" updated.");
    }

    public function destroy(Plan $plan): RedirectResponse
    {
        if ($plan->subscriptions()->withoutGlobalScopes()->exists()) {
            return back()->withErrors([
                'plan' => 'This plan has subscriptions and cannot be deleted. Deactivate it instead.',
            ]);
        }

        $plan->delete();

        return redirect()
            ->route('superadmin.plans.index')
            ->with('status', "Plan \"{$plan->name}\" deleted.");
    }
}
