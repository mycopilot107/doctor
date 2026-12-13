@extends('layouts.superadmin')

@section('title', 'Edit page')

@section('content')
    <form method="POST" action="{{ route('superadmin.cms-pages.update', $page) }}" class="card border-0 shadow-sm">
        @csrf
        @method('PUT')
        <div class="card-body">
            @include('superadmin.cms-pages._form')
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-teal">Save changes</button>
            <a href="{{ route('superadmin.cms-pages.index') }}" class="btn btn-outline-secondary">Back</a>
        </div>
    </form>
@endsection
