@extends('layouts.app')

@section('title', 'Collect Balance')

@section('content')
<div class="page-toolbar">
    <div>
        <h1>Collect Balance</h1>
        <p>Receive pending balance only — package, fee period, and membership stay unchanged</p>
    </div>
    <div class="toolbar-actions">
        <a href="{{ route('payments.collect-balance') }}" class="btn btn-secondary">Back to list</a>
    </div>
</div>

<div class="form-card" style="max-width:520px">
    <div class="balance-collect-summary">
        <div class="bcs-member">
            <div class="bcs-avatar">{{ $member->initials }}</div>
            <div>
                <strong>{{ $member->full_name }}</strong>
                <div class="bcs-meta">
                    {{ $member->member_code }}
                    @if($member->device_user_id) · Bio {{ $member->device_user_id }} @endif
                    @if($member->phone) · {{ $member->phone }} @endif
                </div>
            </div>
        </div>
        <div class="bcs-due">
            <span>Pending balance</span>
            <strong>{{ money($balanceDue) }}</strong>
        </div>
    </div>
    <p class="field-hint" style="margin:0 0 16px">Only pending amount is collected. Package and fee dates are not edited.</p>

    <form method="POST" action="{{ route('payments.collect-balance.store', $member) }}" id="collect-balance-form">
        @csrf

        <div class="form-grid" style="grid-template-columns:1fr 1fr">
            <div class="form-group" style="grid-column:1 / -1">
                <label>Collect amount ({{ currency_symbol() }}) <span class="req">*</span></label>
                <input
                    type="number"
                    step="0.01"
                    min="0.01"
                    max="{{ number_format($balanceDue, 2, '.', '') }}"
                    name="amount"
                    id="amount"
                    class="form-control @error('amount') is-invalid @enderror"
                    value="{{ old('amount', number_format($balanceDue, 2, '.', '')) }}"
                    required
                    autofocus
                >
                @error('amount')<span class="field-error">{{ $message }}</span>@enderror
                <p class="field-hint">Full or partial. Remaining after this payment: <strong id="remaining-hint">{{ money(0) }}</strong></p>
            </div>

            <div class="form-group">
                <label>Method <span class="req">*</span></label>
                <select name="method" class="form-select" required>
                    @foreach(['cash','card','bank_transfer','online','other'] as $m)
                        <option value="{{ $m }}" @selected(old('method', 'cash') === $m)>{{ ucfirst(str_replace('_',' ',$m)) }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-group">
                <label>Payment date <span class="req">*</span></label>
                <input type="date" name="payment_date" class="form-control" value="{{ old('payment_date', now()->format('Y-m-d')) }}" required>
            </div>

            <div class="form-group" style="grid-column:1 / -1">
                <label>Account</label>
                <select name="account_id" class="form-select">
                    <option value="">Select account</option>
                    @foreach($accounts as $account)
                        <option value="{{ $account->id }}" @selected((string) old('account_id') === (string) $account->id)>
                            {{ $account->name }} ({{ $account->code }})
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="form-actions" style="margin-top:18px;display:flex;gap:10px;flex-wrap:wrap">
            <button type="submit" class="btn btn-primary">Collect pending balance</button>
            <a href="{{ route('payments.collect-balance') }}" class="btn btn-ghost">Cancel</a>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
(function () {
  const due = {{ json_encode($balanceDue) }};
  const input = document.getElementById('amount');
  const hint = document.getElementById('remaining-hint');
  const symbol = @json(currency_symbol());
  function fmt(n) {
    try {
      return new Intl.NumberFormat(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(n);
    } catch (e) {
      return String(n);
    }
  }
  function refresh() {
    const paid = Math.max(0, parseFloat(input?.value || '0') || 0);
    const remaining = Math.max(0, Math.round((due - Math.min(paid, due)) * 100) / 100);
    if (hint) hint.textContent = symbol + fmt(remaining);
  }
  input?.addEventListener('input', refresh);
  refresh();
})();
</script>
@endpush
