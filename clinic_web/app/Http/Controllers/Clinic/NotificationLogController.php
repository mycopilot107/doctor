<?php

namespace App\Http\Controllers\Clinic;

use App\Enums\NotificationEvent;
use App\Enums\WhatsAppMessageStatus;
use App\Http\Controllers\Controller;
use App\Jobs\SendQueuedWhatsAppMessageJob;
use App\Models\WhatsAppMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationLogController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $filters = [
            'status' => WhatsAppMessageStatus::tryFrom((string) $request->query('status'))?->value,
            'event' => NotificationEvent::tryFrom((string) $request->query('event'))?->value,
        ];

        $messages = WhatsAppMessage::query()
            ->with(['patient', 'doctor'])
            // Doctors only see messages about their own patients' visits.
            ->when($user->isDoctor(), fn ($query) => $query->where('doctor_id', $user->id))
            ->when($filters['status'], fn ($query, $status) => $query->where('status', $status))
            ->when($filters['event'], fn ($query, $event) => $query->where('event', $event))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('clinic.notifications.index', [
            'messages' => $messages,
            'filters' => $filters,
            'events' => NotificationEvent::cases(),
            'statuses' => WhatsAppMessageStatus::cases(),
        ]);
    }

    public function retry(WhatsAppMessage $message): RedirectResponse
    {
        if ($message->status !== WhatsAppMessageStatus::Failed) {
            return back()->withErrors(['message' => 'Only failed messages can be retried.']);
        }

        $message->update([
            'status' => WhatsAppMessageStatus::Queued,
            'status_reason' => null,
            'error_code' => null,
            'failed_at' => null,
        ]);

        SendQueuedWhatsAppMessageJob::dispatch($message->id);

        return back()->with('status', 'Message queued for another attempt.');
    }
}
