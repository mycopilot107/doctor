@extends('layouts.public')

@section('title', $page->meta_title ?: $page->title)
@section('description', $page->meta_description ?: $page->excerpt)

@section('content')
    <article class="card shadow-sm border-0">
        <div class="card-body p-4 p-md-5 cms-page">
            <h1 class="h2 mb-2">{{ $page->title }}</h1>
            <p class="text-secondary small mb-4">Last updated {{ $page->updated_at?->format('d M Y') }}</p>

            {!! $body !!}
        </div>
    </article>
@endsection
