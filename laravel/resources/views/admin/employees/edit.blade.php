@extends('layouts.admin')

@php
    /** @var \App\Models\Employee $item */
    /** @var \Illuminate\Support\Collection $branches */
    /** @var array $roles */
    /** @var string $routePrefix */
    $roleLabels = collect($roles)->mapWithKeys(fn ($r, $k) => [$k => $r['label']])->toArray();
@endphp

@section('content')

<div class="container-fluid py-2">

    {{-- ==================== HERO HEADER ==================== --}}
    <header class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 p-3 rounded-3 text-white"
            style="background: linear-gradient(135deg,#4f46e5,#7c3aed);">
        <div>
            <h1 class="h4 mb-1"><i class="fas fa-pen-to-square me-2"></i>Edit employee</h1>
            <p class="mb-1 small opacity-75">Update <strong>{{ $item->name }}</strong>.</p>
            <span class="badge bg-light text-dark">
                @if ($item->is_active)
                    <i class="fas fa-circle-check text-success me-1"></i> Active
                @else
                    <i class="fas fa-circle-xmark text-secondary me-1"></i> Inactive
                @endif
                · {{ $item->employee_code }}
            </span>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route($routePrefix . '.show', $item) }}" class="btn btn-outline-light btn-sm">
                <i class="fas fa-eye me-1"></i> View
            </a>
            <a href="{{ route($routePrefix . '.index') }}" class="btn btn-outline-light btn-sm">
                <i class="fas fa-arrow-left me-1"></i> Back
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
                    <form method="POST" action="{{ route($routePrefix . '.update', $item) }}"
                          enctype="multipart/form-data" id="employeeForm">
                        @csrf
                        @method('PUT')

                        {{-- Shared sectioned fields (same partial as create) --}}
                        @include('admin.employees.partials._fields', [
                            'item'        => $item,
                            'branches'    => $branches,
                            'roles'       => $roles,
                            'routePrefix' => $routePrefix,
                        ])

                        {{-- Footer actions --}}
                        <hr class="my-4">
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary px-4">
                                <i class="fas fa-save me-1"></i> Save changes
                            </button>
                            <a href="{{ route($routePrefix . '.show', $item) }}" class="btn btn-outline-secondary">
                                Cancel
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- ==================== SNAPSHOT ASIDE ==================== --}}
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm sticky-top" style="top:80px;">
                <div class="card-header bg-white border-bottom fw-semibold">
                    <i class="fas fa-camera me-2 text-primary"></i>Snapshot
                </div>
                <div class="card-body text-center">
                    @if ($item->photo)
                        <img src="{{ Illuminate\Support\Facades\Storage::disk('public')->url($item->photo) }}" alt="Photo"
                             class="rounded-circle mb-3" style="width:96px;height:96px;object-fit:cover;">
                    @else
                        <div class="rounded-circle bg-primary text-white d-inline-flex align-items-center justify-content-center mb-3"
                             style="width:96px;height:96px;font-size:2.4rem;font-weight:bold;">
                            {{ strtoupper(substr($item->name ?? '?', 0, 1)) }}
                        </div>
                    @endif
                    <h5 class="mb-1">{{ $item->name }}</h5>
                    <div class="text-muted small mb-1">
                        {{ $roleLabels[$item->role] ?? ucfirst(str_replace('_', ' ', $item->role)) }}
                    </div>
                    <div class="text-muted small mb-3">
                        <i class="fas fa-sitemap me-1"></i>{{ $item->branch?->branch_name ?? '—' }}
                    </div>

                    <div class="text-start mt-3">
                        <div class="d-flex justify-content-between border-bottom py-2">
                            <span class="text-muted small"><i class="fas fa-barcode me-1"></i> Code</span>
                            <strong class="small">{{ $item->employee_code }}</strong>
                        </div>
                        <div class="d-flex justify-content-between border-bottom py-2">
                            <span class="text-muted small"><i class="fas fa-briefcase me-1"></i> Present dept</span>
                            <strong class="small">{{ $item->department ?: '—' }}</strong>
                        </div>
                        <div class="d-flex justify-content-between border-bottom py-2">
                            <span class="text-muted small"><i class="fas fa-calendar-day me-1"></i> Joining date</span>
                            <strong class="small">{{ optional($item->joining_date)->format('M j, Y') ?? '—' }}</strong>
                        </div>
                        <div class="d-flex justify-content-between border-bottom py-2">
                            <span class="text-muted small"><i class="fas fa-wallet me-1"></i> Salary</span>
                            <strong class="small">৳ {{ number_format((float) ($item->salary ?? 0), 2) }}</strong>
                        </div>
                        <div class="d-flex justify-content-between py-2">
                            <span class="text-muted small"><i class="fas fa-user-shield me-1"></i> User account</span>
                            @if ($item->user)
                                <span class="badge bg-success-subtle text-success">
                                    {{ $item->user->is_active ? 'Active' : 'Inactive' }}
                                </span>
                            @else
                                <span class="badge bg-secondary-subtle text-secondary">None</span>
                            @endif
                        </div>
                    </div>

                    <div class="d-grid gap-2 mt-3">
                        <a href="{{ route($routePrefix . '.account', $item) }}" class="btn btn-sm btn-outline-primary">
                            <i class="fas fa-id-card-clip me-1"></i> Account hub
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@endsection
