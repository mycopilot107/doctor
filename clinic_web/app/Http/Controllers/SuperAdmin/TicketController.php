<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\ReplyTicketRequest;
use App\Http\Requests\SuperAdmin\StoreTicketRequest;
use App\Http\Requests\SuperAdmin\UpdateTicketStatusRequest;
use App\Models\Clinic;
use App\Models\SupportTicket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $status = $request->query('status');
        $priority = $request->query('priority');
        $clinicId = $request->query('clinic_id');

        $tickets = SupportTicket::query()
            ->with(['clinic', 'user'])
            ->withCount('replies')
            ->when(array_key_exists((string) $status, SupportTicket::STATUSES), fn ($query) => $query->where('status', $status))
            ->when(array_key_exists((string) $priority, SupportTicket::PRIORITIES), fn ($query) => $query->where('priority', $priority))
            ->when(filled($clinicId), fn ($query) => $query->where('clinic_id', $clinicId))
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $query->where(fn ($inner) => $inner
                    ->where('ticket_no', 'like', $like)
                    ->orWhere('subject', 'like', $like));
            })
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('superadmin.tickets.index', [
            'tickets' => $tickets,
            'clinics' => Clinic::orderBy('name')->get(['id', 'name']),
            'filters' => compact('search', 'status', 'priority', 'clinicId'),
        ]);
    }

    public function create(): View
    {
        return view('superadmin.tickets.create', [
            'clinics' => Clinic::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(StoreTicketRequest $request): RedirectResponse
    {
        $ticket = DB::transaction(fn (): SupportTicket => SupportTicket::create([
            ...$request->validated(),
            'ticket_no' => SupportTicket::nextTicketNumber(),
            'user_id' => $request->user()->id,
            'assigned_to' => $request->user()->id,
            'status' => SupportTicket::STATUS_OPEN,
        ]));

        return redirect()
            ->route('superadmin.tickets.show', $ticket)
            ->with('status', "Ticket {$ticket->ticket_no} created.");
    }

    public function show(SupportTicket $ticket): View
    {
        return view('superadmin.tickets.show', [
            'ticket' => $ticket->load(['clinic', 'user', 'assignee', 'replies.user']),
        ]);
    }

    public function reply(ReplyTicketRequest $request, SupportTicket $ticket): RedirectResponse
    {
        $ticket->replies()->create([
            'user_id' => $request->user()->id,
            'body' => $request->validated('body'),
            'is_internal' => $request->validated('is_internal'),
        ]);

        if ($ticket->status === SupportTicket::STATUS_OPEN) {
            $ticket->update(['status' => SupportTicket::STATUS_IN_PROGRESS]);
        }

        return back()->with('status', 'Reply added.');
    }

    public function updateStatus(UpdateTicketStatusRequest $request, SupportTicket $ticket): RedirectResponse
    {
        $data = $request->validated();

        $ticket->update([
            'status' => $data['status'],
            'priority' => $data['priority'] ?? $ticket->priority,
            'resolved_at' => in_array($data['status'], [SupportTicket::STATUS_RESOLVED, SupportTicket::STATUS_CLOSED], true)
                ? ($ticket->resolved_at ?? now())
                : null,
        ]);

        return back()->with('status', "Ticket {$ticket->ticket_no} updated.");
    }
}
