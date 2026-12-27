<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RoleMenuPermission;
use App\Services\MenuService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Role Menu Defaults — one-time setup of default sidebar menus per role.
 *
 * Phase 20 business rule: a role (e.g. warehouse_manager) gets a DEFAULT
 * menu set configured ONCE here. Every user whose employee.role matches
 * sees those menus automatically — no per-user configuration needed. The
 * existing per-user menu-permissions page can still grant EXTRA menus.
 *
 * Effective visibility (MenuService) = role defaults ∪ user-specific rows.
 * Saving here invalidates the menu cache of every user of the role, so the
 * whole role has the new set "at once".
 *
 * RBAC: admin only (route middleware). Admin/superadmin themselves bypass
 * menu permissions, so they are not configurable roles here.
 *
 * Compatibility: grants are validated against config('role-menu-access')
 * — same policy as UserController::updateMenuPermissions — a role can only
 * be defaulted to menus its role is allowed to access (prevents 403
 * dead-ends caused by role-gated routes).
 */
class RoleMenuDefaultController extends Controller
{
    public function __construct(private MenuService $menuService) {}

    /**
     * Roles that can be configured here (admin/superadmin bypass menus).
     */
    private const CONFIGURABLE_ROLES = [
        'manager',
        'accountant',
        'salesman',
        'warehouse_manager',
        'dispatcher',
        'hr',
        'user',
        'other',
    ];

    // ===================== INDEX =====================

    public function index(Request $request)
    {
        $role = (string) $request->query('role', 'warehouse_manager');
        if (!in_array($role, self::CONFIGURABLE_ROLES, true)) {
            $role = 'warehouse_manager';
        }

        $allMenus       = $this->menuService->getAllMenus();
        $roleDefaults   = $this->menuService->getRolePermissions($role);
        $roleMenuAccess = config('role-menu-access', []);

        $menuTree = $this->buildTreeWithDefaults($allMenus, $roleDefaults, $roleMenuAccess, $role);

        return view('admin.role-menu-defaults.index', [
            'title'          => 'Role menu defaults',
            'menuTree'       => $menuTree,
            'role'           => $role,
            'roleLabel'      => config("roles.{$role}.label", ucfirst($role)),
            'roles'          => RoleMenuPermission::configurableRoles(),
            'defaultCount'   => $roleDefaults->where('can_view', true)->count(),
            'configurable'   => self::CONFIGURABLE_ROLES,
        ]);
    }

    // ===================== UPDATE =====================

