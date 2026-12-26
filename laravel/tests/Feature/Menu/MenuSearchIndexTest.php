<?php

namespace Tests\Feature\Menu;

use App\Models\Menu;
use App\Models\User;
use App\Models\UserMenuPermission;
use App\Services\MenuService;
use Illuminate\Support\Facades\Cache;
use Tests\Helpers\BuildsRoleUsers;
use Tests\TestCase;

/**
 * Sidebar menu search index tests — MenuService::getFlatMenuIndex().
 *
 * The sidebar search box lets a user filter their whole menu tree at once.
 * Its index MUST mirror the sidebar's visibility exactly, or search would
 * become a navigation bypass into menus the user cannot open. These tests
 * pin that contract:
 *
 *   - Admin/superadmin: full index of every active menu (bypass, same as sidebar).
 *   - Non-admin: only menus the user has can_view=1 permission for.
 *   - A permitted deep menu whose ANCESTORS are not permitted is dropped —
 *     the sidebar can't render it (orphan), so search must not offer it.
 *   - Groups carry the submenu selector chain so the UI can reveal them.
 */
class MenuSearchIndexTest extends TestCase
{
    use BuildsRoleUsers;

    protected function setUp(): void
    {
        parent::setUp();

        // The per-user menu tree is cached for 5 minutes; tests create fresh
        // users every run, but flush anyway so a rolled-back user id can never
        // resurrect a stale tree.
        Cache::flush();
    }

    /**
     * Build the menu fixture used across tests:
     *
     *   Inventory (top-level, group)
     *   ├── Warehouse Transfer (leaf)
     *   └── Stock (group)
     *       └── Stock Take (leaf)
     *
     * @return array{inventory: Menu, transfer: Menu, stock: Menu, take: Menu}
     */
    private function makeMenuFixture(): array
    {
        $inventory = Menu::create([
            'menu_label' => 'Inventory',
            'controller' => 'inventory', // unmapped controller → url '#'
            'icon'       => 'fas fa-boxes-stacked',
            'parent_id'  => 0,
            'sort_order' => 1,
            'is_active'  => true,
        ]);

        $transfer = Menu::create([
            'menu_label' => 'Warehouse Transfer',
            'controller' => 'warehousetransfer',
            'action'     => 'index',
            'icon'       => 'fas fa-truck-ramp-box',
            'parent_id'  => $inventory->id,
            'sort_order' => 1,
            'is_active'  => true,
        ]);

        $stock = Menu::create([
            'menu_label' => 'Stock',
            'controller' => 'stock',
            'icon'       => 'fas fa-cubes',
            'parent_id'  => $inventory->id,
            'sort_order' => 2,
            'is_active'  => true,
        ]);

        $take = Menu::create([
            'menu_label' => 'Stock Take',
            'controller' => 'stocktake',
            'action'     => 'index',
            'icon'       => 'fas fa-clipboard-check',
            'parent_id'  => $stock->id,
            'sort_order' => 1,
            'is_active'  => true,
        ]);

        return compact('inventory', 'transfer', 'stock', 'take');
    }

    private function grant(User $user, Menu $menu, bool $canView = true): void
    {
        UserMenuPermission::create([
            'user_id'  => $user->id,
            'menu_id'  => $menu->id,
            'can_view' => $canView,
            'can_edit' => false,
        ]);
    }

    // ====================================================================
    // Admin bypass — sees every active menu, same as the sidebar
    // ====================================================================

