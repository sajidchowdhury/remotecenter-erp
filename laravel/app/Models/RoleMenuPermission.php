<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * RoleMenuPermission — DEFAULT sidebar menus per employee role.
 *
 * Phase 20: one-time admin setup. Every user whose employee.role matches
 * the `role` column automatically sees these menus (union with their own
 * user_menu_permissions rows). See MenuService for the union logic and
 * RoleMenuDefaultController for the setup UI.
 *
 * @property int $id
 * @property string $role    employee role (employees.role), e.g. warehouse_manager
 * @property int $menu_id
 * @property bool $can_view
 * @property bool $can_edit
 */
class RoleMenuPermission extends Model
{
    protected $table = 'role_menu_permissions';

    protected $fillable = ['role', 'menu_id', 'can_view', 'can_edit'];

    protected $casts = [
        'menu_id'  => 'integer',
        'can_view' => 'boolean',
        'can_edit' => 'boolean',
    ];

    public function menu()
    {
        return $this->belongsTo(Menu::class, 'menu_id');
    }

    /**
     * Roles that are configurable — admin/superadmin bypass menu
     * permissions entirely, so they have no defaults page.
     */
    public static function configurableRoles(): array
    {
        $roles = config('roles');

        return collect($roles)
            ->filter(fn ($meta, $key) => !in_array($key, ['superadmin', 'admin'], true))
            ->mapWithKeys(fn ($meta, $key) => [$key => $meta['label'] ?? $key])
            ->toArray();
    }
}
