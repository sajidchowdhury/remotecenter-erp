<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;

/**
 * URLs for the sales-invoice A4 report — the "Invoice report" button on the
 * invoice page and "Save as PDF" on the report itself.
 *
 * Production serves a cached route map (php artisan route:cache —
 * DEPLOYMENT.md §15). A route added after that cache was built stays unknown
 * until the cache is rebuilt: route('admin.sales-invoices.report') throws
 * UrlGenerationException and its literal path 404s, while controllers and
 * views DO pick up a plain `git pull`. SalesInvoiceController::printInvoice()
 * therefore also serves the report on the long-existing print-invoice route
 * via ?view=report (access = that route's roles: salesman, accountant,
 * manager, admin).
 *
 * This resolver returns the canonical route when the app knows it and the
 * alias otherwise, so the report works with or without a fresh route cache.
 *
 * Usage:
 *   InvoiceReportUrl::page($invoice->id)   // screen report
 *   InvoiceReportUrl::pdf($invoice->id)    // server-side PDF
 */
class InvoiceReportUrl
{
    /** Screen report: HTML with the screen-only toolbar (Print / Save as PDF). */
    public static function page(int $id): string
    {
        return self::resolve($id, []);
    }

    /** Server-side PDF of the same report. */
    public static function pdf(int $id): string
    {
        return self::resolve($id, ['mode' => 'pdf']);
    }

    private static function resolve(int $id, array $query): string
    {
        if (Route::getRoutes()->hasNamedRoute('admin.sales-invoices.report')) {
            return route('admin.sales-invoices.report', array_merge(['id' => $id], $query));
        }

        return route('admin.sales-invoices.print-invoice', array_merge(['id' => $id, 'view' => 'report'], $query));
    }
}
