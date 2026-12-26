<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Broadcast Messages — one-way notice ticker (admin → every user).
 *
 * The admin writes a message; every user sees it as an always-visible
 * scrolling marquee bar directly under the sticky top nav (no button,
 * no click-to-open — visibility IS the feature). Multiple messages are
 * supported: the ticker scrolls them in one continuous loop, ordered by
 * sort_order then newest first.
 *
 * Columns:
 *   message    — the notice text (max 300 chars enforced at the controller).
 *   type       — announcement|info|success|warning|danger → chip icon/label
 *                + accent color inside the ticker.
 *   is_active  — paused messages stay in the admin list but never render.
 *   starts_at  — optional schedule start (nullable = live immediately).
 *   ends_at    — optional schedule end   (nullable = no automatic expiry).
 *   branch_id  — nullable: NULL = every branch (global notice); set = only
 *                users currently working in that branch see it.
 *   created_by — the admin user who published the message (audit trail).
 *
 * Rendering path: x-erp.message-ticker (component included right below
 * <x-erp.top-nav /> in both layouts) → BroadcastMessage::tickerMessages()
 * which is Cached::remember()'d for 60s — the ticker renders on EVERY
 * page load, so the active-set query must never run per-request. Cache is
 * busted by the controller on every create/update/toggle/delete.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('broadcast_messages', function (Blueprint $table) {
            $table->id();
            $table->text('message');
            $table->string('type', 20)->default('announcement');
            $table->boolean('is_active')->default(true)->index();
            $table->integer('sort_order')->default(0)->index();
            $table->timestamp('starts_at')->nullable()->index();
            $table->timestamp('ends_at')->nullable()->index();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('broadcast_messages');
    }
};
