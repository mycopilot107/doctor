@extends('layouts.public')

@section('title', $page->meta_title ?: $page->title)
@section('description', $page->meta_description ?: ($page->excerpt ?: config('seo.default_description')))
@section('canonical', $page->slug === 'home' ? url('/') : $page->publicUrl())

@if ($page->slug === 'home')
    @push('seo')
        <script type="application/ld+json">
            {!! json_encode([
                '@context' => 'https://schema.org',
                '@type' => 'SoftwareApplication',
                'name' => config('app.name'),
                'applicationCategory' => 'BusinessApplication',
                'operatingSystem' => 'Web, Android',
                'url' => url('/'),
                'description' => $page->meta_description ?: config('seo.default_description'),
            ], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) !!}
        </script>
    @endpush
@endif

@section('content')
    <article class="card shadow-sm border-0">
        <div class="card-body p-4 p-md-5 cms-page">
            <h1 class="h2 mb-2">{{ $page->title }}</h1>
            <p class="text-secondary small mb-4">Last updated {{ $page->updated_at?->format('d M Y') }}</p>

            {!! $body !!}
        </div>
    </article>
@endsection
