<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Broadcast Messages — add the admin sidebar menu entry.
 *
 * Adds a single "Broadcast Messages" menu under the existing
 * "Administration" parent (menu id=2 in basic_data_snapshot.sql), using
 * exactly the same pattern as 2026_09_06_000001_add_notification_rules_menu.php:
 *
 *   Administration
 *     ├── ... (existing items)
 *     ├── Notification Rules   (controller='notification', action='rules')
 *     └── Broadcast Messages   (controller='broadcastmessage', action='index')
 *                               → /admin/broadcast-messages
 *
 * Route resolution: MenuService::resolveMenuUrl() routeMap is extended (in
 * a separate code edit) to map controller='broadcastmessage' → the
 * admin.broadcast-messages.index named route.
 *
 * Permissions: superadmin (E0001) gets full can_view + can_edit. The
 * route itself is additionally gated by role:admin middleware
 * (EnsureRole lets superadmin through on every route). Menu permission
 * rows are the menu-visibility gate, separate from the route middleware.
 *
 * Idempotent: uses updateOrInsert on (controller, action) so re-running
 * is safe.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Find the Administration parent menu (same parent the
        //    Notification Rules menu uses — menu id=2 in basic_data_snapshot.sql).
        $adminMenu = DB::table('menus')
            ->where('menu_label', 'Administration')
            ->whereNull('controller')
            ->where('parent_id', 0)
            ->first();

        if (!$adminMenu) {
            echo "  ! Administration parent menu not found — skipping.\n";
            return;
        }

        $adminParentId = $adminMenu->id;

        // 2. Insert the "Broadcast Messages" menu (controller='broadcastmessage',
        //    action='index'). sort_order=97 — right after Notification Rules (96).
        DB::table('menus')->updateOrInsert(
            ['controller' => 'broadcastmessage', 'action' => 'index'],
            [
                'menu_label' => 'Broadcast Messages',
                'parent_id'  => $adminParentId,
                'icon'       => 'fas fa-bullhorn',
                'sort_order' => 97,
                'is_active'  => true,
                'updated_at' => now(),
            ]
        );

        // 3. Grant superadmin (E0001) full can_view + can_edit — mirrors
        //    the notification-rules menu migration.
        $this->grantSuperAdminPermissions();
    }

    /**
     * Grant the superadmin user full permissions for the new menu.
     * Mirrors 2026_09_06_000001_add_notification_rules_menu.php.
     */
    private function grantSuperAdminPermissions(): void
    {
        $superAdminEmp = DB::table('employees')
            ->where('role', 'superadmin')
            ->first();

        if (!$superAdminEmp) {
            $superAdminEmp = DB::table('employees')
                ->where('employee_code', 'E0001')
                ->first();
        }

        if (!$superAdminEmp) {
            return;
        }

        $user = DB::table('users')
            ->where('employee_id', $superAdminEmp->id)
            ->first();

        if (!$user) {
            return;
        }

        $menu = DB::table('menus')
            ->where('controller', 'broadcastmessage')
            ->where('action', 'index')
            ->first();

        if (!$menu) {
            return;
        }

        $pdo = DB::connection()->getPdo();

        $pdo->exec("
            INSERT INTO user_menu_permissions (user_id, menu_id, can_view, can_edit, created_at, updated_at)
            VALUES ({$user->id}, {$menu->id}, TRUE, TRUE, NOW(), NOW())
            ON CONFLICT (user_id, menu_id) DO UPDATE
            SET can_view   = TRUE,
                can_edit   = TRUE,
                updated_at = NOW()
        ");
    }

    public function down(): void
    {
        $menuIds = DB::table('menus')
            ->where('controller', 'broadcastmessage')
            ->where('action', 'index')
            ->pluck('id')
            ->toArray();

        if (!empty($menuIds)) {
            DB::table('user_menu_permissions')
                ->whereIn('menu_id', $menuIds)
                ->delete();
        }

        DB::table('menus')
            ->where('controller', 'broadcastmessage')
            ->where('action', 'index')
            ->delete();
    }
};
