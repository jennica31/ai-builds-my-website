@extends('layouts.app')

@section('title', 'Edit ' . $business->name . ' — AI Builds My Website')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">{{ $business->name }}</h1>
            <p class="mt-1 text-sm text-slate-600">{{ $business->city }} @if($business->category) &bull; {{ $business->category }} @endif</p>
        </div>
        <a href="{{ route('businesses.show', $business) }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
            Open Project Overview
        </a>
    </div>

    @include('businesses._wizard')
</div>
@endsection

