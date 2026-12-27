@extends('layouts.admin')

@php
    /** @var \Illuminate\Support\Collection $branches */
    /** @var array $roles */
    /** @var string $routePrefix */
    // Suggested next employee code (placeholder in the form; auto-generated on save if blank)
    $lastEmp = \App\Models\Employee::withTrashed()
        ->where('employee_code', 'LIKE', 'EMP-%')
        ->orderByRaw("LENGTH(employee_code) DESC")
        ->orderBy('employee_code', 'desc')
        ->first();
    $nextNum = 1;
    if ($lastEmp && preg_match('/^EMP-(\d+)$/', $lastEmp->employee_code, $m)) {
        $nextNum = ((int) $m[1]) + 1;
    }
    $suggestedCode = 'EMP-' . str_pad((string) $nextNum, 6, '0', STR_PAD_LEFT);
@endphp

@section('content')

<div class="container-fluid py-2">

    {{-- ==================== HERO HEADER ==================== --}}
    <header class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 p-3 rounded-3 text-white"
            style="background: linear-gradient(135deg,#4f46e5,#7c3aed);">
        <div>
            <h1 class="h4 mb-1"><i class="fas fa-user-plus me-2"></i>New employee</h1>
            <p class="mb-0 small opacity-75">Identity, joining record, family &amp; bank, documents — five guided sections.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route($routePrefix . '.index') }}" class="btn btn-outline-light btn-sm">
                <i class="fas fa-arrow-left me-1"></i> Back to directory
            </a>
        </div>
    </header>

    <div class="row g-3">
        {{-- ==================== FORM PANEL ==================== --}}
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white border-bottom fw-semibold">
                    <i class="fas fa-user me-2 text-primary"></i>Employee details
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route($routePrefix . '.store') }}"
                          enctype="multipart/form-data" id="employeeForm">
                        @csrf

                        {{-- Shared sectioned fields (also used by the edit form) --}}
                        @include('admin.employees.partials._fields', [
                            'item'          => null,
                            'branches'      => $branches,
                            'roles'         => $roles,
                            'routePrefix'   => $routePrefix,
                            'suggestedCode' => $suggestedCode,
                        ])

                        {{-- Footer actions --}}
                        <hr class="my-4">
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary px-4">
                                <i class="fas fa-check me-1"></i> Create employee
                            </button>
                            <a href="{{ route($routePrefix . '.index') }}" class="btn btn-outline-secondary">
                                Cancel
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- ==================== LIVE PREVIEW ASIDE ==================== --}}
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm sticky-top" style="top:80px;">
                <div class="card-header bg-white border-bottom fw-semibold">
                    <i class="fas fa-eye me-2 text-primary"></i>Live preview
                </div>
                <div class="card-body text-center">
                    <div id="previewAvatar"
                         class="rounded-circle bg-primary text-white d-inline-flex align-items-center justify-content-center mb-3"
                         style="width:96px;height:96px;font-size:2.4rem;font-weight:bold;">
                        ?
                    </div>
                    <h5 id="previewName" class="mb-1">Full name</h5>
                    <div id="previewRole" class="text-muted small mb-1">Role</div>
                    <div id="previewBranch" class="text-muted small mb-1">
                        <i class="fas fa-sitemap me-1"></i>Branch
                    </div>
                    <div id="previewDept" class="text-muted small mb-3">
                        <i class="fas fa-briefcase me-1"></i>Department
                    </div>
                    <div class="d-flex justify-content-center gap-2 flex-wrap">
                        <span id="previewCode" class="badge bg-light text-dark border">EMP-NNNNNN</span>
                        <span id="previewStatus" class="badge bg-success">Active</span>
                        <span id="previewJoining" class="badge bg-info-subtle text-info-emphasis border-info-subtle">
                            <i class="fas fa-calendar-day me-1"></i>Joining
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
$(function () {
    // --- Live preview (aside card). The form fields live in the shared
    // partial (resources/views/admin/employees/partials/_fields.blade.php)
    // — this script only feeds the aside card, so every hook is guarded. ---
    var $name   = $('#name');
    var $role   = $('#role');
    var $branch = $('#branch_id');
    var $code   = $('#employee_code');
    var $active = $('#is_active');
    var $dept   = $('#department');
    var $jdate  = $('#joining_date');

    function updPreview() {
        var n = ($name.val() || '').trim();
        $('#previewName').text(n || 'Full name');
        $('#previewAvatar').text(n ? n.charAt(0).toUpperCase() : '?');
        var roleTxt = $role.find('option:selected').text().trim();
        $('#previewRole').text(roleTxt && roleTxt !== 'Select role' ? roleTxt : 'Role');
        var branchTxt = $branch.find('option:selected').text().trim();
        $('#previewBranch').html('<i class="fas fa-sitemap me-1"></i>' + (branchTxt && branchTxt !== 'Select branch' ? branchTxt : 'Branch'));
        // Present department (mirrors the joining dept while it is empty)
        var d = ($dept.val() || '').trim();
        $('#previewDept').html('<i class="fas fa-briefcase me-1"></i>' + (d || 'Department'));
        // Joining date chip
        var j = $jdate.val();
        var jTxt = '<i class="fas fa-calendar-day me-1"></i>Joining';
        if (j) {
            var parts = j.split('-');
            if (parts.length === 3) {
                jTxt = '<i class="fas fa-calendar-day me-1"></i>Joined ' + parts[2] + '/' + parts[1] + '/' + parts[0];
            }
        }
        $('#previewJoining').html(jTxt);
        $('#previewCode').text($code.val() || 'EMP-NNNNNN');
        $('#previewStatus')
            .toggleClass('bg-success', $active.is(':checked'))
            .toggleClass('bg-secondary', !$active.is(':checked'))
            .text($active.is(':checked') ? 'Active' : 'Inactive');
    }

    $name.add($code).on('input', updPreview);
    $role.add($branch).on('change', updPreview);
    $active.on('change', updPreview);
    $dept.on('input', updPreview);
    $jdate.on('change', updPreview);
    updPreview();
});
</script>
@endpush
@endsection
