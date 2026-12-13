@extends('layouts.superadmin')

@section('title', 'New page')

@section('content')
    <form method="POST" action="{{ route('superadmin.cms-pages.store') }}" class="card border-0 shadow-sm">
        @csrf
        <div class="card-body">
            @include('superadmin.cms-pages._form')
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-teal">Create page</button>
            <a href="{{ route('superadmin.cms-pages.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
