<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Role menu defaults — one-time setup of DEFAULT sidebar menus per role.
 *
 * Business rule (Phase 20): every role (warehouse_manager, salesman,
 * accountant, dispatcher, ...) gets a default set of menus configured ONCE
 * by the admin. Any user whose employee.role matches automatically sees
 * those menus — no per-user configuration needed. Admins can still grant
 * EXTRA menus per user via the existing user_menu_permissions page.
 *
 * Effective visibility = role defaults (this table) ∪ user-specific rows
 * (user_menu_permissions). It is a UNION: role defaults always apply, and
 * per-user grants can only add more. This means updating a role's defaults
 * here instantly updates EVERY user of that role (after cache refresh) —
 * "one time setup, then all users have the menus at once".
 *
 * The role column stores the EMPLOYEE role (employees.role), matching how
 * User::getRole() resolves roles. admin/superadmin are intentionally not
 * configurable — they bypass menu permissions entirely (see MenuService).
 *
 * Compatibility with the existing role-menu-access config is enforced at
 * save time by RoleMenuDefaultController: a role can only be defaulted to
 * menus its role is allowed to access (prevents 403 dead ends).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_menu_permissions', function (Blueprint $table) {
            $table->id();
            $table->string('role', 30);
            $table->foreignId('menu_id')->constrained('menus')->onDelete('cascade');
            $table->boolean('can_view')->default(false);
            $table->boolean('can_edit')->default(false);
            $table->timestamps();
            $table->unique(['role', 'menu_id']);
            $table->index('role');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_menu_permissions');
    }
};