    public function test_admin_index_contains_whole_tree_in_sidebar_order(): void
    {
        $f = $this->makeMenuFixture();
        $admin = $this->makeRoleUser('admin');

        $index = app(MenuService::class)->getFlatMenuIndex($admin);
        // ReportsCatalog reports are appended after menu entries; these tests
        // pin the MENU half, so filter catalog entries out first.
        $menuOnly = array_values(array_filter($index, fn ($e) => ($e['source'] ?? 'menu') === 'menu'));

        $this->assertCount(4, $menuOnly);
        $this->assertSame(
            ['Inventory', 'Warehouse Transfer', 'Stock', 'Stock Take'],
            array_column($menuOnly, 'name')
        );

        // Top-level group: opens via #menu-{id}, breadcrumb empty.
        $inventory = $menuOnly[0];
        $this->assertTrue($inventory['group']);
        $this->assertSame(['#menu-' . $f['inventory']->id], $inventory['chain']);
        $this->assertSame([], $inventory['path']);
        $this->assertSame(1, $inventory['level']);

        // Leaf under Inventory: navigable, breadcrumb shows its section.
        $transfer = $menuOnly[1];
        $this->assertFalse($transfer['group']);
        $this->assertSame(['Inventory'], $transfer['path']);
        $this->assertSame(2, $transfer['level']);

        // Nested group: chain carries the FULL ancestor path (#menu-{grandparent}
        // + #submenu-{own}) so the UI can open nested submenus in one click.
        $stock = $menuOnly[2];
        $this->assertTrue($stock['group']);
        $this->assertSame(
            ['#menu-' . $f['inventory']->id, '#submenu-' . $f['stock']->id],
            $stock['chain']
        );
        $this->assertSame(['Inventory'], $stock['path']);

        // Grandchild leaf: two-level breadcrumb.
        $take = $menuOnly[3];
        $this->assertFalse($take['group']);
        $this->assertSame(['Inventory', 'Stock'], $take['path']);
        $this->assertSame(3, $take['level']);
    }

    public function test_inactive_menus_are_excluded_for_admin(): void
    {
        $f = $this->makeMenuFixture();
        $f['transfer']->update(['is_active' => false]);
        $admin = $this->makeRoleUser('admin');

        $index = app(MenuService::class)->getFlatMenuIndex($admin);
        $menuOnly = array_values(array_filter($index, fn ($e) => ($e['source'] ?? 'menu') === 'menu'));

        $this->assertSame(
            ['Inventory', 'Stock', 'Stock Take'],
            array_column($menuOnly, 'name')
        );
    }

    // ====================================================================
    // Non-admin — only can_view-permitted menus, chained to their ancestors
    // ====================================================================

    public function test_non_admin_only_sees_permitted_branches(): void
    {
        $f = $this->makeMenuFixture();
        $user = $this->makeRoleUser('salesman');

        // Granted the Inventory → Stock → Stock Take chain, but NOT
        // Warehouse Transfer — search must match the sidebar exactly.
        $this->grant($user, $f['inventory']);
        $this->grant($user, $f['stock']);
        $this->grant($user, $f['take']);

        $index = app(MenuService::class)->getFlatMenuIndex($user);
        $menuOnly = array_values(array_filter($index, fn ($e) => ($e['source'] ?? 'menu') === 'menu'));

        $this->assertSame(
            ['Inventory', 'Stock', 'Stock Take'],
            array_column($menuOnly, 'name')
        );
        $this->assertNotContains('Warehouse Transfer', array_column($menuOnly, 'name'));
    }

    public function test_non_admin_cannot_see_menu_with_can_view_false(): void
    {
        $f = $this->makeMenuFixture();
        $user = $this->makeRoleUser('salesman');

        // Permission row exists but can_view=0 → invisible (same as sidebar).
        $this->grant($user, $f['inventory']);
        $this->grant($user, $f['transfer'], false);

        $index = app(MenuService::class)->getFlatMenuIndex($user);
        $menuOnly = array_values(array_filter($index, fn ($e) => ($e['source'] ?? 'menu') === 'menu'));

        $this->assertSame(['Inventory'], array_column($menuOnly, 'name'));
    }

