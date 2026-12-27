@extends('layouts.admin')

@section('title', $title)

@php
    /** @var array $menuTree */
    /** @var string $role */
    /** @var string $roleLabel */
    /** @var array $roles */
@endphp

@section('content')
<div class="container-fluid py-2">
    <header class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 p-3 rounded-3 text-white"
            style="background: linear-gradient(135deg,#0f766e,#14b8a6);">
        <div>
            <h1 class="h4 mb-1"><i class="fas fa-list-check me-2"></i>Role Menu Defaults</h1>
            <p class="mb-0 small opacity-75">
                One-time setup — pick the default sidebar menus for a role. Every user of
                <strong>{{ $roleLabel }}</strong> sees them automatically; extra menus can still be
                granted per user.
            </p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <span class="badge bg-white bg-opacity-25 text-white fs-6 px-3 py-2">
                <i class="fas fa-user-tag me-1"></i>{{ $roleLabel }}
            </span>
            <span class="badge bg-white bg-opacity-25 text-white px-3 py-2">
                <i class="fas fa-check me-1"></i>{{ $defaultCount }} default menus
            </span>
        </div>
    </header>

    @if(session('success'))
    <div class="alert alert-success alert-dismissible fade show">
        <i class="fas fa-check-circle me-2"></i>{{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    @endif

    @if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show">
        <i class="fas fa-exclamation-circle me-2"></i>{{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    @endif

    {{-- Role conflict errors --}}
    @if($errors->has('role_conflict'))
    <div class="alert alert-danger alert-dismissible fade show">
        <h5 class="alert-heading"><i class="fas fa-exclamation-triangle me-2"></i>{{ $errors->first('role_conflict') }}</h5>
        <ul class="mb-0">
            @foreach($errors->get('role_details') as $detailArray)
                @foreach($detailArray as $detail)
                <li>{{ $detail }}</li>
                @endforeach
            @endforeach
        </ul>
        <hr>
        <p class="mb-0 small">
            <i class="fas fa-lightbulb me-1"></i>
            <strong>Why:</strong> routes are protected by role middleware — defaulting a menu the
            <strong>{{ ucfirst($role) }}</strong> role cannot access would send every one of its users to
            <strong>403 Forbidden</strong>.
        </p>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    @endif

    {{-- Role selector --}}
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body d-flex flex-wrap align-items-center gap-2">
            <span class="text-muted small me-2"><i class="fas fa-users-gear me-1"></i>Configure role:</span>
            @foreach($roles as $roleKey => $roleName)
                <a href="{{ route('admin.role-menu-defaults.index', ['role' => $roleKey]) }}"
                   class="btn btn-sm {{ $roleKey === $role ? 'btn-primary' : 'btn-outline-secondary' }}">
                    {{ $roleName }}
                </a>
            @endforeach
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <p class="text-muted small mb-1">
                <i class="fas fa-circle-info me-1"></i>
                <strong>How it works:</strong> tick the menus <strong>{{ $roleLabel }}</strong> users should see by
                default and save once. All current <em>and future</em> users of this role get the set
                automatically — the per-user page then only adds <em>extra</em> menus on top.
                <strong>View</strong> = menu appears in sidebar. <strong>Edit</strong> = can create/edit records.
            </p>
            <p class="text-muted small mb-0">
                <i class="fas fa-shield-halved me-1 text-warning"></i>
                Menus marked <span class="badge bg-danger-subtle text-danger border border-danger-subtle" style="font-size:0.7em"><i class="fas fa-lock me-1"></i>Not for {{ ucfirst($role) }}</span>
                are blocked by role middleware and cannot be saved as defaults for this role.
            </p>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.role-menu-defaults.update') }}" id="defaultsForm">
        @csrf
        <input type="hidden" name="role" value="{{ $role }}">

        {{-- Quick actions --}}
        <div class="d-flex gap-2 mb-3 flex-wrap">
            <button type="button" class="btn btn-outline-primary btn-sm" id="selectAll">
                <i class="fas fa-check-double me-1"></i> Select All View
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="deselectAll">
                <i class="fas fa-times me-1"></i> Deselect All
            </button>
            <button type="button" class="btn btn-outline-success btn-sm" id="selectCompatible">
                <i class="fas fa-wand-magic-sparkles me-1"></i> Select Role-Compatible Only
            </button>
            <button type="submit" class="btn btn-primary btn-sm ms-auto">
                <i class="fas fa-save me-1"></i> Save Defaults for {{ $roleLabel }}
            </button>
        </div>

        {{-- Menu tree --}}
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <div class="row align-items-center">
                    <div class="col-5"><strong>Menu</strong> <span class="text-muted small">(sub-menus A→Z)</span></div>
                    <div class="col-2 text-center"><strong>View</strong></div>
                    <div class="col-2 text-center"><strong>Edit</strong></div>
                    <div class="col-3"><strong>Controller</strong></div>
                </div>
            </div>
            <div class="card-body p-0">
                @foreach($menuTree as $parent)
                    <div class="border-bottom">
                        {{-- Parent menu --}}
                        <div class="row align-items-center py-2 px-3 bg-light">
                            <div class="col-5">
                                <i class="{{ $parent['icon'] ?? 'fas fa-circle' }} me-2 text-primary"></i>
                                <strong>{{ $parent['menu_label'] }}</strong>
                                @if(!$parent['is_active'])
                                    <span class="badge bg-secondary-subtle text-secondary ms-1">inactive</span>
                                @endif
                                @if(!$parent['role_compatible'])
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle ms-1 role-badge" style="font-size:0.7em" title="This menu requires: {{ implode(', ', array_map('ucfirst', $parent['allowed_roles'] ?? [])) }}">
                                        <i class="fas fa-lock me-1"></i>Not for {{ ucfirst($role) }}
                                    </span>
                                @endif
                            </div>
                            <div class="col-2 text-center">
                                <input type="hidden" name="permissions[{{ $parent['id'] }}][menu_id]" value="{{ $parent['id'] }}">
                                <input type="hidden" name="permissions[{{ $parent['id'] }}][can_view]" value="0">
                                <input class="form-check-input perm-view {{ !$parent['role_compatible'] ? 'role-incompatible' : 'role-compatible' }}" type="checkbox"
                                       name="permissions[{{ $parent['id'] }}][can_view]" value="1"
                                       data-menu-id="{{ $parent['id'] }}"
                                       {{ !$parent['role_compatible'] ? 'data-incompatible="true"' : '' }}
                                       {{ $parent['can_view'] ? 'checked' : '' }}>
                            </div>
                            <div class="col-2 text-center">
                                <input type="hidden" name="permissions[{{ $parent['id'] }}][can_edit]" value="0">
                                <input class="form-check-input perm-edit" type="checkbox"
                                       name="permissions[{{ $parent['id'] }}][can_edit]" value="1"
                                       {{ $parent['can_edit'] ? 'checked' : '' }}>
                            </div>
                            <div class="col-3">
                                <code class="small text-muted">{{ $parent['controller'] ?? '—' }}</code>
                            </div>
                        </div>

                        {{-- Children (alphabetical A→Z) --}}
                        @foreach($parent['children'] as $child)
                        <div class="row align-items-center py-2 px-3 ms-3 border-top {{ !$child['role_compatible'] ? 'bg-danger-subtle bg-opacity-10' : '' }}">
                            <div class="col-5">
                                <i class="{{ $child['icon'] ?? 'fas fa-circle' }} me-2 text-muted"></i>
                                {{ $child['menu_label'] }}
                                @if(!$child['is_active'])
                                    <span class="badge bg-secondary-subtle text-secondary ms-1">inactive</span>
                                @endif
                                @if(!$child['role_compatible'])
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle ms-1 role-badge" style="font-size:0.7em" title="This menu requires: {{ implode(', ', array_map('ucfirst', $child['allowed_roles'] ?? [])) }}">
                                        <i class="fas fa-lock me-1"></i>Not for {{ ucfirst($role) }}
                                    </span>
                                @endif
                            </div>
                            <div class="col-2 text-center">
                                <input type="hidden" name="permissions[{{ $child['id'] }}][menu_id]" value="{{ $child['id'] }}">
                                <input type="hidden" name="permissions[{{ $child['id'] }}][can_view]" value="0">
                                <input class="form-check-input perm-view {{ !$child['role_compatible'] ? 'role-incompatible' : 'role-compatible' }}" type="checkbox"
                                       name="permissions[{{ $child['id'] }}][can_view]" value="1"
                                       data-parent-id="{{ $parent['id'] }}"
                                       {{ !$child['role_compatible'] ? 'data-incompatible="true"' : '' }}
                                       {{ $child['can_view'] ? 'checked' : '' }}>
                            </div>
                            <div class="col-2 text-center">
                                <input type="hidden" name="permissions[{{ $child['id'] }}][can_edit]" value="0">
                                <input class="form-check-input perm-edit" type="checkbox"
                                       name="permissions[{{ $child['id'] }}][can_edit]" value="1"
                                       {{ $child['can_edit'] ? 'checked' : '' }}>
                            </div>
                            <div class="col-3">
                                <code class="small text-muted">{{ $child['controller'] ?? '—' }}{{ $child['action'] ? '::'.$child['action'] : '' }}</code>
                            </div>
                        </div>

                        {{-- Grandchildren (alphabetical A→Z) --}}
                        @foreach($child['children'] as $grandchild)
                        <div class="row align-items-center py-2 px-3 ms-5 border-top {{ !$grandchild['role_compatible'] ? 'bg-danger-subtle bg-opacity-10' : '' }}">
                            <div class="col-5">
                                <i class="{{ $grandchild['icon'] ?? 'fas fa-circle' }} me-2 text-muted small"></i>
                                <span class="small">{{ $grandchild['menu_label'] }}</span>
                                @if(!$grandchild['role_compatible'])
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle ms-1 role-badge" style="font-size:0.65em">
                                        <i class="fas fa-lock me-1"></i>Restricted
                                    </span>
                                @endif
                            </div>
                            <div class="col-2 text-center">
                                <input type="hidden" name="permissions[{{ $grandchild['id'] }}][menu_id]" value="{{ $grandchild['id'] }}">
                                <input type="hidden" name="permissions[{{ $grandchild['id'] }}][can_view]" value="0">
                                <input class="form-check-input perm-view {{ !$grandchild['role_compatible'] ? 'role-incompatible' : 'role-compatible' }}" type="checkbox"
                                       name="permissions[{{ $grandchild['id'] }}][can_view]" value="1"
                                       {{ !$grandchild['role_compatible'] ? 'data-incompatible="true"' : '' }}
                                       {{ $grandchild['can_view'] ? 'checked' : '' }}>
                            </div>
                            <div class="col-2 text-center">
                                <input type="hidden" name="permissions[{{ $grandchild['id'] }}][can_edit]" value="0">
                                <input class="form-check-input perm-edit" type="checkbox"
                                       name="permissions[{{ $grandchild['id'] }}][can_edit]" value="1"
                                       {{ $grandchild['can_edit'] ? 'checked' : '' }}>
                            </div>
                            <div class="col-3">
                                <code class="small text-muted">{{ $grandchild['controller'] ?? '—' }}{{ $grandchild['action'] ? '::'.$grandchild['action'] : '' }}</code>
                            </div>
                        </div>
                        @endforeach
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>

        <div class="d-flex gap-2 mt-3">
            <button type="submit" class="btn btn-primary">
                <i class="fas fa-save me-1"></i> Save Defaults for {{ $roleLabel }}
            </button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
$(function() {
    // Select All View
    $('#selectAll').on('click', function() {
        $('.perm-view').prop('checked', true);
    });

    // Deselect All
    $('#deselectAll').on('click', function() {
        $('.perm-view, .perm-edit').prop('checked', false);
    });

    // Select Role-Compatible Only — skips incompatible menus
    $('#selectCompatible').on('click', function() {
        $('.perm-view, .perm-edit').prop('checked', false);
        $('.perm-view.role-compatible').prop('checked', true);
    });

    // When a parent view is checked, also check all compatible children
    $('.perm-view').on('change', function() {
        if ($(this).data('menu-id')) {
            var parentId = $(this).data('menu-id');
            if ($(this).is(':checked')) {
                $('.perm-view[data-parent-id="' + parentId + '"].role-compatible').prop('checked', true);
            }
        }
    });

    // Warn when checking an incompatible menu (save will be blocked)
    $('.role-incompatible').on('change', function() {
        if ($(this).is(':checked')) {
            var confirmed = confirm(
                'WARNING: This menu is NOT compatible with the ' + '{{ ucfirst($role) }}' + ' role.\n\n' +
                'Even if defaulted here, every user of this role gets 403 Forbidden when they try to access it.\n\n' +
                'The system will BLOCK saving this default.\n\n' +
                'Do you want to proceed anyway?'
            );
            if (!confirmed) {
                $(this).prop('checked', false);
            }
        }
    });

    // Block submit when incompatible defaults are selected
    $('#defaultsForm').on('submit', function(e) {
        var incompatible = $('.role-incompatible.perm-view:checked');
        if (incompatible.length > 0) {
            var menuNames = [];
            incompatible.each(function() {
                var label = $(this).closest('.row').find('strong, span').first().text().trim();
                menuNames.push(label || 'Unknown menu');
            });
            alert(
                'Cannot save: ' + incompatible.length + ' incompatible menu(s) selected:\n\n' +
                menuNames.join('\n') +
                '\n\nThese menus are restricted by role middleware and will be blocked on save.\n' +
                'Please uncheck them and try again.'
            );
            e.preventDefault();
            return false;
        }
    });
});
</script>
@endpush
