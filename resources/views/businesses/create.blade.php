@extends('layouts.app')

@section('title', 'Create Business — AI Builds My Website')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">Create New Business Project</h1>
        <p class="mt-1 text-sm text-slate-600">Provide available business details, links, and files. Save anytime and resume later.</p>
    </div>

    @include('businesses._wizard')
</div>
@endsection