    /**
     * Orphan guard: the sidebar cannot render a permitted deep menu whose
     * ancestors lack permission (buildTree only walks from permitted roots),
     * so the search index must drop it too. This is what prevents search
     * from becoming a permission bypass.
     */
    public function test_permitted_deep_menu_without_ancestors_is_dropped(): void
    {
        $f = $this->makeMenuFixture();
        $user = $this->makeRoleUser('salesman');

        $this->grant($user, $f['take']); // grandchild only — no chain to a root

        $index = app(MenuService::class)->getFlatMenuIndex($user);
        $menuOnly = array_values(array_filter($index, fn ($e) => ($e['source'] ?? 'menu') === 'menu'));

        $this->assertSame([], $menuOnly);
    }

    public function test_user_without_any_permissions_gets_empty_menu_index(): void
    {
        $this->makeMenuFixture();
        $salesman = $this->makeRoleUser('salesman');

        $index = app(MenuService::class)->getFlatMenuIndex($salesman);
        $menuOnly = array_values(array_filter($index, fn ($e) => ($e['source'] ?? 'menu') === 'menu'));

        $this->assertSame([], $menuOnly);
    }

    // ====================================================================
    // ReportsCatalog — the /admin/reports hub surfaced in sidebar search,
    // each entry gated exactly like its route middleware
    // ====================================================================

    public function test_accountant_gets_role_permitted_catalog_reports(): void
    {
        $accountant = $this->makeRoleUser('accountant');

        $index = app(MenuService::class)->getFlatMenuIndex($accountant);
        $names = array_column($index, 'name');

        $this->assertContains('Trial Balance', $names);
        $this->assertContains('Profit & Loss', $names);
        $this->assertContains('Reconciliation Hub', $names); // auth-only route

        $trial = $index[array_search('Trial Balance', $names)];
        $this->assertSame('catalog', $trial['source']);
        $this->assertSame(['Reports', 'Finance & Control'], $trial['path']);
        $this->assertFalse($trial['group']);
        $this->assertSame([], $trial['chain']);

        $report = \App\Helpers\ReportsCatalog::get('trial_balance');
        $this->assertSame(
            route($report['route'], \App\Helpers\ReportsCatalog::buildRunParams($report, 'mtd')),
            $trial['url']
        );
    }

    public function test_salesman_only_gets_auth_only_catalog_reports(): void
    {
        $this->makeMenuFixture();
        $salesman = $this->makeRoleUser('salesman');

        $index = app(MenuService::class)->getFlatMenuIndex($salesman);

        // No menu permissions + no reports role → only auth-only catalog
        // routes may appear (Reconciliation Hub).
        $this->assertSame(['Reconciliation Hub'], array_column($index, 'name'));
    }

    public function test_warehouse_manager_gets_stock_reports_not_financial(): void
    {
        $wm = $this->makeRoleUser('warehouse_manager');

        $names = array_column(app(MenuService::class)->getFlatMenuIndex($wm), 'name');

        $this->assertContains('Warehouse Transfer Summary', $names);
        $this->assertContains('ABC Classification', $names);
        $this->assertNotContains('Trial Balance', $names);            // role:accountant,manager,admin
        $this->assertNotContains('Purchase Audit Checklist', $names); // role:admin,manager,accountant
    }

    public function test_branch_demand_report_follows_menu_permission(): void
    {
        $wm = $this->makeRoleUser('warehouse_manager');

        // Without the branchdemand menu permission → not offered
        // (mirrors menu.permission:branchdemand on the route).
        $names = array_column(app(MenuService::class)->getFlatMenuIndex($wm), 'name');
        $this->assertNotContains('Branch Demand & Approval Report', $names);

        // Grant can_view on the branchdemand menu → now offered.
        $menu = Menu::create([
            'menu_label' => 'Branch Demand',
            'controller' => 'branchdemand',
            'icon'       => 'fas fa-share-nodes',
            'parent_id'  => 0,
            'sort_order' => 9,
            'is_active'  => true,
        ]);
        $this->grant($wm, $menu);
        Cache::flush();

        $names = array_column(app(MenuService::class)->getFlatMenuIndex($wm), 'name');
        $this->assertContains('Branch Demand & Approval Report', $names);
    }
}