    public function update(Request $request)
    {
        $role = (string) $request->input('role', '');
        if (!in_array($role, self::CONFIGURABLE_ROLES, true)) {
            return back()->with('error', 'Unknown or non-configurable role.');
        }

        $validated = $request->validate([
            'permissions'            => 'array',
            'permissions.*.menu_id'  => 'required|integer|exists:menus,id',
            'permissions.*.can_view' => 'boolean',
            'permissions.*.can_edit' => 'boolean',
        ]);

        // ─── Role-Menu Compatibility Check (same policy as per-user page) ───
        // A role can only be defaulted to menus its role is allowed to
        // access — otherwise every user of the role lands on 403s.
        $roleMenuAccess = config('role-menu-access', []);
        $incompatibleMenus = [];

        $menuIds     = collect($validated['permissions'] ?? [])->pluck('menu_id')->toArray();
        $menuDetails = DB::table('menus')->whereIn('id', $menuIds)->pluck('controller', 'id');

        foreach ($validated['permissions'] ?? [] as $perm) {
            if (empty($perm['can_view'])) {
                continue; // only granting needs the check
            }

            $menuId     = (int) $perm['menu_id'];
            $controller = strtolower($menuDetails[$menuId] ?? '');

            if (!isset($roleMenuAccess[$controller])) {
                continue; // open to all roles
            }

            if (!in_array($role, $roleMenuAccess[$controller], true)) {
                $menuLabel = DB::table('menus')->where('id', $menuId)->value('menu_label');
                $incompatibleMenus[] = [
                    'menu_label'    => $menuLabel,
                    'allowed_roles' => $roleMenuAccess[$controller],
                ];
            }
        }

        if (!empty($incompatibleMenus)) {
            $errorMessages = [];
            foreach ($incompatibleMenus as $im) {
                $roleList = implode(', ', array_map('ucfirst', $im['allowed_roles']));
                $errorMessages[] = "\"{$im['menu_label']}\" is only for {$roleList} — not for " . ucfirst($role);
            }

            return back()->withInput()->withErrors([
                'role_conflict' => 'Cannot set these defaults due to role incompatibility:',
                'role_details'  => $errorMessages,
            ]);
        }

        // ─── Save ───
        DB::transaction(function () use ($validated, $role) {
            $submittedMenuIds = collect($validated['permissions'] ?? [])->pluck('menu_id')->toArray();

            // Defaults no longer selected are removed (row per role+menu).
            DB::table('role_menu_permissions')
                ->where('role', $role)
                ->when(!empty($submittedMenuIds), fn ($q) => $q->whereNotIn('menu_id', $submittedMenuIds))
                ->delete();

            foreach ($validated['permissions'] ?? [] as $perm) {
                $this->menuService->setRolePermission(
                    $role,
                    (int) $perm['menu_id'],
                    !empty($perm['can_view']),
                    !empty($perm['can_edit'])
                );
            }
        });

        // Every user of this role immediately sees the new default set.
        $this->menuService->invalidateRoleMenuCaches($role);

        $userCount = DB::table('users')
            ->join('employees', 'employees.id', '=', 'users.employee_id')
            ->where('employees.role', $role)
            ->whereNull('users.deleted_at')
            ->count();

        return redirect()->route('admin.role-menu-defaults.index', ['role' => $role])
            ->with('success', "Default menus for " . ucfirst($role) . " saved — {$userCount} user(s) of this role updated automatically.");
    }

    // ===================== TREE BUILDER =====================

    /**
     * Menu tree with the role's default state attached (same shape as the
     * per-user permission tree in UserController). Sub-menus are sorted
     * alphabetically A→Z (natural, case-insensitive); top level keeps
     * menus.sort_order.
     */
    private function buildTreeWithDefaults($allMenus, $roleDefaults, array $roleMenuAccess, string $role): array
    {
        $byParent = [];
        foreach ($allMenus as $menu) {
            $byParent[$menu->parent_id ?? 0][] = $menu;
        }

        // Alphabetical A→Z for every sub-level (matches the sidebar).
        foreach ($byParent as $pid => $group) {
            if ($pid != 0 && count($group) > 1) {
                usort($group, fn ($a, $b) => strnatcasecmp($a->menu_label ?? '', $b->menu_label ?? ''));
                $byParent[$pid] = $group;
            }
        }

        $buildLevel = function ($parentId) use (&$buildLevel, $byParent, $roleDefaults, $roleMenuAccess, $role) {
            $items = [];
            foreach (($byParent[$parentId] ?? []) as $menu) {
                $perm       = $roleDefaults[$menu->id] ?? null;
                $controller = strtolower($menu->controller ?? '');

                $roleCompatible = true;
                $allowedRoles   = null;
                if (isset($roleMenuAccess[$controller])) {
                    $allowedRoles   = $roleMenuAccess[$controller];
                    $roleCompatible = in_array($role, $allowedRoles, true);
                }

                $items[] = [
                    'id'              => $menu->id,
                    'menu_label'      => $menu->menu_label,
                    'controller'      => $menu->controller,
                    'action'          => $menu->action,
                    'icon'            => $menu->icon,
                    'is_active'       => $menu->is_active,
                    'can_view'        => $perm ? $perm->can_view : false,
                    'can_edit'        => $perm ? $perm->can_edit : false,
                    'role_compatible' => $roleCompatible,
                    'allowed_roles'   => $allowedRoles,
                    'children'        => $buildLevel($menu->id),
                ];
            }
            return $items;
        };

        return $buildLevel(0);
    }
}
