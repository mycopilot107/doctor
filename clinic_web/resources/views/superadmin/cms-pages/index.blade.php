@extends('layouts.superadmin')

@section('title', 'CMS Pages')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <p class="text-secondary mb-0">Public pages such as terms, privacy and about.</p>
        <a href="{{ route('superadmin.cms-pages.create') }}" class="btn btn-teal btn-sm">New page</a>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Title</th><th>Slug</th><th>Status</th><th>Updated</th><th class="text-end">Actions</th></tr>
                </thead>
                <tbody>
                    @forelse ($pages as $page)
                        <tr>
                            <td class="fw-semibold">{{ $page->title }}</td>
                            <td><code>{{ $page->slug }}</code></td>
                            <td><span class="badge text-bg-{{ $page->is_published ? 'success' : 'secondary' }}">{{ $page->is_published ? 'Published' : 'Draft' }}</span></td>
                            <td class="small">
                                {{ $page->updated_at?->format('d M Y') }}
                                @if ($page->updatedBy) <span class="text-secondary">by {{ $page->updatedBy->name }}</span> @endif
                            </td>
                            <td class="text-end text-nowrap">
                                @if ($page->is_published)
                                    <a href="{{ $page->publicUrl() }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm">View</a>
                                @endif
                                <form method="POST" action="{{ route('superadmin.cms-pages.publish', $page) }}" class="d-inline">
                                    @csrf @method('PATCH')
                                    <button class="btn btn-outline-{{ $page->is_published ? 'warning' : 'success' }} btn-sm">
                                        {{ $page->is_published ? 'Unpublish' : 'Publish' }}
                                    </button>
                                </form>
                                <a href="{{ route('superadmin.cms-pages.edit', $page) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
                                <form method="POST" action="{{ route('superadmin.cms-pages.destroy', $page) }}" class="d-inline"
                                      onsubmit="return confirm('Delete this page?')">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-outline-danger btn-sm">Delete</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary py-4">No pages yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $pages->links() }}</div>
@endsection
