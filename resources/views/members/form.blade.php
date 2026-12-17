@php $isEdit = isset($member) && $member; @endphp
<div class="form-card" style="max-width:920px">
    <form method="POST" action="{{ $isEdit ? route('members.update', $member) : route('members.store') }}" enctype="multipart/form-data">
        @csrf
        @if($isEdit) @method('PUT') @endif

        <div class="upload-row">
            <div class="upload-preview" id="avatar-preview">
                @if($isEdit && $member->avatar_url)
                    <img src="{{ $member->avatar_url }}" alt="{{ $member->full_name }}">
                @else
                    <span class="upload-initials">{{ $isEdit ? $member->initials : 'MP' }}</span>
                @endif
            </div>
            <div class="upload-fields">
                <label>Profile Photo</label>
                <input type="file" name="avatar" id="avatar-input" class="form-control @error('avatar') is-invalid @enderror" accept="image/*">
                <p class="field-hint">JPG, PNG or WEBP · max 2MB. Shown on dashboard and member lists.</p>
                @error('avatar')<span class="field-error">{{ $message }}</span>@enderror
                @if($isEdit && $member->avatar)
                    <label class="switch-row compact" style="margin-top:10px">
                        <input type="checkbox" name="remove_avatar" value="1">
                        <span><strong>Remove current photo</strong></span>
                    </label>
                @endif
            </div>
        </div>

        <div class="form-grid">
            <div class="form-group">
                <label>Full Name <span class="req">*</span></label>
                <input type="text" name="first_name" class="form-control @error('first_name') is-invalid @enderror" value="{{ old('first_name', isset($member) ? $member->full_name : '') }}" required>
                @error('first_name')<span class="field-error">{{ $message }}</span>@enderror
            </div>
            <div class="form-group">
                <label>Email</label>
                <input type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $member->email ?? '') }}">
                @error('email')<span class="field-error">{{ $message }}</span>@enderror
            </div>
            <div class="form-group">
                <label>Phone @unless($isEdit)<span class="req">*</span>@endunless</label>
                <input type="text" name="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ old('phone', $member->phone ?? '') }}" @unless($isEdit) required @endunless>
                @error('phone')<span class="field-error">{{ $message }}</span>@enderror
            </div>
            @if(isset($member) && $member->exists)
                <div class="form-group">
                    <label>Biometric ID</label>
                    <input type="text" class="form-control" value="{{ $member->device_user_id }}" readonly>
                    <small style="display:block;margin-top:4px;font-size:11.5px;color:var(--text-mute)">Auto-generated. Enroll this ID on the ZKTeco K50.</small>
                </div>
            @endif
            <div class="form-group">
                <label>Gender @unless($isEdit)<span class="req">*</span>@endunless</label>
                <select name="gender" class="form-select @error('gender') is-invalid @enderror" @unless($isEdit) required @endunless>
                    <option value="">Select gender</option>
                    @foreach(['male','female','other'] as $g)
                        <option value="{{ $g }}" @selected(old('gender', $member->gender ?? '') === $g)>{{ ucfirst($g) }}</option>
                    @endforeach
                </select>
                @error('gender')<span class="field-error">{{ $message }}</span>@enderror
            </div>
            <div class="form-group">
                <label>Trainer</label>
                <select name="trainer_id" class="form-select searchable @error('trainer_id') is-invalid @enderror" data-placeholder="Self training" data-search-placeholder="Search trainer...">
                    <option value="">Self training</option>
                    @foreach($trainers ?? [] as $trainer)
                        <option value="{{ $trainer->id }}" @selected((string) old('trainer_id', $member->trainer_id ?? '') === (string) $trainer->id)>{{ $trainer->full_name }}</option>
                    @endforeach
                </select>
                <p class="field-hint">Leave as Self training if the member has no assigned trainer.</p>
                @error('trainer_id')<span class="field-error">{{ $message }}</span>@enderror
            </div>
            <div class="form-group">
                <label>Date of Birth</label>
                <input type="date" name="date_of_birth" class="form-control" value="{{ old('date_of_birth', isset($member) && $member->date_of_birth ? $member->date_of_birth->format('Y-m-d') : '') }}">
            </div>
            <div class="form-group">
                <label>Status <span class="req">*</span></label>
                <select name="status" class="form-select" required>
                    @foreach(['active','pending','leave','cancelled'] as $st)
                        <option value="{{ $st }}" @selected(old('status', $member->status ?? 'active') === $st)>{{ ucfirst($st) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label>Staff / Trainer</label>
                <label class="switch-row compact" style="margin-top:6px">
                    <input type="checkbox" name="is_staff" value="1" @checked(old('is_staff', $member->is_staff ?? false))>
                    <span><strong>Staff attendance</strong> — include in Staff / Trainers filter (off / late)</span>
                </label>
            </div>
            <div class="form-group">
                <label>Joined Date @unless($isEdit)<span class="req">*</span>@endunless</label>
                <input type="date" name="joined_at" class="form-control @error('joined_at') is-invalid @enderror" value="{{ old('joined_at', isset($member) && $member->joined_at ? $member->joined_at->format('Y-m-d') : now()->format('Y-m-d')) }}" @unless($isEdit) required @endunless>
                @error('joined_at')<span class="field-error">{{ $message }}</span>@enderror
            </div>
            <div class="form-group">
                <label>Emergency Contact</label>
                <input type="text" name="emergency_contact" class="form-control @error('emergency_contact') is-invalid @enderror" value="{{ old('emergency_contact', $member->emergency_contact ?? '') }}">
                @error('emergency_contact')<span class="field-error">{{ $message }}</span>@enderror
            </div>
            <div class="form-group full">
                <label>Address</label>
                <input type="text" name="address" class="form-control" value="{{ old('address', $member->address ?? '') }}">
            </div>
            <div class="form-group full">
                <label>Notes</label>
                <textarea name="notes" class="form-textarea" rows="3">{{ old('notes', $member->notes ?? '') }}</textarea>
            </div>
        </div>

        @unless($isEdit)
        @php
            $plans = $plans ?? collect();
            $subscription = $subscription ?? ($member->activeSubscription ?? null);
            $defaultStart = old('fee_start_date', $subscription?->start_date?->format('Y-m-d') ?? now()->format('Y-m-d'));
            $defaultEnd = old('fee_end_date', $subscription?->end_date?->format('Y-m-d') ?? now()->addDays(30)->format('Y-m-d'));
            $defaultAdmission = old(
                'admission_fee',
                $existingAdmissionFee
                    ?? (($defaultAdmissionFee ?? 0) > 0 ? $defaultAdmissionFee : '')
            );
        @endphp

        <div class="fee-period-card">
            <div class="card-head" style="margin-bottom:14px">
                <div>
                    <h3 style="font-size:15px">Fee / Membership Period</h3>
                    <p style="font-size:12.5px;color:var(--text-dim);margin-top:3px">Select package, collect admission fee, and set fee validity dates</p>
                </div>
            </div>
            <div class="form-grid">
                <div class="form-group">
                    <label>Package <span class="req">*</span></label>
                    <select name="membership_plan_id" id="membership_plan_id" class="form-select searchable @error('membership_plan_id') is-invalid @enderror" data-placeholder="Select package" data-search-placeholder="Search package..." required>
                        <option value="">Select package</option>
                        @foreach($plans as $plan)
                            <option value="{{ $plan->id }}"
                                data-duration="{{ $plan->duration_days }}"
                                data-price="{{ $plan->price }}"
                                data-name="{{ $plan->name }}"
                                @selected((string) old('membership_plan_id', $subscription->membership_plan_id ?? '') === (string) $plan->id)>
                                {{ $plan->name }} — {{ money($plan->price) }} / {{ $plan->duration_days }} days
                            </option>
                        @endforeach
                    </select>
                    @error('membership_plan_id')<span class="field-error">{{ $message }}</span>@enderror
                    <p class="field-hint">Selecting a package records fee revenue. Split as monthly fee + discount + balance.</p>
                </div>
                <div class="form-group">
                    <label>Admission fee ({{ currency_symbol() }}) <span class="req">*</span></label>
                    <input type="number" step="0.01" min="0" name="admission_fee" id="admission_fee" class="form-control @error('admission_fee') is-invalid @enderror" value="{{ $defaultAdmission !== '' ? $defaultAdmission : '0' }}" placeholder="0" required>
                    @error('admission_fee')<span class="field-error">{{ $message }}</span>@enderror
                    <p class="field-hint">One-time joining fee, separate from package amount. Enter 0 if not collected.</p>
                </div>
                <div class="form-group">
                    <label>Monthly fee ({{ currency_symbol() }}) <span class="req">*</span></label>
                    <input type="number" step="0.01" min="0" name="fee_amount_paid" id="fee_amount_paid" class="form-control @error('fee_amount_paid') is-invalid @enderror" value="{{ old('fee_amount_paid', $subscription->amount_paid ?? '0') }}" placeholder="0" required>
                    @error('fee_amount_paid')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="form-group">
                    <label>Discount ({{ currency_symbol() }}) <span class="req">*</span></label>
                    @php
                        $oldDiscount = old('fee_discount');
                        $oldBalance = old('fee_balance');
                        if ($oldDiscount === null && $subscription?->plan) {
                            $oldBalance = $oldBalance ?? (float) ($subscription->balance_due ?? 0);
                            $oldDiscount = max(0, (float) $subscription->plan->price - (float) $subscription->amount_paid - (float) $oldBalance);
                        }
                    @endphp
                    <input type="number" step="0.01" min="0" name="fee_discount" id="fee_discount" class="form-control @error('fee_discount') is-invalid @enderror" value="{{ $oldDiscount ?? '0' }}" placeholder="0" required>
                    @error('fee_discount')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="form-group">
                    <label>Balance ({{ currency_symbol() }}) <span class="req">*</span></label>
                    <input type="number" step="0.01" min="0" name="fee_balance" id="fee_balance" class="form-control @error('fee_balance') is-invalid @enderror" value="{{ $oldBalance ?? old('fee_balance', $subscription->balance_due ?? '0') }}" placeholder="0" required>
                    @error('fee_balance')<span class="field-error">{{ $message }}</span>@enderror
                    <p class="field-hint" id="fee-discount-hint">Typing discount auto-reduces Monthly fee. Total = Admission + Monthly − Balance.</p>
                </div>
                <div class="form-group">
                    <label>Subscription Status <span class="req">*</span></label>
                    <select name="subscription_status" class="form-select" required>
                        @foreach(['active','pending','leave','cancelled'] as $st)
                            <option value="{{ $st }}" @selected(old('subscription_status', $subscription->status ?? 'active') === $st)>{{ ucfirst($st) }}</option>
                        @endforeach
                    </select>
                </div>
                <input type="hidden" name="fee_start_date" id="fee_start_date" value="{{ $defaultStart }}">
                <div class="form-group">
                    <label>Fee Expiry Date <span class="req">*</span></label>
                    <input type="date" name="fee_end_date" id="fee_end_date" class="form-control @error('fee_end_date') is-invalid @enderror" value="{{ $defaultEnd }}" required>
                    @error('fee_end_date')<span class="field-error">{{ $message }}</span>@enderror
                    <p class="field-hint" id="fee-period-hint">Starts from join date; expiry auto-fills from package duration.</p>
                </div>
                <div class="form-group">
                    <label>Method <span class="req">*</span></label>
                    <select name="fee_method" id="fee_method" class="form-select @error('fee_method') is-invalid @enderror" required>
                        @foreach(['cash','card','bank_transfer','online','other'] as $m)
                            <option value="{{ $m }}" @selected(old('fee_method', 'cash') === $m)>{{ ucfirst(str_replace('_', ' ', $m)) }}</option>
                        @endforeach
                    </select>
                    @error('fee_method')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="form-group full">
                    <div class="fee-total-paid" id="fee-total-paid" style="display:flex;justify-content:space-between;align-items:center;gap:12px;padding:12px 14px;border:1px solid var(--border);border-radius:10px;background:var(--bg-soft, rgba(77,150,255,.04))">
                        <div>
                            <div style="font-size:12px;color:var(--text-mute)">Total paid now</div>
                            <div style="font-size:12px;color:var(--text-dim);margin-top:2px" id="fee-total-breakdown">Admission + Monthly fee</div>
                        </div>
                        <div style="font-size:20px;font-weight:800;color:var(--green,#22c55e)" id="fee-total-value">{{ currency_symbol() }}0.00</div>
                    </div>
                </div>
            </div>
        </div>
        @endunless

        <div class="form-actions">
            <a href="{{ route('members.index') }}" class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $isEdit ? 'Update Member' : 'Save Member' }}</button>
        </div>
    </form>
