@extends('layouts.app')

@php $collectBalance = request()->boolean('collect_balance'); @endphp

@section('title', $collectBalance ? 'Collect Balance' : 'Collect Fee Payment')

@section('content')
<div class="page-toolbar">
    <div>
        <h1>{{ $collectBalance ? 'Collect Balance' : 'Collect Fee Payment' }}</h1>
        <p>{{ $collectBalance ? 'Receive outstanding pending balance from a member' : 'Record membership fee for a member' }}</p>
    </div>
    <div class="toolbar-actions">
        <a href="{{ $collectBalance ? route('payments.collect-balance') : route('payments.index') }}" class="btn btn-secondary">
            {{ $collectBalance ? 'Back to Collect Balance' : 'Back to list' }}
        </a>
    </div>
</div>
@include('payments.form', ['payment' => null, 'members' => $members, 'accounts' => $accounts, 'plans' => $plans])
@endsection
