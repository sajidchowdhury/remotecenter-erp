<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Broadcast Messages — RETIRED. Clean up any leftovers.
 *
 * The standalone broadcast-message system (its own table + admin page +
 * sidebar menu) was replaced by a much simpler architecture per product
 * decision: the scrolling notice ticker under the top nav now renders the
 * user's ACTIVE NOTIFICATIONS from the existing `notifications` table
 * (Laravel database channel / ERPNotification), and admin free-form
 * notices are sent from the existing Notification Rules page
 * (admin.notifications.sendNotice → NotificationService::sendNotice()).
 * One system, one menu — no parallel messaging module.
 *
 * This migration removes everything the retired system may have left
 * behind. It is FULLY IDEMPOTENT and safe in both worlds:
 *   - Fresh install: the two 2026_12_27 broadcast migrations were deleted
 *     before ever running → nothing to clean, every step is a no-op.
 *   - Deployed server where they already ran: drops the orphan
 *     `broadcast_messages` table and deletes the orphan "Broadcast
 *     Messages" sidebar menu row + its user_menu_permissions rows.
 *
 * (Deleting 000001/000002 from the repo while leaving their rows in the
 * `migrations` table is fine — `php artisan migrate` ignores records
 * whose file no longer exists.)
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Drop the orphan broadcast_messages table (if migration 000001 ran).
        Schema::dropIfExists('broadcast_messages');

        // 2. Delete the orphan "Broadcast Messages" sidebar menu row
        //    (controller='broadcastmessage', action='index') + its
        //    user_menu_permissions rows (if migration 000002 ran).
        $menuIds = DB::table('menus')
            ->where('controller', 'broadcastmessage')
            ->where('action', 'index')
            ->pluck('id');

        if ($menuIds->isNotEmpty()) {
            DB::table('user_menu_permissions')
                ->whereIn('menu_id', $menuIds)
                ->delete();

            DB::table('menus')
                ->where('controller', 'broadcastmessage')
                ->where('action', 'index')
                ->delete();
        }
    }

    public function down(): void
    {
        // Nothing to restore — the whole system was intentionally retired.
    }
};
