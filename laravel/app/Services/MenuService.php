<?php

namespace App\Services;

use App\Helpers\ReportsCatalog;
use App\Models\Menu;
use App\Models\RoleMenuPermission;
use App\Models\User;
use App\Models\UserMenuPermission;
use Illuminate\Support\Facades\Cache;

/**
 * Menu Service — DB-driven navigation menu with per-user permissions.
 *
 * Mirrors legacy MenuModel::getUserMenus() + MenuAccess.
 *
 * Builds a hierarchical menu tree filtered by:
 *   - Menu is active
 *   - User has can_view=1 permission for the menu (user_menu_permissions)
 *     OR their EMPLOYEE ROLE has a default can_view=1 for the menu
 *     (role_menu_permissions — Phase 20: admin configures a default menu
 *     set per role ONCE; every user of that role sees it automatically,
 *     union with their own extra grants)
 *   - Admin/superadmin bypass: see all active menus (no permission check)
 *
 * Sub-menu ordering: children + grandchildren are sorted alphabetically
 * (A→Z, natural, case-insensitive) so large menus stay easy to scan;
 * top-level order remains driven by menus.sort_order.
 *
 * Cache: per-user menu tree is cached for 5 minutes (invalidated on
 * permission change or menu update; role-default changes invalidate every
 * user of that role — see invalidateRoleMenuCaches()).
 */
class MenuService
{
    private const CACHE_TTL = 300; // 5 minutes
    private const CACHE_PREFIX = 'menu_tree:';

