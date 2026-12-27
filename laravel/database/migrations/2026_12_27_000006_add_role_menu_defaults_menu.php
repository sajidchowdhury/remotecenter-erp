<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phase 20 — Add the "Role Menu Defaults" sidebar menu (Administration).
 *
 * Admin UI for the role menu defaults feature (2026_12_27_000005): a
 * ONE-TIME setup where the admin defines the DEFAULT sidebar menu set per
 * role (warehouse_manager, salesman, accountant, ...). Every user of that
 * role automatically sees those menus — union with any per-user extras
 * granted on the existing menu-permissions page. Changing a role's
 * defaults updates every user of the role at once.
 *
 * Adds a single "Role Menu Defaults" menu under the existing
 * "Administration" parent (same parent the Notification Rules menu uses):
 *
 *   Administration
 *     ├── ... (branches, warehouses, products, ..., Notification Rules)
 *     └── Role Menu Defaults   (controller='rolemenudefault', action='index')
 *                               → /admin/role-menu-defaults
 *
 * Route resolution: MenuService::resolveMenuUrl() routeMap maps
 * controller='rolemenudefault' → admin.role-menu-defaults.index. Route
 * middleware is role:admin; the controller is also locked to ['admin'] in
 * config/role-menu-access.php so it can never be granted to other roles.
 * Admins/superadmins bypass menu permissions, so the menu is visible to
 * them automatically — no permission rows needed.
 *
 * Idempotent: uses updateOrInsert on (controller, action).
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Find the Administration parent menu.
        $adminMenu = DB::table('menus')
            ->where('menu_label', 'Administration')
            ->whereNull('controller')
            ->where('parent_id', 0)
            ->first();

        if (!$adminMenu) {
            echo "  ! Administration parent menu not found — skipping menu row.\n";
            return;
        }

        // 2. Insert the menu row (sort_order=97 — after Notification Rules).
        DB::table('menus')->updateOrInsert(
            ['controller' => 'rolemenudefault', 'action' => 'index'],
            [
                'menu_label' => 'Role Menu Defaults',
                'parent_id'  => $adminMenu->id,
                'icon'       => 'fas fa-list-check',
                'sort_order' => 97,
                'is_active'  => true,
                'updated_at' => now(),
            ]
        );
    }

    public function down(): void
    {
        DB::table('menus')
            ->where('controller', 'rolemenudefault')
            ->delete();
    }
};
