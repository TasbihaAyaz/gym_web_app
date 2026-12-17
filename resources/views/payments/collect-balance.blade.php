@extends('layouts.app')

@section('title', 'Collect Balance')

@section('content')
<div class="page-toolbar">
    <div>
        <h1>Collect Balance</h1>
        <p>Pending fee / balance amounts waiting to be collected</p>
    </div>
    <div class="toolbar-actions">
        <a href="{{ route('payments.index') }}" class="btn btn-secondary">All Fee Payments</a>
        @perm('payments.create')
        <a href="{{ route('payments.create') }}" class="btn btn-primary">
            <svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
            Collect Fee
        </a>
        @endperm
    </div>
</div>

<div class="mini-stats">
    <div class="mini-stat">
        <div class="label">Members with balance</div>
        <div class="value" style="color:var(--red)">{{ number_format($stats['members']) }}</div>
    </div>
    <div class="mini-stat">
        <div class="label">Total pending balance</div>
        <div class="value" style="color:var(--red)">{{ money($stats['amount']) }}</div>
    </div>
</div>

<form method="GET" action="{{ route('payments.collect-balance') }}" class="filter-bar" id="filter-form">
    <div class="filter-search">
        <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
        <input type="text" name="search" class="form-control" value="{{ request('search') }}" placeholder="Search name, member code, Bio ID, phone...">
    </div>
    <button type="submit" class="btn btn-secondary">Filter</button>
    @if(request('search'))
        <a href="{{ route('payments.collect-balance') }}" class="btn btn-ghost">Reset</a>
    @endif
</form>

<div class="table-card">
    @if($members->count())
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Member ID</th>
                        <th>Member</th>
                        <th>Package</th>
                        <th>Fee period</th>
                        <th>Pending balance</th>
                        <th style="text-align:right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($members as $member)
                        @php
                            $sub = $member->activeSubscription;
                            $balanceDue = round((float) ($sub?->balance_due ?? 0), 2);
                            $plan = $sub?->plan;
                        @endphp
                        <tr>
                            <td style="font-weight:700">{{ $member->member_code }}</td>
                            <td>
                                <div style="font-weight:600">{{ $member->full_name }}</div>
                                <div style="font-size:12px;color:var(--text-mute)">
                                    {{ $member->device_user_id ? 'Bio '.$member->device_user_id : '' }}
                                    {{ $member->phone ? ($member->device_user_id ? ' · ' : '').$member->phone : '' }}
                                </div>
                            </td>
                            <td>{{ $plan?->name ?? '—' }}</td>
                            <td>
                                @if($sub?->start_date && $sub?->end_date)
                                    {{ $sub->start_date->format('M d, Y') }} — {{ $sub->end_date->format('M d, Y') }}
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                <span class="balance-due-pill">{{ money($balanceDue) }}</span>
                            </td>
                            <td>
                                <div class="table-actions" style="justify-content:flex-end">
                                    @perm('payments.create')
                                    <button
                                        type="button"
                                        class="btn btn-primary btn-sm"
                                        data-collect-balance-open
                                        data-member-id="{{ $member->id }}"
                                        data-member-name="{{ $member->full_name }}"
                                        data-member-meta="{{ $member->member_code }}{{ $member->device_user_id ? ' · Bio '.$member->device_user_id : '' }}{{ $member->phone ? ' · '.$member->phone : '' }}"
                                        data-member-initials="{{ $member->initials }}"
                                        data-balance-due="{{ number_format($balanceDue, 2, '.', '') }}"
                                        data-balance-label="{{ money($balanceDue) }}"
                                        data-store-url="{{ route('payments.collect-balance.store', $member) }}"
                                    >Collect balance</button>
                                    @endperm
                                    @perm('members.view')
                                    <a href="{{ route('members.show', $member) }}" class="btn-icon" title="View member">
                                        <svg viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                    </a>
                                    @endperm
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @include('partials.pagination', ['paginator' => $members])
    @else
        <div class="empty-state">
            <div class="empty-icon"><svg viewBox="0 0 24 24"><path d="M12 1v22"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg></div>
            <h3>No pending balances</h3>
            <p>All members are clear — nothing waiting to collect.</p>
            <a href="{{ route('payments.index') }}" class="btn btn-secondary">Back to Fee Payments</a>
        </div>
    @endif
</div>

