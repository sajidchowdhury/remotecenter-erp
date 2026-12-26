<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * BroadcastMessage — admin-authored notice shown to EVERY user as an
 * always-visible scrolling ticker bar directly under the sticky top nav.
 *
 * Design contract (per product request):
 *   - NO click-to-open button anywhere — visibility itself is the feature.
 *     The bar renders on every authenticated page, right below <x-erp.top-nav />.
 *   - Multiple messages are supported: the ticker scrolls them in one
 *     continuous seamless loop (order: sort_order ASC, then newest first).
 *   - Optional schedule window (starts_at / ends_at) + per-branch targeting
 *     (branch_id NULL = global; set = only users whose current branch session
 *     matches see it).
 *
 * Performance: the ticker renders on EVERY page load, so tickerMessages()
 * wraps the active-set query in Cache::remember (60s TTL). Every admin
 * mutation calls bustCache() — there is no stale-notice window beyond one
 * minute even if a bust were missed.
 */
class BroadcastMessage extends Model
{
    protected $table = 'broadcast_messages';

    protected $fillable = [
        'message',
        'type',
        'is_active',
        'sort_order',
        'starts_at',
        'ends_at',
        'branch_id',
        'created_by',
    ];

    protected $casts = [
        'is_active'  => 'boolean',
        'sort_order' => 'integer',
        'branch_id'  => 'integer',
        'starts_at'  => 'datetime',
        'ends_at'    => 'datetime',
    ];

    /**
     * type => [label, icon, dot] — shared by the ticker chips and the
     * admin badges. Icons are Font Awesome 6 solid names (the app loads
     * all.min.css on every page).
     */
    public const TYPES = [
        'announcement' => ['label' => 'Announcement', 'icon' => 'fa-bullhorn',            'dot' => '#fbbf24'],
        'info'         => ['label' => 'Info',         'icon' => 'fa-circle-info',        'dot' => '#38bdf8'],
        'success'      => ['label' => 'Success',      'icon' => 'fa-circle-check',       'dot' => '#34d399'],
        'warning'      => ['label' => 'Warning',      'icon' => 'fa-triangle-exclamation', 'dot' => '#fbbf24'],
        'danger'       => ['label' => 'Urgent',       'icon' => 'fa-circle-exclamation', 'dot' => '#fda4af'],
    ];

    public static function typeLabel(string $type): string
    {
        return self::TYPES[$type]['label'] ?? ucfirst($type);
    }

    public static function typeIcon(string $type): string
    {
        return self::TYPES[$type]['icon'] ?? 'fa-bullhorn';
    }

    public static function typeDot(string $type): string
    {
        return self::TYPES[$type]['dot'] ?? '#fbbf24';
    }

    /* ------------------------------------------------------------------
     |  Relations
     ------------------------------------------------------------------ */

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /* ------------------------------------------------------------------
     |  Scopes
     ------------------------------------------------------------------ */

    /**
     * Currently active: is_active flag + inside the optional schedule
     * window. NULL starts_at = live immediately; NULL ends_at = never
     * expires.
     */
    public function scopeActive($query)
    {
        $now = now();

        return $query
            ->where('is_active', true)
            ->where(function ($q) use ($now) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($q) use ($now) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
            });
    }

    /**
     * Global notices (branch_id IS NULL) plus — when the user has a
     * current branch session — the notices targeted at that branch.
     */
    public function scopeForBranch($query, $branchId)
    {
        if (empty($branchId)) {
            return $query->whereNull('branch_id');
        }

        return $query->where(function ($q) use ($branchId) {
            $q->whereNull('branch_id')->orWhere('branch_id', $branchId);
        });
    }

    /* ------------------------------------------------------------------
     |  Cached ticker payload
     ------------------------------------------------------------------ */

    public const TICKER_CACHE_KEY = 'rc_broadcast_ticker_v1';

    /**
     * Cached active-message payload for the ticker component. Returns a
     * plain array (id, message, type, branch_id) so the cached value
     * carries no Eloquent baggage. Branch filtering happens AFTER the
     * cache read in the component — one cache entry serves every branch.
     *
     * @return array<int, array{id: int, message: string, type: string, branch_id: int|null}>
     */
    public static function tickerMessages(): array
    {
        return Cache::remember(self::TICKER_CACHE_KEY, 60, function () {
            return self::active()
                ->orderBy('sort_order')
                ->orderBy('id', 'desc')
                ->get()
                ->map(fn ($m) => [
                    'id'        => $m->id,
                    'message'   => $m->message,
                    'type'      => $m->type,
                    'branch_id' => $m->branch_id,
                ])
                ->all();
        });
    }

    /** Drop the cached ticker payload — call after ANY admin mutation. */
    public static function bustCache(): void
    {
        Cache::forget(self::TICKER_CACHE_KEY);
    }

    /* ------------------------------------------------------------------
     |  Admin-list status
     ------------------------------------------------------------------ */

    /**
     * Status chip key for the admin list:
     *   live | scheduled | expired | paused
     */
    public function statusKey(): string
    {
        if (! $this->is_active) {
            return 'paused';
        }

        $now = now();

        if ($this->starts_at && $this->starts_at->isFuture()) {
            return 'scheduled';
        }

        if ($this->ends_at && $this->ends_at->isPast()) {
            return 'expired';
        }

        return 'live';
    }
}
