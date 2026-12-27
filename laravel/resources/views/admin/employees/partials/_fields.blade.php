{{-- ============================================================
    Employee form FIELDS (shared by create + edit).

    Modern sectioned layout with gradient icon chips:
      01 Identity & role      02 Contact
      03 Employment & joining 04 Family & bank   05 Documents

    Expects (from the parent view):
      @var \App\Models\Employee|null $item          null on create
      @var \Illuminate\Support\Collection $branches
      @var array $roles
      @var string $routePrefix

    The <form> tag, CSRF, action and footer buttons stay in the parent
    views; everything inside the form lives here so create/edit can
    never drift apart. All JS is self-contained below (@push scripts).
============================================================ --}}

@php
    /** @var \App\Models\Employee|null $item */
    $isEdit   = !is_null($item);
    // Unified old() + model value resolver for both modes.
    $val      = fn (string $f) => old($f, $item?->{$f});
    $joinDate = old('joining_date', optional($item?->joining_date)->format('Y-m-d'));
    $activeChecked = $isEdit
        ? old('is_active', $item->is_active ? '1' : '0') === '1'
        : old('is_active', '1') === '1';
    $photoUrl = ($isEdit && $item->photo)
        ? Illuminate\Support\Facades\Storage::disk('public')->url($item->photo)
        : null;
@endphp

{{-- 01 — IDENTITY & ROLE --}}
<div class="d-flex align-items-center gap-2 mb-1">
    <span class="rc-chip" style="--rc-a:#4f46e5;--rc-b:#7c3aed;"><i class="fas fa-user"></i></span>
    <div class="flex-grow-1">
        <div class="fw-semibold">Identity &amp; role</div>
        <div class="text-muted small">Who this employee is and where they sit in the structure</div>
    </div>
    <span class="badge rounded-pill text-body-tertiary border">01</span>
