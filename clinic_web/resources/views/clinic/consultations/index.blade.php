@extends('layouts.clinic')

@section('title', 'Consultations')

@section('content')
    <h2 class="h4 mb-3">Consultations</h2>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Date</th><th>Patient</th><th>Doctor</th><th>Diagnosis</th><th class="text-end"></th></tr>
                </thead>
                <tbody>
                    @forelse ($consultations as $consultation)
                        <tr>
                            <td>{{ $consultation->created_at->format('d M Y H:i') }}</td>
                            <td>
                                {{ $consultation->patient?->name }}
                                <div class="small text-secondary">{{ $consultation->patient?->uhid }}</div>
                            </td>
                            <td>{{ $consultation->doctor?->name }}</td>
                            <td>{{ \Illuminate\Support\Str::limit($consultation->diagnosis ?? '-', 60) }}</td>
                            <td class="text-end">
                                <a href="{{ route('clinic.consultations.show', $consultation) }}" class="btn btn-outline-secondary btn-sm">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary py-4">No consultations recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $consultations->links() }}</div>
@endsection