{{-- Pending balance only — does not touch package / fee period / membership --}}
<div class="cb-modal-root" id="collect-balance-modal" aria-hidden="true" hidden>
    <div class="cb-modal-backdrop" data-collect-balance-close></div>
    <div class="cb-modal" role="dialog" aria-modal="true" aria-labelledby="cb-modal-title">
        <div class="cb-modal-head">
            <div>
                <h2 id="cb-modal-title">Collect pending balance</h2>
                <p>Only reduces outstanding balance. Package and fee period stay unchanged.</p>
            </div>
            <button type="button" class="btn-icon" data-collect-balance-close title="Close" aria-label="Close">
                <svg viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="balance-collect-summary" style="margin:0 0 14px">
            <div class="bcs-member">
                <div class="bcs-avatar" id="cb-avatar">—</div>
                <div>
                    <strong id="cb-name">Member</strong>
                    <div class="bcs-meta" id="cb-meta"></div>
                </div>
            </div>
            <div class="bcs-due">
                <span>Pending balance</span>
                <strong id="cb-due-label">—</strong>
            </div>
        </div>

        <form method="POST" action="#" id="collect-balance-modal-form">
            @csrf
            <div class="form-grid" style="grid-template-columns:1fr 1fr;gap:12px">
                <div class="form-group" style="grid-column:1 / -1">
                    <label>Collect amount ({{ currency_symbol() }}) <span class="req">*</span></label>
                    <input
                        type="number"
                        step="0.01"
                        min="0.01"
                        name="amount"
                        id="cb-amount"
                        class="form-control"
                        required
                        autofocus
                    >
                    <p class="field-hint">Full or partial. Remaining after this payment: <strong id="cb-remaining">{{ money(0) }}</strong></p>
                </div>

                <div class="form-group">
                    <label>Method <span class="req">*</span></label>
                    <select name="method" class="form-select" required>
                        @foreach(['cash','card','bank_transfer','online','other'] as $m)
                            <option value="{{ $m }}" @selected($m === 'cash')>{{ ucfirst(str_replace('_',' ',$m)) }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label>Payment date <span class="req">*</span></label>
                    <input type="date" name="payment_date" class="form-control" value="{{ now()->format('Y-m-d') }}" required>
                </div>

                <div class="form-group" style="grid-column:1 / -1">
                    <label>Account</label>
                    <select name="account_id" class="form-select">
                        <option value="">Select account</option>
                        @foreach(($accounts ?? []) as $account)
                            <option value="{{ $account->id }}">{{ $account->name }} ({{ $account->code }})</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="form-actions" style="margin-top:16px;display:flex;gap:10px;flex-wrap:wrap">
                <button type="submit" class="btn btn-primary">Collect pending balance</button>
                <button type="button" class="btn btn-ghost" data-collect-balance-close>Cancel</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('styles')
<style>
.cb-modal-root {
  position: fixed;
  inset: 0;
  z-index: 1400;
  display: grid;
  place-items: center;
  padding: 20px;
}
.cb-modal-root[hidden] { display: none !important; }
.cb-modal-backdrop {
  position: absolute;
  inset: 0;
  background: rgba(5, 5, 12, 0.65);
  backdrop-filter: blur(8px);
}
.cb-modal {
  position: relative;
  width: min(520px, 100%);
  max-height: min(90vh, 720px);
  overflow: auto;
  background: linear-gradient(180deg, var(--card, #1a1a28), var(--card-2, #12121c));
  border: 1px solid var(--border);
  border-radius: 18px;
  padding: 22px 20px 18px;
  box-shadow: 0 30px 80px rgba(0, 0, 0, 0.55);
}
.cb-modal-head {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 12px;
  margin-bottom: 14px;
}
.cb-modal-head h2 {
  margin: 0 0 4px;
  font-size: 17px;
}
.cb-modal-head p {
  margin: 0;
  font-size: 12.5px;
  color: var(--text-mute);
  line-height: 1.45;
}
</style>
@endpush

@push('scripts')
<script>
(() => {
  const modal = document.getElementById('collect-balance-modal');
  const form = document.getElementById('collect-balance-modal-form');
  const amountInput = document.getElementById('cb-amount');
  const remainingEl = document.getElementById('cb-remaining');
  const symbol = @json(currency_symbol());
  let due = 0;

  function money(n) {
    const v = Number(n || 0);
    try {
      return symbol + v.toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 2 });
    } catch (e) {
      return symbol + String(v);
    }
  }

  function refreshRemaining() {
    const paid = Math.max(0, parseFloat(amountInput?.value || '0') || 0);
    const remaining = Math.max(0, Math.round((due - Math.min(paid, due)) * 100) / 100);
    if (remainingEl) remainingEl.textContent = money(remaining);
  }

  function openModal(btn) {
    if (!modal || !form || !btn) return;
    due = Math.max(0, parseFloat(btn.dataset.balanceDue || '0') || 0);
    form.action = btn.dataset.storeUrl || '#';
    document.getElementById('cb-avatar').textContent = btn.dataset.memberInitials || '—';
    document.getElementById('cb-name').textContent = btn.dataset.memberName || 'Member';
    document.getElementById('cb-meta').textContent = btn.dataset.memberMeta || '';
    document.getElementById('cb-due-label').textContent = btn.dataset.balanceLabel || money(due);
    amountInput.max = due.toFixed(2);
    amountInput.value = due.toFixed(2);
    refreshRemaining();
    modal.hidden = false;
    modal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
    setTimeout(() => amountInput?.focus(), 40);
  }

  function closeModal() {
    if (!modal) return;
    modal.hidden = true;
    modal.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
  }

  document.querySelectorAll('[data-collect-balance-open]').forEach((btn) => {
    btn.addEventListener('click', () => openModal(btn));
  });

  document.querySelectorAll('[data-collect-balance-close]').forEach((el) => {
    el.addEventListener('click', closeModal);
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && modal && !modal.hidden) closeModal();
  });

  amountInput?.addEventListener('input', refreshRemaining);

  form?.addEventListener('submit', () => {
    const paid = Math.max(0, parseFloat(amountInput?.value || '0') || 0);
    if (paid > due + 0.0001) {
      alert('Amount cannot be more than pending balance (' + money(due) + ').');
      return false;
    }
  });
})();
</script>
@endpush