</div>
<script>
document.getElementById('avatar-input')?.addEventListener('change', function (e) {
    const file = e.target.files?.[0];
    const box = document.getElementById('avatar-preview');
    if (!file || !box) return;
    const url = URL.createObjectURL(file);
    box.innerHTML = '<img src="' + url + '" alt="Preview">';
});

@unless($isEdit)
(function () {
    const planSelect = document.getElementById('membership_plan_id');
    const startInput = document.getElementById('fee_start_date');
    const endInput = document.getElementById('fee_end_date');
    const joinedInput = document.querySelector('input[name="joined_at"]');
    const paidInput = document.getElementById('fee_amount_paid');
    const admissionInput = document.getElementById('admission_fee');
    const discountInput = document.getElementById('fee_discount');
    const balanceInput = document.getElementById('fee_balance');
    const discountHint = document.getElementById('fee-discount-hint');
    const hint = document.getElementById('fee-period-hint');
    const totalValue = document.getElementById('fee-total-value');
    const totalBreakdown = document.getElementById('fee-total-breakdown');
    const currencySymbol = @json(currency_symbol());

    function num(el) {
        const v = parseFloat(el?.value || '');
        return Number.isFinite(v) ? v : 0;
    }

    // Gross monthly before discount (so typing discount does not compound).
    let grossMonthly = Math.max(0, num(paidInput) + num(discountInput));

    function addDays(dateStr, days) {
        if (!dateStr) return '';
        const d = new Date(dateStr + 'T00:00:00');
        d.setDate(d.getDate() + Number(days || 0));
        const y = d.getFullYear();
        const m = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return y + '-' + m + '-' + day;
    }

    function packagePrice() {
        const opt = planSelect?.selectedOptions?.[0];
        return opt?.value ? Number(opt.dataset.price || 0) : 0;
    }

    function money(n) {
        return currencySymbol + Number(n || 0).toFixed(2);
    }

    function syncStartFromJoined() {
        const start = joinedInput?.value || @json(now()->format('Y-m-d'));
        if (startInput) startInput.value = start;
        return start;
    }

    function applyDiscountToMonthly() {
        if (!paidInput) return;
        const discount = num(discountInput);
        if (!grossMonthly && packagePrice()) {
            grossMonthly = packagePrice();
        }
        if (!grossMonthly && num(paidInput)) {
            grossMonthly = num(paidInput) + discount;
        }
        paidInput.value = Math.max(0, grossMonthly - discount).toFixed(2);
        updateHint();
    }

    function updateTotalPaid() {
        const admission = num(admissionInput);
        const monthly = num(paidInput);
        const discount = num(discountInput);
        const balance = num(balanceInput);
        // Discount is already subtracted into the Monthly fee field.
        const monthlyNet = Math.max(0, monthly - balance);
        const total = admission + monthlyNet;
        if (totalValue) totalValue.textContent = money(total);
        if (totalBreakdown) {
            const parts = ['Admission ' + money(admission), 'Monthly fee ' + money(monthly)];
            if (discount > 0) {
                parts.unshift('Gross ' + money(grossMonthly || (monthly + discount)));
                parts.push('(discount ' + money(discount) + ' applied)');
            }
            if (balance > 0) parts.push('− Balance ' + money(balance));
            totalBreakdown.textContent = parts.join(' ');
        }
    }

    function updateHint() {
        const price = packagePrice();
        updateTotalPaid();
        if (!discountHint) return;
        const paid = num(paidInput);
        const discount = num(discountInput);
        const balance = num(balanceInput);
        if (!price) {
            discountHint.textContent = 'Typing discount auto-reduces Monthly fee. Total = Admission + Monthly − Balance.';
            return;
        }
        const sum = paid + discount + balance;
        const ok = Math.abs(sum - price) < 0.01;
        discountHint.textContent =
            'Discount reduces Monthly fee automatically. Package ' + price.toFixed(0)
            + ' = monthly ' + paid.toFixed(0)
            + ' + discount ' + discount.toFixed(0)
            + ' + balance ' + balance.toFixed(0)
            + (ok ? '.' : ' (check: currently ' + sum.toFixed(0) + ').');
    }

    function syncEndFromPlan() {
        const opt = planSelect?.selectedOptions?.[0];
        const price = packagePrice();
        const start = syncStartFromJoined();
        if (opt?.value && price && paidInput) {
            const blank =
                (paidInput.value === '' || paidInput.value === null)
                && (discountInput?.value === '' || discountInput?.value === null)
                && (balanceInput?.value === '' || balanceInput?.value === null);
            if (blank) {
                if (discountInput) discountInput.value = '0.00';
                if (balanceInput) balanceInput.value = '0.00';
                grossMonthly = price;
                paidInput.value = price.toFixed(2);
            } else {
                grossMonthly = price;
                applyDiscountToMonthly();
                if (opt?.value && start && endInput) {
                    const duration = Number(opt.dataset.duration || 30);
                    endInput.value = addDays(start, duration);
                    if (hint) hint.textContent = 'Starts from join date; auto-set to ' + duration + ' days. You can change the expiry date.';
                }
                return;
            }
        }
        updateHint();
        if (!opt?.value || !start || !endInput) return;
        const duration = Number(opt.dataset.duration || 30);
        endInput.value = addDays(start, duration);
        if (hint) hint.textContent = 'Starts from join date; auto-set to ' + duration + ' days. You can change the expiry date.';
    }

    planSelect?.addEventListener('change', syncEndFromPlan);
    joinedInput?.addEventListener('change', syncEndFromPlan);
    admissionInput?.addEventListener('input', updateTotalPaid);
    discountInput?.addEventListener('input', applyDiscountToMonthly);
    paidInput?.addEventListener('input', () => {
        // Manual monthly edit becomes the new gross base (+ current discount).
        grossMonthly = num(paidInput) + num(discountInput);
        updateHint();
    });
    balanceInput?.addEventListener('input', updateHint);
    syncStartFromJoined();
    updateHint();
})();
@endunless
</script>