    /**
     * Get the hierarchical menu tree for a user.
     *
     * @param User $user
     * @return array Hierarchical menu tree (top-level → children → grandchildren)
     */
    public function getUserMenuTree(User $user): array
    {
        $cacheKey = self::CACHE_PREFIX . $user->id;

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($user) {
            return $this->buildMenuTree($user);
        });
    }

    /**
     * Get a flat, permission-filtered menu index for the sidebar search.
     *
     * Flattens getUserMenuTree() (already filtered by: menu is active +
     * user's can_view permissions, admin bypass) into a list of entries the
     * sidebar search component can client-side filter. Because it reuses the
     * exact same tree the sidebar renders, a user can only ever search — and
     * therefore only ever navigate to — menus they are permitted to see.
     *
     * ReportsCatalog reports (the /admin/reports hub, NOT rows in the menus
     * table) are appended afterwards, each gated exactly like its route —
     * see reportCatalogIndex() / canUserAccessReportRoute().
     *
     * Each entry:
     *   id        menu id (0 for synthetic UI entries)
     *   name      menu_label
     *   url       resolved route ('#' when unmapped)
     *   icon      font-awesome class
     *   path      ancestor labels, e.g. ['Reports', 'Sales'] — shown as breadcrumb
     *   level     1 = top-level, 2 = child, 3 = grandchild
     *   group     true when the entry has children (opens its submenu instead of navigating)
     *   chain     submenu selectors to open when revealing this entry's group
     *             (e.g. ['#menu-5', '#submenu-12']) — matches the sidebar's
     *             menu-{id} / submenu-{id} container ids
     *   source    'menu' = menus-table entry, 'catalog' = ReportsCatalog report
     *
     * @param User $user
     * @return array
     */
    public function getFlatMenuIndex(User $user): array
    {
        $flat = [];
        $urls = [];

        $walk = function (array $items, array $path, array $chain, int $level) use (&$flat, &$urls, &$walk): void {
            foreach ($items as $item) {
                $hasChildren = !empty($item['children']);
                $ownChain = $chain;

                if ($hasChildren) {
                    // Mirror the sidebar markup: level-1 parents open `#menu-{id}`,
                    // deeper parents open `#submenu-{id}`.
                    $ownChain[] = ($level === 1 ? '#menu-' : '#submenu-') . $item['id'];
                }

                $flat[] = [
                    'id' => $item['id'],
                    'name' => $item['menu_name'],
                    'url' => $item['url'],
                    'icon' => $item['icon'],
                    'path' => $path,
                    'level' => $level,
                    'group' => $hasChildren,
                    'chain' => $ownChain,
                    'source' => 'menu',
                ];
                $urls[] = $item['url'];

                if ($hasChildren) {
                    $walk(
                        $item['children'],
                        array_merge($path, [$item['menu_name']]),
                        $ownChain,
                        $level + 1
                    );
                }
            }
        };

        $walk($this->getUserMenuTree($user), [], [], 1);

        // The 32 reports of ReportsCatalog (the /admin/reports hub) are NOT
        // rows in the menus table, so the tree walk above can never surface
        // them by name. Append them here — each entry is gated exactly like
        // its route (see canUserAccessReportRoute), so search can never offer
        // a report the user's role would get a 403 on.
        foreach ($this->reportCatalogIndex($user, $urls) as $entry) {
            $flat[] = $entry;
        }

        return $flat;
    }

    /**
     * Route-gate map for ReportsCatalog entries, mirroring the middleware on
     * each report's route in routes/web.php. Search visibility === route
     * access.
     *
     *   'default' → the whole admin/reports.* prefix group
     *               (role:accountant,manager,admin) + Budget Variance
     *               (same gate on its group).
     *   Warehouse Transfer Summary / ABC Classification sit on
     *               stock/transfer routes gated role:admin,manager,
     *               warehouse_manager,accountant.
     *   Purchase Audit Checklist is gated role:admin,manager,accountant.
     *   Reconciliation Hub is auth-only → [] (every logged-in user).
     *   Branch Demand & Approval is gated menu.permission:branchdemand —
     *               special-cased in canUserAccessReportRoute() via canView().
     */
    private const REPORT_ROUTE_GATES = [
        'default'                           => ['accountant', 'manager', 'admin'],
        'admin.warehouse-transfers.summary' => ['admin', 'manager', 'warehouse_manager', 'accountant'],
        'admin.stock-take.abc-report'       => ['admin', 'manager', 'warehouse_manager', 'accountant'],
        'admin.purchase-audit.checklist'    => ['admin', 'manager', 'accountant'],
        'admin.reconciliation.index'        => [],
    ];

    /**
     * Build the search-index entries for the ReportsCatalog reports the user
     * may access.
     *
     * @param array $existingUrls URLs already offered by the menu tree, so a
     *                            report reachable via a menu row is not listed
     *                            twice.
     * @return array<int, array> same shape as getFlatMenuIndex() entries
     */
    private function reportCatalogIndex(User $user, array $existingUrls): array
    {
        $entries = [];

        foreach (ReportsCatalog::all() as $report) {
            if (! $this->canUserAccessReportRoute($user, $report['route'])) {
                continue;
            }

            try {
                $url = route($report['route'], ReportsCatalog::buildRunParams($report, 'mtd'));
            } catch (\Throwable) {
                continue; // route not registered in this environment — skip
            }

            if (in_array($url, $existingUrls, true)) {
                continue; // already reachable via the menus table
            }

            $entries[] = [
                'id' => 0,
                'name' => $report['title'],
                'url' => $url,
                'icon' => str_starts_with($report['icon'], 'fas ')
                    ? $report['icon'] : 'fas ' . $report['icon'],
                'path' => ['Reports', $report['category_label']],
                'level' => 1,
                'group' => false,
                'chain' => [],
                'source' => 'catalog',
            ];
        }

        return $entries;
    }

    /**
     * Mirror the route middleware for a catalog report's route — the exact
     * rule EnsureRole / EnsureMenuPermission will apply when the user clicks
     * the search result.
     */
    private function canUserAccessReportRoute(User $user, string $routeName): bool
    {
        // Superadmin always passes (mirrors EnsureRole).
        if ($user->getRole() === 'superadmin') {
            return true;
        }

        // Branch Demand & Approval Report: gated by menu permission
        // (menu.permission:branchdemand), not by role. canView() has the
        // admin bypass built in.
        if ($routeName === 'admin.branch-demands.weekly-report') {
            return $this->canView($user, 'branchdemand');
        }

        $roles = self::REPORT_ROUTE_GATES[$routeName] ?? self::REPORT_ROUTE_GATES['default'];

        if ($roles === []) {
            return true; // auth-only route
        }

        return $user->hasRole(...$roles);
    }

    /**
     * Effective menu visibility set for a user — the UNION of:
     *   1. Their own user_menu_permissions rows (can_view=1)
     *   2. Their role's default menus (role_menu_permissions, can_view=1)
     *
     * Phase 20: role defaults are configured once by the admin and apply to
     * EVERY user of that role; per-user rows can only ADD more menus.
     */
    public function effectiveMenuIds(User $user): array
    {
        $own = UserMenuPermission::where('user_id', $user->id)
            ->where('can_view', true)
            ->pluck('menu_id');

        $roleDefaults = collect($this->roleDefaultMenuIds($user->getRole()));

        return $own->merge($roleDefaults)->unique()->values()->all();
    }

    /**
     * Menu IDs a role sees BY DEFAULT (can_view=1 in role_menu_permissions).
     * Empty for admin/superadmin — they bypass menu permissions entirely.
     */
    public function roleDefaultMenuIds(string $role): array
    {
        if (in_array($role, ['superadmin', 'admin'], true)) {
            return [];
        }

        return RoleMenuPermission::where('role', $role)
            ->where('can_view', true)
            ->pluck('menu_id')
            ->all();
    }

    /**
     * Build the menu tree from DB, filtered by user permissions.
     */
    private function buildMenuTree(User $user): array
    {
        $isAdmin = $user->isAdmin();

        // Get all active menus, ordered by sort_order.
        $query = Menu::active()->orderBy('sort_order')->orderBy('id');

        // Admin/superadmin: see all active menus (no permission filter).
        if (!$isAdmin) {
            // Non-admin: role defaults ∪ user-specific can_view=1 grants.
            $permittedMenuIds = $this->effectiveMenuIds($user);

            if (empty($permittedMenuIds)) {
                return []; // No permissions at all — empty menu.
            }

            $query->whereIn('id', $permittedMenuIds);
        }

        $allMenus = $query->get();

        // Build 3-level hierarchical tree.
        return $this->buildTree($allMenus);
    }

    /**
     * Build a hierarchical tree from a flat collection of menus.
     * Supports 3 levels: top-level → children → grandchildren.
     */
    private function buildTree($menus): array
    {
        $tree = [];
        $byParent = [];

        // Group by parent_id.
        foreach ($menus as $menu) {
            $parentId = $menu->parent_id ?? 0;
            $byParent[$parentId][] = $menu;
        }

        // Phase 20: sub-menus (everything under a top-level menu) are sorted
        // alphabetically A→Z (natural, case-insensitive) so the many menu
        // entries stay easy to find. Top-level order stays driven by
        // menus.sort_order (Dashboard first, then Sales, Purchase, ...).
        foreach ($byParent as $pid => $group) {
            if ($pid != 0 && count($group) > 1) {
                usort($group, fn ($a, $b) => strnatcasecmp($a->menu_label ?? '', $b->menu_label ?? ''));
                $byParent[$pid] = $group;
            }
        }

        // Build top-level → children → grandchildren.
        foreach (($byParent[0] ?? []) as $topMenu) {
            $topArray = $this->menuToArray($topMenu);
            $topArray['children'] = [];

            foreach (($byParent[$topMenu->id] ?? []) as $child) {
                $childArray = $this->menuToArray($child);
                $childArray['children'] = [];

                foreach (($byParent[$child->id] ?? []) as $grandchild) {
                    $childArray['children'][] = $this->menuToArray($grandchild);
                }

                $topArray['children'][] = $childArray;
            }

            $tree[] = $topArray;
        }

        return $tree;
    }

    /**
     * Convert a Menu model to an array with route resolution.
     */
    private function menuToArray(Menu $menu): array
    {
        // Resolve the route for this menu item.
        $url = $this->resolveMenuUrl($menu);

        return [
            'id' => $menu->id,
            'menu_name' => $menu->menu_label, // PG column is menu_label, not menu_name
            'url' => $url,
            'icon' => $menu->icon ?? 'fas fa-circle',
            'controller' => $menu->controller,
            'action' => $menu->action,
            'sort_order' => $menu->sort_order,
            'children' => [],
        ];
    }

    /**
     * Resolve a menu's controller/action to a Laravel route URL.
     * Maps legacy controller/action pairs to Laravel named routes.
     */
    private function resolveMenuUrl(Menu $menu): string
    {
        // The PG menus table does NOT have a menu_link column.
        // Routes are resolved from controller + action via the route map below.

        // Map controller/action to Laravel named routes.
        $controller = strtolower($menu->controller ?? '');
        $action = strtolower($menu->action ?? '');

        // Route mapping table (legacy controller → Laravel route name prefix).
        $routeMap = [
            'dashboard' => 'dashboard',
            'branch' => 'admin.branches.index',
            'warehouse' => 'admin.warehouses.index',
            'product' => 'admin.products.index',
            'customer' => 'admin.customers.index',
            'supplier' => 'admin.suppliers.index',
            'employee' => 'admin.employees.index',
            'user' => 'admin.users.index',
            'bank' => 'admin.banks.index',
            'ledger' => 'admin.ledgers.index',
            'sales' => $action === 'create' ? 'admin.sales.cart'
                : ($action === 'audit' ? 'admin.sales.audit'
                : ($action === 'guide' ? 'admin.sales.guide'
                : ($action === 'today' ? 'admin.sales-invoices.index'
                : 'admin.sales-invoices.index'))),
            'challan' => 'admin.sales-challans.index',
            'salesreturn' => 'admin.sales-returns.index',
            'purchaseorder' => 'admin.purchase-orders.index',
            'purchasereceive' => 'admin.purchase-receives.index',
            'purchasereturn' => 'admin.purchase-returns.index',
            'stocktake' => 'admin.stock-take.index',
            'stockadjustment' => 'admin.stock-adjustments.index',
            'warehousetransfer' => 'admin.warehouse-transfers.index',
            'branchdemand' => $this->resolveBranchDemandRoute($action),
            'damage' => 'admin.damages.index',
            'moneytransfer' => 'admin.money-transfers.index',
            'otherincome' => 'admin.other-incomes.index',
            'otherexpense' => 'admin.other-expenses.index',
            'manualjournal' => 'admin.manual-journals.index',
            'accountingperiod' => $action === 'year_end' ? 'admin.accounting.year-end' : 'admin.accounting.period-close',
            'customertransaction' => 'admin.customer-payments.index',
            'suppliertransaction' => 'admin.supplier-transactions.index',
            'employeetransaction' => 'admin.employee-transactions.index',
            'moneytransfer' => 'admin.money-transfers.index',
            'reconciliation' => 'admin.reconciliation.index',
            'report' => 'admin.reports.index',
            'budget' => $this->resolveBudgetRoute($action),
            'dimension' => $this->resolveDimensionRoute($action),
            'fiscalyear' => $this->resolveFiscalYearRoute($action),
            'consolidation' => $this->resolveConsolidationRoute($action),
            'bankreconciliation' => $this->resolveBankReconciliationRoute($action),
            'fixedasset' => $this->resolveFixedAssetRoute($action),
            // WORKFLOWS-AUDIT-1 (G-186): Approval Queue + Workflows menus.
            'approval' => $action === 'workflows' ? 'admin.approvals.workflows' : 'admin.approvals.queue',
            // WORKFLOWS-AUDIT-2 (G-185): Notification Rules sidebar menu.
            'notification' => 'admin.notifications.rules',
            // Missing menu entries added 2026-09-09 — routes existed but had no menu row.
            'stocktransaction'       => 'admin.stock.transactions',
            'purchaseaudit'          => 'admin.purchase-audit.checklist',
            'commission'             => 'admin.commission-rules.index',
            'productcategory'        => 'admin.product-categories.index',
            'productgroup'           => 'admin.product-groups.index',
            'archive'                => 'admin.archive.index',
            'globalaudit'            => 'admin.audit.index',
            'systemhealth'           => 'admin.system-health.index',
            'compliance'             => 'admin.compliance.index',
            'shadowmode'             => 'admin.shadow-mode.index',
            'branchdemandshadow'     => 'admin.branch-demand-shadow.index',
            // Phase 20: Role menu defaults setup (admin-only, invisible to
            // non-admins since no role/user can be granted it).
            'rolemenudefault'        => 'admin.role-menu-defaults.index',
        ];

        $routeName = $routeMap[$controller] ?? null;

        if ($routeName) {
            try {
                return route($routeName);
            } catch (\Throwable $e) {
                return '#';
            }
        }

        return '#';
    }

    /**
     * Resolve the Branch Demand action to a Laravel named route.
     * Phase 9 — supports all sub-menu actions.
     */
    private function resolveBranchDemandRoute(string $action): string
    {
        $actionMap = [
            'index'            => 'admin.branch-demands.index',
            'pending'          => 'admin.branch-demands.pending',
            'pending_receipt'  => 'admin.branch-demands.pending-receipt',
            'weekly'           => 'admin.branch-demands.weekly-report',
            'checklist'        => 'admin.branch-demands.checklist',
            'reconcile'        => 'admin.branch-demands.reconcile',
            'price_range'      => 'admin.branch-demands.price-range-comparison',
        ];

        return $actionMap[strtolower($action)] ?? 'admin.branch-demands.index';
    }

    /**
     * Resolve the Budget action to a Laravel named route.
     * Phase 6 — supports budget list and variance report.
     */
    private function resolveBudgetRoute(string $action): string
    {
        $actionMap = [
            'index'    => 'admin.budgets.index',
            'variance' => 'admin.budgets.variance',
        ];

        return $actionMap[strtolower($action)] ?? 'admin.budgets.index';
    }

    /**
     * Resolve the Dimension action to a Laravel named route.
     * Phase 6 — supports dimensions list, segment P&L, and segment BS.
     */
    private function resolveDimensionRoute(string $action): string
    {
        $actionMap = [
            'index'       => 'admin.dimensions.index',
            'segment_pnl' => 'admin.dimensions.segment-pnl',
            'segment_bs'  => 'admin.dimensions.segment-bs',
        ];

        return $actionMap[strtolower($action)] ?? 'admin.dimensions.index';
    }

    /**
     * Resolve the Fiscal Year action to a Laravel named route.
     * Phase 7 — supports fiscal year list, close log.
     */
    private function resolveFiscalYearRoute(string $action): string
    {
        $actionMap = [
            'index'     => 'admin.fiscal-years.index',
            'close_log' => 'admin.fiscal-years.close-log',
        ];

        return $actionMap[strtolower($action)] ?? 'admin.fiscal-years.index';
    }

    /**
     * Resolve the Consolidation action to a Laravel named route.
     * Phase 8 — supports consolidation runs, reports, rules, companies.
     */
    private function resolveConsolidationRoute(string $action): string
    {
        $actionMap = [
            'index'            => 'admin.consolidation.index',
            'consolidated_tb'  => 'admin.consolidation.consolidated-tb',
            'consolidated_bs'  => 'admin.consolidation.consolidated-bs',
            'consolidated_pnl' => 'admin.consolidation.consolidated-pnl',
            'reconciliation'   => 'admin.consolidation.reconciliation',
            'rules'            => 'admin.consolidation.rules',
            'companies'        => 'admin.consolidation.companies',
        ];

        return $actionMap[strtolower($action)] ?? 'admin.consolidation.index';
    }

    /**
     * Resolve the Bank Reconciliation action to a Laravel named route.
     * Phase 9.3 — supports reconciliation runs, import, and unreconciled entries.
     */
    private function resolveBankReconciliationRoute(string $action): string
    {
        $actionMap = [
            'index'            => 'admin.bank-reconciliation.index',
            'import_statement' => 'admin.bank-reconciliation.import-statement-page',
            'unreconciled'     => 'admin.bank-reconciliation.unreconciled',
        ];

        return $actionMap[strtolower($action)] ?? 'admin.bank-reconciliation.index';
    }

    /**
     * Resolve the Fixed Asset action to a Laravel named route.
     * Phase 9.4 — supports asset register, depreciation, disposals.
     */
    private function resolveFixedAssetRoute(string $action): string
    {
        $actionMap = [
            'index'        => 'admin.fixed-assets.index',
            'depreciation' => 'admin.fixed-assets.depreciation',
            'disposals'    => 'admin.fixed-assets.disposals',
        ];

        return $actionMap[strtolower($action)] ?? 'admin.fixed-assets.index';
    }

    /**
     * Check if a user can view a specific menu (by controller + action).
     * Mirrors legacy MenuAccess::allows().
     *
     * @param User $user
     * @param string $controller
     * @param string $action
     * @return bool
     */
    public function canView(User $user, string $controller, string $action = ''): bool
    {
        // Admin/superadmin bypass.
        if ($user->isAdmin()) {
            return true;
        }

        $controller = strtolower($controller);
        $action = strtolower($action);

        $menuMatches = function ($q) use ($controller, $action) {
            $q->where('is_active', true);
            if ($controller) {
                $q->whereRaw('LOWER(controller) = ?', [$controller]);
            }
            if ($action) {
                $q->whereRaw('LOWER(action) = ?', [$action]);
            }
        };

        // Phase 20: the user's own grants OR their role's default grants.
        $hasOwn = UserMenuPermission::where('user_id', $user->id)
            ->where('can_view', true)
            ->whereHas('menu', $menuMatches)
            ->exists();

        if ($hasOwn) {
            return true;
        }

        $role = $user->getRole();
        if (in_array($role, ['superadmin', 'admin'], true)) {
            return false; // unreachable — isAdmin() bypassed above
        }

        return RoleMenuPermission::where('role', $role)
            ->where('can_view', true)
            ->whereHas('menu', $menuMatches)
            ->exists();
    }

    /**
     * Invalidate the menu cache for a user (call when permissions change).
     *
     * @param int $userId
     */
    public function invalidateUserMenuCache(int $userId): void
    {
        Cache::forget(self::CACHE_PREFIX . $userId);
    }

    /**
     * Invalidate all menu caches (call when menu items change).
     */
    public function invalidateAllMenuCaches(): void
    {
        // For Redis, scan + delete by prefix.
        // For file/array, this is a no-op (caches expire in 5 min).
        Cache::flush(); // Simple but effective — menu changes are rare.
    }

    /**
     * Get all active menus (for the admin menu management page).
     *
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getAllMenus()
    {
        return Menu::orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * Get a user's menu permissions (for the permission management page).
     *
     * @param int $userId
     * @return \Illuminate\Support\Collection
     */
    public function getUserPermissions(int $userId)
    {
        return UserMenuPermission::where('user_id', $userId)->get()->keyBy('menu_id');
    }

    /**
     * Set a user's menu permission (create or update).
     *
     * @param int $userId
     * @param int $menuId
     * @param bool $canView
     * @param bool $canEdit
     */
    public function setPermission(int $userId, int $menuId, bool $canView, bool $canEdit): void
    {
        UserMenuPermission::updateOrCreate(
            ['user_id' => $userId, 'menu_id' => $menuId],
            ['can_view' => $canView, 'can_edit' => $canEdit]
        );

        $this->invalidateUserMenuCache($userId);
    }

    // ===================== ROLE DEFAULTS (Phase 20) =====================

    /**
     * Get a role's default menu permissions (for the role defaults page).
     *
     * @param string $role employee role, e.g. warehouse_manager
     * @return \Illuminate\Support\Collection keyed by menu_id
     */
    public function getRolePermissions(string $role)
    {
        return RoleMenuPermission::where('role', $role)->get()->keyBy('menu_id');
    }

    /**
     * Set a role's default menu permission (create or update).
     * NOTE: does not invalidate caches itself — the controller batches
     * invalidation once after the whole save via invalidateRoleMenuCaches().
     *
     * @param string $role
     * @param int $menuId
     * @param bool $canView
     * @param bool $canEdit
     */
    public function setRolePermission(string $role, int $menuId, bool $canView, bool $canEdit): void
    {
        RoleMenuPermission::updateOrCreate(
            ['role' => $role, 'menu_id' => $menuId],
            ['can_view' => $canView, 'can_edit' => $canEdit]
        );
    }

    /**
     * Invalidate the menu cache of every user whose employee.role matches.
     * Called after role defaults change — all users of the role immediately
     * see the new default set ("one time setup, everyone has it at once").
     *
     * @param string $role
     */
    public function invalidateRoleMenuCaches(string $role): void
    {
        User::whereHas('employee', fn ($q) => $q->where('role', $role))
            ->pluck('id')
            ->each(fn ($id) => $this->invalidateUserMenuCache((int) $id));
    }
}
