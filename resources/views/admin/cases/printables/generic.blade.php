@extends('layouts.print')

@section('title', $documentType->name)

@section('content')
<x-ui.draft-watermark :confirmed="$isConfirmed ?? false" />

<div class="no-print" style="margin-bottom: 1.5rem; display: flex; justify-content: space-between; align-items: center;">
    <a href="{{ $case ? route('admin.cases.show', $case) : route('admin.setup-guide.step', ['step' => 2]) }}" style="font-size: 0.875rem; color: #475569; text-decoration: none;">
        &larr; Back
    </a>
    <button type="button" onclick="window.print()" style="padding: 0.4rem 0.8rem; font-size: 0.875rem; font-weight: 600; background: #0f172a; color: #fff; border: none; border-radius: 4px; cursor: pointer;">
        Print / Save as PDF
    </button>
</div>

<div style="margin-bottom: 1.5rem; text-align: center;">
    <h2 style="font-size: 1.15rem; text-transform: uppercase; font-weight: bold; margin: 0;">
        {{ $documentType->name }}
    </h2>
    @if($case)
        <p style="font-size: 0.875rem; color: #475569; margin-top: 0.25rem;">
            Case Docket: {{ $case->case_number }}
        </p>
    @endif
</div>

<div style="margin-bottom: 2.5rem; font-size: 0.95rem; line-height: 1.8; white-space: pre-wrap;">{{ $body }}</div>
@endsection

@section('signatories')
    @include('partials.signatory-block', ['signatories' => $signatories ?? []])
@endsection