</div>
<div class="row g-3 mb-4">
    <div class="col-md-6">
        <label class="form-label" for="employee_code">Employee code</label>
        <input type="text" id="employee_code" name="employee_code"
               class="form-control @error('employee_code') is-invalid @enderror"
               placeholder="{{ $suggestedCode ?? '' }}{{ empty($suggestedCode ?? '') ? '' : ' (auto-assigned if blank)' }}"
               value="{{ $val('employee_code') }}">
        <div class="form-text">Leave blank to auto-generate (format: EMP-NNNNNN).</div>
        @error('employee_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label class="form-label" for="name">Full name <span class="text-danger">*</span></label>
        <input type="text" id="name" name="name"
               class="form-control @error('name') is-invalid @enderror" required
               value="{{ $val('name') }}">
        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label class="form-label" for="role">Role <span class="text-danger">*</span></label>
        <select id="role" name="role" class="form-select select2 @error('role') is-invalid @enderror" required>
            <option value="">Select role</option>
            @foreach ($roles as $roleKey => $roleMeta)
                <option value="{{ $roleKey }}" {{ $val('role') === $roleKey ? 'selected' : '' }}>
                    {{ $roleMeta['label'] }}
                </option>
            @endforeach
        </select>
        @error('role')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label class="form-label" for="branch_id">Branch <span class="text-danger">*</span></label>
        <select id="branch_id" name="branch_id"
                class="form-select select2 @error('branch_id') is-invalid @enderror" required>
            <option value="">Select branch</option>
            @foreach ($branches as $branch)
                <option value="{{ $branch->id }}"
                    {{ (int) $val('branch_id') === (int) $branch->id ? 'selected' : '' }}>
                    {{ $branch->branch_name }}
                </option>
            @endforeach
        </select>
        @error('branch_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>

{{-- 02 — CONTACT --}}
<div class="d-flex align-items-center gap-2 mb-1">
    <span class="rc-chip" style="--rc-a:#0284c7;--rc-b:#06b6d4;"><i class="fas fa-address-book"></i></span>
    <div class="flex-grow-1">
        <div class="fw-semibold">Contact</div>
        <div class="text-muted small">How the office reaches this employee</div>
    </div>
    <span class="badge rounded-pill text-body-tertiary border">02</span>
</div>
<div class="row g-3 mb-4">
    <div class="col-md-6">
        <label class="form-label" for="phone">Phone</label>
        <input type="tel" id="phone" name="phone"
               class="form-control @error('phone') is-invalid @enderror"
               inputmode="tel" value="{{ $val('phone') }}">
        @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label class="form-label" for="email">Email</label>
        <input type="email" id="email" name="email"
               class="form-control @error('email') is-invalid @enderror"
               inputmode="email" value="{{ $val('email') }}">
        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-12">
        <label class="form-label" for="address">Address</label>
        <textarea id="address" name="address" rows="2"
                  class="form-control @error('address') is-invalid @enderror">{{ $val('address') }}</textarea>
        @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>

{{-- 03 — EMPLOYMENT & JOINING --}}
<div class="d-flex align-items-center gap-2 mb-1">
    <span class="rc-chip" style="--rc-a:#059669;--rc-b:#14b8a6;"><i class="fas fa-briefcase"></i></span>
    <div class="flex-grow-1">
        <div class="fw-semibold">Employment &amp; joining</div>
        <div class="text-muted small">Salary, joining record and department history</div>
    </div>
    <span class="badge rounded-pill text-body-tertiary border">03</span>
</div>
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <label class="form-label" for="salary">Salary (Tk)</label>
        <div class="input-group">
            <span class="input-group-text">৳</span>
            <input type="number" step="0.01" min="0" id="salary" name="salary"
                   class="form-control @error('salary') is-invalid @enderror"
                   value="{{ $val('salary') }}">
            @error('salary')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    </div>
    <div class="col-md-4">
        <label class="form-label" for="joining_date">Joining date</label>
        <input type="date" id="joining_date" name="joining_date"
               class="form-control @error('joining_date') is-invalid @enderror"
               max="{{ now()->toDateString() }}" value="{{ $joinDate }}">
        <div class="form-text">Cannot be a future date.</div>
        @error('joining_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-4 d-flex align-items-end">
        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch"
                   name="is_active" value="1" id="is_active"
                   {{ $activeChecked ? 'checked' : '' }}>
            <label class="form-check-label" for="is_active">Active</label>
        </div>
    </div>
    <div class="col-md-6">
        <label class="form-label" for="joining_department">
            <i class="fas fa-clock-rotate-left text-muted me-1"></i>Joining department
        </label>
        <input type="text" id="joining_department" name="joining_department" maxlength="100"
               class="form-control @error('joining_department') is-invalid @enderror"
               placeholder="e.g. Sales" value="{{ $val('joining_department') }}">
        <div class="form-text">Department at the time of joining — kept as history.</div>
        @error('joining_department')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label class="form-label" for="department">
            <i class="fas fa-sitemap text-muted me-1"></i>Present department
        </label>
        <div class="input-group">
            <input type="text" id="department" name="department" maxlength="100"
                   class="form-control @error('department') is-invalid @enderror"
                   placeholder="e.g. Warehouse" value="{{ $val('department') }}">
            <button type="button" class="btn btn-outline-secondary" id="copyDept"
                    title="Copy the joining department">
                <i class="fas fa-clone me-1"></i> Copy joining
            </button>
        </div>
        <div class="form-text">Where they work today — copy from joining or type a transfer.</div>
        @error('department')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>

{{-- 04 — FAMILY & BANK --}}
<div class="d-flex align-items-center gap-2 mb-1">
    <span class="rc-chip" style="--rc-a:#d97706;--rc-b:#f59e0b;"><i class="fas fa-people-roof"></i></span>
    <div class="flex-grow-1">
        <div class="fw-semibold">Family, bank &amp; reference</div>
        <div class="text-muted small">Next of kin, salary disbursement account and referrer</div>
    </div>
    <span class="badge rounded-pill text-body-tertiary border">04</span>
</div>
<div class="row g-3 mb-4">
    <div class="col-md-6">
        <label class="form-label" for="father_name">
            <i class="fas fa-user text-muted me-1"></i>Father's name
        </label>
        <input type="text" id="father_name" name="father_name" maxlength="100"
               class="form-control @error('father_name') is-invalid @enderror"
               value="{{ $val('father_name') }}">
        @error('father_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label class="form-label" for="mother_name">
            <i class="fas fa-user text-muted me-1"></i>Mother's name
        </label>
        <input type="text" id="mother_name" name="mother_name" maxlength="100"
               class="form-control @error('mother_name') is-invalid @enderror"
               value="{{ $val('mother_name') }}">
        @error('mother_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label class="form-label" for="bank_account">
            <i class="fas fa-building-columns text-muted me-1"></i>Bank account
        </label>
        <div class="input-group">
            <span class="input-group-text"><i class="fas fa-piggy-bank"></i></span>
            <input type="text" id="bank_account" name="bank_account" maxlength="50"
                   class="form-control @error('bank_account') is-invalid @enderror"
                   placeholder="Account number for salary" value="{{ $val('bank_account') }}">
            @error('bank_account')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="form-text">Salary disbursement account number.</div>
        @error('bank_account')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label class="form-label" for="referrer">
            <i class="fas fa-handshake-angle text-muted me-1"></i>Referrer
        </label>
        <input type="text" id="referrer" name="referrer" maxlength="100"
               class="form-control @error('referrer') is-invalid @enderror"
               placeholder="Who referred or recommended them" value="{{ $val('referrer') }}">
        <div class="form-text">Optional — person who referred this employee.</div>
        @error('referrer')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>

{{-- 05 — DOCUMENTS --}}
<div class="d-flex align-items-center gap-2 mb-1">
    <span class="rc-chip" style="--rc-a:#e11d48;--rc-b:#ec4899;"><i class="fas fa-paperclip"></i></span>
    <div class="flex-grow-1">
        <div class="fw-semibold">Documents</div>
        <div class="text-muted small">Photo (public) and ID card (private, role-gated access)</div>
    </div>
    <span class="badge rounded-pill text-body-tertiary border">05</span>
</div>
<div class="row g-4 mb-2">
    <div class="col-md-5">
        <div class="fw-semibold small mb-2"><i class="fas fa-camera text-muted me-1"></i>Photo</div>
        <div class="d-flex align-items-start gap-3 flex-wrap">
            <div id="photoPreview"
                 class="rounded-3 bg-light d-flex align-items-center justify-content-center"
                 style="width:96px;height:96px;object-fit:cover;overflow:hidden;">
                @if ($photoUrl)
                    <img src="{{ $photoUrl }}" alt="Photo" style="width:100%;height:100%;object-fit:cover;">
                @else
                    <i class="fas fa-user fa-2x text-secondary"></i>
                @endif
            </div>
            <div>
                <input type="file" id="photoInput" name="photo" accept="image/jpeg,image/png,image/gif,image/webp" class="d-none">
                <button type="button" class="btn btn-outline-primary btn-sm"
                        onclick="document.getElementById('photoInput').click()">
                    <i class="fas fa-upload me-1"></i> {{ $photoUrl ? 'Replace photo' : 'Choose photo' }}
                </button>
                <button type="button" id="clearPhoto" class="btn btn-outline-secondary btn-sm ms-1" style="display:none;">
                    <i class="fas fa-times me-1"></i> Clear
                </button>
                @if ($photoUrl)
                <div class="form-check mt-2">
                    <input class="form-check-input" type="checkbox" name="remove_photo" id="removePhoto" value="1">
                    <label class="form-check-label small text-danger" for="removePhoto">Remove current photo</label>
                </div>
                @endif
                <div class="small text-muted mt-1">JPG, PNG, GIF, WebP · max 2MB</div>
                @error('photo')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
            </div>
        </div>
    </div>
    <div class="col-md-7">
        <div class="fw-semibold small mb-2">
            <i class="fas fa-id-card text-muted me-1"></i>ID card attachment
            <span class="badge rounded-pill bg-secondary-subtle text-secondary ms-1">
                <i class="fas fa-lock me-1"></i>Private
            </span>
        </div>
        <div id="idCardZone" class="rc-dropzone rounded-3 p-3 text-center">
            <div id="idCardPreview">
                @if ($isEdit && $item->id_card_path)
                    <i class="fas fa-id-card fa-2x text-primary d-block mb-2"></i>
                    <div class="small fw-semibold">ID card on file</div>
                    <a href="{{ route($routePrefix . '.id-card.view', $item) }}" target="_blank" rel="noopener"
                       class="btn btn-sm btn-outline-primary mt-2">
                        <i class="fas fa-eye me-1"></i> View current file
                    </a>
                @else
                    <i class="fas fa-cloud-arrow-up fa-2x text-secondary d-block mb-2"></i>
                    <div class="small fw-semibold text-secondary">Drop file here or click to browse</div>
                    <div class="text-muted small">JPG, PNG, WebP or PDF · max 4MB</div>
                @endif
            </div>
            <input type="file" id="idCardInput" name="id_card"
                   accept="image/jpeg,image/png,image/webp,application/pdf" class="d-none">
            <div id="idCardMeta" class="small text-primary fw-semibold mt-2 d-none"></div>
            <div class="d-flex justify-content-center gap-2 mt-2">
                <button type="button" id="idCardBrowse" class="btn btn-outline-primary btn-sm">
                    <i class="fas fa-upload me-1"></i> {{ ($isEdit && $item->id_card_path) ? 'Replace file' : 'Choose file' }}
                </button>
                <button type="button" id="idCardClear" class="btn btn-outline-secondary btn-sm d-none">
                    <i class="fas fa-times me-1"></i> Clear
                </button>
            </div>
            @if ($isEdit && $item->id_card_path)
            <div class="form-check mt-2">
                <input class="form-check-input" type="checkbox" name="remove_id_card" id="removeIdCard" value="1">
                <label class="form-check-label small text-danger" for="removeIdCard">Remove current ID card</label>
            </div>
            @endif
            @error('id_card')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>
        <div class="small text-muted mt-1">
            <i class="fas fa-shield-halved me-1"></i>
            Stored on the private disk — only admin / manager / HR can open it.
        </div>
    </div>
</div>

@push('scripts')
<style>
    /* Gradient section chips + ID-card dropzone (employee form partial) */
    .rc-chip{width:36px;height:36px;border-radius:12px;display:inline-flex;align-items:center;
             justify-content:center;color:#fff;font-size:.85rem;flex:0 0 auto;
             background:linear-gradient(135deg,var(--rc-a),var(--rc-b));
             box-shadow:0 4px 10px -4px var(--rc-a);}
    .rc-dropzone{border:2px dashed #cbd5e1;background:#f8fafc;cursor:pointer;
                 transition:border-color .15s ease,background .15s ease;}
    .rc-dropzone.rc-drag{border-color:#4f46e5;background:#eef2ff;}
    .rc-dropzone.is-filled{border-color:#a5b4fc;background:#f5f7ff;}
</style>
<script>
$(function () {
    'use strict';

    // --- Select2 ---
    $('.select2').select2({ theme: 'bootstrap-5', width: '100%' });

    function rcEscape(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
        });
    }

    // --- Photo upload preview (create + edit) ---
    var $pInput = $('#photoInput');
    var $pPrev  = $('#photoPreview');
    var $pClear = $('#clearPhoto');
    var $pRemove = $('#removePhoto');
    if ($pInput.length && $pPrev.length) {
        var pOriginal = $pPrev.html();
        $pInput.on('change', function () {
            if (!this.files || !this.files[0]) return;
            var reader = new FileReader();
            var file = this.files[0];
            reader.onload = function (e) {
                $pPrev.html('<img src="' + e.target.result + '" alt="Preview" style="width:100%;height:100%;object-fit:cover;">');
                $pClear.show();
                if ($pRemove.length) $pRemove.prop('checked', false);
                $pPrev.css('opacity', '1');
                // Reflect in the live-preview avatar when present (create page)
                $('#previewAvatar').css({
                    'background-image'    : 'url(' + e.target.result + ')',
                    'background-size'     : 'cover',
                    'background-position' : 'center',
                    'color'               : 'transparent'
                });
            };
            reader.readAsDataURL(file);
        });
        $pClear.on('click', function () {
            $pInput.val('');
            $pPrev.html(pOriginal);
            $pClear.hide();
            $('#previewAvatar').css({ 'background-image': 'none', 'color': '#fff' });
        });
        if ($pRemove.length) {
            $pRemove.on('change', function () {
                $pPrev.css('opacity', this.checked ? '0.4' : '1');
                if (this.checked) $pInput.val('');
            });
        }
    }

    // --- ID card dropzone (create + edit) ---
    var $idZone   = $('#idCardZone');
    var $idInput  = $('#idCardInput');
    var $idPrev   = $('#idCardPreview');
    var $idMeta   = $('#idCardMeta');
    var $idClear  = $('#idCardClear');
    var $idBrowse = $('#idCardBrowse');
    var $idRemove = $('#removeIdCard');
    var idOriginal = $idPrev.html();

    function showIdFile(file) {
        if (!file) return;
        $idZone.addClass('is-filled');
        if (file.type && file.type.indexOf('image/') === 0) {
            var reader = new FileReader();
            reader.onload = function (e) {
                $idPrev.html('<img src="' + e.target.result + '" alt="ID card preview" style="max-width:100%;max-height:170px;object-fit:contain;border-radius:.5rem;">');
            };
            reader.readAsDataURL(file);
        } else {
            $idPrev.html('<div class="py-2"><i class="far fa-file-pdf fa-2x text-danger d-block mb-2"></i>' +
                '<div class="small fw-semibold">' + rcEscape(file.name) + '</div>' +
                '<div class="text-muted small">PDF document selected</div></div>');
        }
        $idMeta.text(file.name + ' · ' + Math.max(1, Math.round(file.size / 1024)) + ' KB').removeClass('d-none');
        $idClear.removeClass('d-none');
        if ($idRemove.length) $idRemove.prop('checked', false);
    }

    function resetIdZone() {
        $idInput.val('');
        $idPrev.html(idOriginal);
        $idMeta.addClass('d-none').text('');
        $idClear.addClass('d-none');
        $idZone.removeClass('is-filled rc-drag');
    }

    $idBrowse.on('click', function (e) { e.stopPropagation(); $idInput.trigger('click'); });
    $idInput.on('change', function () { showIdFile(this.files && this.files[0]); });
    $idClear.on('click', function (e) { e.stopPropagation(); resetIdZone(); });

    // Whole zone opens the file dialog — except real controls inside it.
    $idZone.on('click', function (e) {
        if ($(e.target).closest('a, button, label, input').length) return;
        $idInput.trigger('click');
    });

    // Drag & drop
    ['dragenter', 'dragover'].forEach(function (ev) {
        $idZone.on(ev, function (e) { e.preventDefault(); $idZone.addClass('rc-drag'); });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
        $idZone.on(ev, function (e) { e.preventDefault(); $idZone.removeClass('rc-drag'); });
    });
    $idZone.on('drop', function (e) {
        var dt = e.originalEvent.dataTransfer;
        if (dt && dt.files && dt.files.length) {
            try { $idInput[0].files = dt.files; } catch (err) { /* older browsers: preview only */ }
            showIdFile(dt.files[0]);
        }
    });

    if ($idRemove.length) {
        $idRemove.on('change', function () {
            if (this.checked) {
                $idInput.val('');
                $idPrev.css('opacity', '0.4');
            } else {
                $idPrev.css('opacity', '1');
            }
        });
    }

    // --- Joining department → present department helpers ---
    var $jd = $('#joining_department');
    var $pd = $('#department');
    if ($jd.length && $pd.length) {
        // While typing the joining dept, mirror it into an empty present dept.
        $jd.on('input change', function () {
            if ($pd.val() === '') { $pd.val($jd.val()); }
        });
        // Explicit copy button (also overwrites).
        $('#copyDept').on('click', function () {
            $pd.val($jd.val()).trigger('input');
        });
    }
});
</script>
@endpush
