<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Clinic;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $action = trim((string) $request->query('action'));
        $clinicId = $request->query('clinic_id');
        $from = $request->query('from');
        $to = $request->query('to');

        $logs = AuditLog::query()
            ->with(['user', 'clinic'])
            ->when($action !== '', fn ($query) => $query->where('action', 'like', '%'.addcslashes($action, '%_\\').'%'))
            ->when(filled($clinicId), fn ($query) => $query->where('clinic_id', $clinicId))
            ->when(filled($from), fn ($query) => $query->whereDateFrom('created_at', $from))
            ->when(filled($to), fn ($query) => $query->whereDateTo('created_at', $to))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('superadmin.audit-logs.index', [
            'logs' => $logs,
            'clinics' => Clinic::orderBy('name')->get(['id', 'name']),
            'filters' => compact('action', 'clinicId', 'from', 'to'),
        ]);
    }
}
