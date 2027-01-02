{{--
    report.blade.php — Sales Invoice Report (A4, report layout)

    The paper version of the invoice show page's MAIN content: particulars,
    items, dispatches, GL journal entry and the customer ledger entries —
    laid out as a report (numbered sections, zebra tables, amount box), not as
    the admin UI. The sidebar / action cards are deliberately not on it.

    Output modes (SalesInvoiceController::report):
      - default    → HTML with a screen-only toolbar (Print / Save as PDF)
      - ?mode=pdf  → DomPDF server-side PDF
    Also served on print-invoice?view=report while production's route cache
    predates the report route (App\Support\InvoiceReportUrl).

    Markup is plain tables and blocks (no flex/grid) so DomPDF renders the
    same layout as the browser. Section wording mirrors the show page.
--}}
@php
    $branch      = $invoice->branch;
    $company     = $branch?->company;
    $customer    = $invoice->customer;
    $isPdfMode   = request()->input('mode') === 'pdf';
    $branchColor = \App\Support\BranchColor::hex($branch?->branch_code) ?: '#dc2626';
    // '#rrggbb' → rgba() tints (DomPDF does not understand 8-digit hex colours)
    $cR = hexdec(substr($branchColor, 1, 2));
    $cG = hexdec(substr($branchColor, 3, 2));
    $cB = hexdec(substr($branchColor, 5, 2));
    $tint        = sprintf('rgba(%d,%d,%d,0.08)', $cR, $cG, $cB);   // light band / amount box
    $tintStrong  = sprintf('rgba(%d,%d,%d,0.16)', $cR, $cG, $cB);   // table header

    $statusMeta = ['draft' => 'Draft', 'confirmed' => 'Confirmed', 'cancelled' => 'Cancelled', 'reversed' => 'Reversed'];
    $statusLabel = $statusMeta[$invoice->status] ?? ucfirst((string) $invoice->status);

    $money    = fn ($n) => number_format((float) $n, 2);
    $qty      = fn ($n) => number_format((float) $n, 4);
    $date     = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('d M Y') : '—';
    $dateTime = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('d M Y, H:i') : '—';

    // GL journal totals
    $glDebitTotal = 0.0;
    $glCreditTotal = 0.0;
    foreach ($invoice->journalEntry?->lines ?? [] as $line) {
        $glDebitTotal  += (float) $line->debit;
        $glCreditTotal += (float) $line->credit;
    }

    // Dispatch totals
    $totalOrdered = 0.0;
    $totalDispatched = 0.0;
    foreach ($invoice->dispatches as $d) {
        $totalOrdered    += (float) $d->ordered_qty;
        $totalDispatched += (float) $d->dispatched_qty;
    }

    $createdBy = $invoice->created_by ? \App\Models\Employee::find($invoice->created_by) : null;
    $createdByName = $createdBy?->name;

    // "Save as PDF" — the report route, or the print-invoice?view=report alias
    // while production's cached route map does not know the newer route yet.
    $pdfUrl = \App\Support\InvoiceReportUrl::pdf($invoice->id);
@endphp

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'Invoice Report' }} — {{ $invoice->invoice_code }}</title>
    <style>
        @page { size: A4 portrait; margin: 12mm 12mm 16mm 12mm; }
        @page { @bottom-center { content: "Page " counter(page) " of " counter(pages); font-size: 9px; color: #6b7280; } }

        * { box-sizing: border-box; }
        body {
            font-family: 'Noto Sans Bengali', 'SolaimanLipi', 'Arial', sans-serif;
            font-size: 11px;
            line-height: 1.45;
            color: #111827;
            margin: 0;
            background: #f3f4f6;
        }
        .report-sheet { max-width: 210mm; margin: 0 auto; padding: 12mm; background: #fff; }

        /* ── Screen-only toolbar ── */
        .report-toolbar {
            max-width: 210mm; margin: 0 auto 12px; padding: 8px 12px;
            display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;
            background: #fff7ed; border: 1px solid #fdba74; border-radius: 8px;
            font-family: Arial, sans-serif; font-size: 13px; color: #431407;
        }
        .report-toolbar strong { color: #7c2d12; }
        .report-toolbar .rt-actions { display: flex; flex-wrap: wrap; gap: 8px; }
        .report-toolbar .rt-btn {
            display: inline-block; padding: 6px 12px; border-radius: 6px;
            border: 1px solid #c2410c; background: #fff; color: #9a3412;
            font: inherit; font-weight: 600; text-decoration: none; cursor: pointer;
        }
        .report-toolbar .rt-btn:hover { background: #fff7ed; }
        .report-toolbar .rt-btn.rt-primary { background: #ea580c; border-color: #ea580c; color: #fff; }
        .report-toolbar .rt-btn.rt-primary:hover { background: #c2410c; }
        .report-toolbar .rt-hint { color: #9a3412; opacity: .85; font-size: 12px; }

        /* ── Header band ── */
        .rp-head { width: 100%; border-collapse: collapse; border-bottom: 3px solid {{ $branchColor }}; }
        .rp-head td { vertical-align: top; padding: 0 0 8px 0; }
        .rp-company { font-size: 20px; font-weight: 700; color: {{ $branchColor }}; line-height: 1.2; }
        .rp-company-sub { font-size: 10px; color: #6b7280; margin-top: 2px; }
        .rp-title { text-align: right; }
        .rp-title h1 { margin: 0; font-size: 17px; font-weight: 700; letter-spacing: 1.5px; text-transform: uppercase; color: {{ $branchColor }}; }
        .rp-title .rp-sub { font-size: 11px; color: #374151; margin-top: 2px; }
        .rp-title .rp-sub b { color: #111827; }
        .rp-tag { display: inline-block; margin-top: 4px; padding: 1px 7px; border-radius: 999px; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; border: 1px solid {{ $branchColor }}; color: {{ $branchColor }}; }

        /* ── Sections ── */
        .rp-section { margin-top: 16px; }
        .rp-section-title {
            border-left: 4px solid {{ $branchColor }}; background: {{ $tint }};
            padding: 5px 9px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .6px;
            page-break-after: avoid;
        }
        .rp-section-title .num { color: {{ $branchColor }}; margin-right: 6px; }
        .rp-section-title .bn { font-weight: 400; text-transform: none; color: #6b7280; letter-spacing: 0; }

        table.rp { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.rp th {
            background: {{ $tintStrong }}; color: #1f2937; text-align: left;
            font-size: 10px; text-transform: uppercase; letter-spacing: .4px;
            padding: 6px 8px; border: 1px solid #e5e7eb;
        }
        table.rp td { padding: 5px 8px; border: 1px solid #e5e7eb; vertical-align: top; }
        table.rp tbody tr:nth-child(even) td { background: #fafafa; }
        table.rp .num { text-align: right; white-space: nowrap; }
        table.rp th.num { text-align: right; }
        table.rp .sub { color: #6b7280; font-size: 9.5px; }
        table.rp thead { display: table-header-group; }
        table.rp tr { page-break-inside: avoid; }
        .rp-empty { padding: 10px; text-align: center; color: #9ca3af; font-style: italic; border: 1px dashed #e5e7eb; margin-top: 8px; }

        /* Particulars + amount box side by side */
        .rp-top { width: 100%; border-collapse: collapse; margin-top: 8px; }
        .rp-top > tbody > tr > td { vertical-align: top; padding: 0; }
        table.rp-kv { width: 100%; border-collapse: collapse; }
        table.rp-kv td { padding: 4px 6px; border-bottom: 1px solid #f3f4f6; vertical-align: top; }
        table.rp-kv td.k { width: 22%; color: #6b7280; font-size: 10px; text-transform: uppercase; letter-spacing: .3px; padding-left: 0; }
        table.rp-kv td.v { width: 28%; font-weight: 600; }
        .rp-amounts { width: 100%; border-collapse: collapse; background: {{ $tint }}; border: 1px solid {{ $branchColor }}; }
        .rp-amounts th { text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .5px; color: #374151; padding: 6px 9px; border-bottom: 1px solid #e5e7eb; }
        .rp-amounts td { padding: 5px 9px; }
        .rp-amounts td.num { text-align: right; font-weight: 600; white-space: nowrap; }
        .rp-amounts tr.total td { font-weight: 700; font-size: 12px; border-top: 1px solid {{ $branchColor }}; color: #111827; }
        .neg { color: #b91c1c; }
        .pos { color: #047857; }

        /* Totals inside the items table */
        table.rp tfoot td { background: {{ $tint }}; font-weight: 600; }
        table.rp tfoot tr.grand td { font-weight: 700; font-size: 12px; border-top: 1px solid {{ $branchColor }}; }

        /* Workflow strip */
        .rp-flow { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin-top: 8px; }
        .rp-flow td { width: 25%; padding: 6px 8px; border: 1px solid #e5e7eb; border-radius: 6px; vertical-align: top; background: #fff; }
        .rp-flow td.done { background: {{ $tint }}; border-color: {{ $branchColor }}; }
        .rp-flow .st { font-weight: 700; font-size: 10.5px; text-transform: uppercase; letter-spacing: .3px; }
        .rp-flow .sd { color: #6b7280; font-size: 10px; margin-top: 1px; }
        .rp-flow .ok { color: #047857; margin-right: 3px; }
        .rp-flow .no { color: #9ca3af; margin-right: 3px; }

        .rp-notes { margin-top: 8px; padding: 6px 9px; border: 1px solid #e5e7eb; background: #fafafa; white-space: pre-line; }
        .rp-foot { margin-top: 18px; border-top: 1px solid #e5e7eb; padding-top: 6px; font-size: 9.5px; color: #6b7280; }
        .rp-foot .rb { text-align: right; color: {{ $branchColor }}; font-weight: 700; letter-spacing: .4px; }
        code { font-family: Consolas, 'Courier New', monospace; font-size: 9.5px; color: #374151; }

        @media print {
            body { background: #fff; }
            .report-sheet { max-width: none; margin: 0; padding: 0; }
            .report-toolbar { display: none !important; }
            * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body>
    @unless ($isPdfMode)
        {{-- Screen-only toolbar: never on paper, never in the PDF (that mode renders this
             template server-side without this block). --}}
        <div class="report-toolbar" role="toolbar" aria-label="Report actions">
            <div>
                <strong>Invoice report {{ $invoice->invoice_code }}</strong>
                <span class="rt-hint"> — particulars, items, dispatches, GL and ledger. Use <em>Print</em> or <em>Save as PDF</em>.</span>
            </div>
            <div class="rt-actions">
                <button type="button" class="rt-btn rt-primary" onclick="window.print()">Print</button>
                <a class="rt-btn" href="{{ $pdfUrl }}">Save as PDF</a>
                <a class="rt-btn" href="{{ route('admin.sales-invoices.show', $invoice->id) }}">Invoice details</a>
                <button type="button" class="rt-btn" onclick="window.close()" style="display:none;">Close window</button>
            </div>
        </div>
        <script>
            (function () {
                // "Close" only works on windows opened by script (window.open).
                if (window.opener && !window.opener.closed) {
                    document.querySelector('.report-toolbar button[onclick^="window.close"]').style.display = '';
                }
            })();
        </script>
    @endunless

    <div class="report-sheet">
        {{-- Header band --}}
        <table class="rp-head">
            <tr>
                <td style="width:60%;">
                    <div class="rp-company">{{ $company?->company_name ?? config('app.name', 'Remote Center') }}</div>
                    <div class="rp-company-sub">
                        {{ $branch?->branch_name ?? '—' }}@if ($branch?->branch_code) ({{ $branch->branch_code }})@endif
                        @if ($branch?->address) · {{ $branch->address }}@endif
                        @if ($branch?->phone) · {{ $branch->phone }}@endif
                    </div>
                </td>
                <td class="rp-title" style="width:40%;">
                    <h1>Sales Invoice Report</h1>
                    <div class="rp-sub"><b>{{ $invoice->invoice_code }}</b> · {{ $date($invoice->invoice_date) }} · {{ $branch?->branch_name ?? '—' }}</div>
                    <span class="rp-tag">{{ $statusLabel }}</span>
                </td>
            </tr>
        </table>

        {{-- 01 Particulars + amount box --}}
        <div class="rp-section">
            <div class="rp-section-title"><span class="num">01</span>Invoice particulars <span class="bn">/ চালানের বিস্তারিত</span></div>
            <table class="rp-top">
                <tr>
                    <td style="width:62%;">
                        <table class="rp-kv">
                            <tr><td class="k">Invoice code</td><td class="v">{{ $invoice->invoice_code }}</td><td class="k">Invoice date</td><td class="v">{{ $date($invoice->invoice_date) }}</td></tr>
                            <tr><td class="k">Customer</td><td class="v">{{ $customer?->customer_name ?? '—' }}</td><td class="k">Customer code</td><td class="v">{{ $customer?->customer_code ?? '—' }}</td></tr>
                            <tr><td class="k">Mobile</td><td class="v">{{ $customer?->mobile ?? '—' }}</td><td class="k">Address</td><td class="v">{{ $customer?->address ?? '—' }}</td></tr>
                            <tr><td class="k">Branch</td><td class="v">{{ $branch?->branch_name ?? '—' }}</td><td class="k">Payment mode</td><td class="v">{{ ucfirst($invoice->payment_mode ?: '—') }}</td></tr>
                            <tr><td class="k">Salesman</td><td class="v">{{ $invoice->salesman?->name ?? ($invoice->sales_person ?: '—') }}</td><td class="k">Soft hold</td><td class="v">{{ $invoice->is_soft_hold ? 'Yes' : 'No' }}</td></tr>
                            <tr><td class="k">Dispatchers</td><td class="v" colspan="3">
                                @if ($invoice->dispatchers && $invoice->dispatchers->count() > 0)
                                    {{ $invoice->dispatchers->pluck('name')->implode(', ') }}
                                @else
                                    —
                                @endif
                            </td></tr>
                            <tr><td class="k">Created</td><td class="v">{{ $dateTime($invoice->created_at) }}</td><td class="k">Created by</td><td class="v">{{ $createdByName ?? '—' }}</td></tr>
                        </table>
                    </td>
                    <td style="width:4%;"></td>
                    <td style="width:34%;">
                        <table class="rp-amounts">
                            <tr><th colspan="2">Amounts (Tk)</th></tr>
                            <tr><td>Sub-total</td><td class="num">{{ $money($invoice->sub_total) }}</td></tr>
                            <tr><td>Discount</td><td class="num neg">− {{ $money($invoice->discount_amount) }}</td></tr>
                            <tr><td>Transport cost</td><td class="num">+ {{ $money($invoice->transport_cost) }}</td></tr>
                            <tr class="total"><td>Total amount</td><td class="num">{{ $money($invoice->total_amount) }}</td></tr>
                            <tr><td>Paid</td><td class="num pos">{{ $money($invoice->paid_amount) }}</td></tr>
                            <tr><td>Due</td><td class="num {{ (float) $invoice->due_amount > 0.01 ? 'neg' : 'pos' }}">{{ $money($invoice->due_amount) }}</td></tr>
                        </table>
                    </td>
                </tr>
            </table>
        </div>

        {{-- 02 Items --}}
        <div class="rp-section">
            <div class="rp-section-title"><span class="num">02</span>Items <span class="bn">/ পণ্য</span></div>
            @if ($invoice->items && $invoice->items->count() > 0)
                <table class="rp">
                    <thead>
                        <tr>
                            <th style="width:5%;">#</th>
                            <th>Product</th>
                            <th class="num" style="width:12%;">Qty</th>
                            <th class="num" style="width:14%;">Rate (Tk)</th>
                            <th class="num" style="width:16%;">Amount (Tk)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($invoice->items as $i => $item)
                            <tr>
                                <td>{{ $i + 1 }}</td>
                                <td>
                                    @if ($item->product)
                                        {{ $item->product->product_name }}
                                        <div class="sub">{{ $item->product->product_code }}</div>
                                    @else
                                        Product #{{ $item->product_id }}
                                    @endif
                                </td>
                                <td class="num">{{ $qty($item->qty) }}</td>
                                <td class="num">{{ $money($item->rate) }}</td>
                                <td class="num">{{ $money($item->amount) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr><td colspan="4" class="num">Sub-total</td><td class="num">{{ $money($invoice->sub_total) }}</td></tr>
                        <tr><td colspan="4" class="num">− Discount</td><td class="num neg">{{ $money($invoice->discount_amount) }}</td></tr>
                        <tr><td colspan="4" class="num">+ Transport cost</td><td class="num">{{ $money($invoice->transport_cost) }}</td></tr>
                        <tr class="grand"><td colspan="4" class="num">Total amount</td><td class="num">{{ $money($invoice->total_amount) }}</td></tr>
                    </tfoot>
                </table>
            @else
                <div class="rp-empty">No items on this invoice.</div>
            @endif
        </div>

        {{-- 03 Dispatches --}}
        <div class="rp-section">
            <div class="rp-section-title"><span class="num">03</span>Dispatches <span class="bn">/ ডিসপ্যাচ</span></div>
            @if ($invoice->dispatches && $invoice->dispatches->isNotEmpty())
                <table class="rp">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th class="num" style="width:13%;">Ordered</th>
                            <th class="num" style="width:13%;">Dispatched</th>
                            <th class="num" style="width:12%;">Remaining</th>
                            <th style="width:16%;">Warehouse</th>
                            <th style="width:14%;">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($invoice->dispatches as $d)
                            @php
                                $remaining = max(0, (float) $d->ordered_qty - (float) $d->dispatched_qty);
                                $fullyDispatched = $remaining <= 0.0001 && (float) $d->ordered_qty > 0;
                            @endphp
                            <tr>
                                <td>
                                    @if ($d->product)
                                        {{ $d->product->product_name }}
                                        <div class="sub">{{ $d->product->product_code }}</div>
                                    @else
                                        Product #{{ $d->product_id }}
                                    @endif
                                </td>
                                <td class="num">{{ $qty($d->ordered_qty) }}</td>
                                <td class="num">{{ $qty($d->dispatched_qty) }}</td>
                                <td class="num {{ $remaining > 0.0001 ? 'neg' : 'pos' }}">{{ $qty($remaining) }}</td>
                                <td>{{ !empty($d->warehouse_id) ? 'Wh #' . $d->warehouse_id : '— not assigned —' }}</td>
                                <td>{{ $fullyDispatched ? 'Dispatched' : ((float) $d->dispatched_qty > 0 ? 'Partial' : 'Pending') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr><td>Total</td><td class="num">{{ $qty($totalOrdered) }}</td><td class="num">{{ $qty($totalDispatched) }}</td><td colspan="3"></td></tr>
                    </tfoot>
                </table>
            @else
                <div class="rp-empty">Nothing dispatched yet — stock moves when the challan is issued.</div>
            @endif
        </div>

        {{-- 04 GL journal entry --}}
        <div class="rp-section">
            <div class="rp-section-title"><span class="num">04</span>GL journal entry <span class="bn">/ জিএল জার্নাল</span></div>
            @if ($invoice->journalEntry)
                @php $je = $invoice->journalEntry; @endphp
                <table class="rp-kv" style="margin-top:8px;">
                    <tr><td class="k">JE #</td><td class="v"><code>{{ $je->entry_no }}</code>@if (!empty($je->is_reversed)) <span class="neg"> · Reversed</span>@endif</td><td class="k">Entry date</td><td class="v">{{ $date($je->entry_date) }}</td></tr>
                    <tr><td class="k">Description</td><td class="v" colspan="3" style="font-weight:400;">{{ $je->description ?: '—' }}</td></tr>
                </table>
                @if ($je->lines && $je->lines->count() > 0)
                    <table class="rp">
                        <thead>
                            <tr>
                                <th>Ledger</th>
                                <th class="num" style="width:15%;">Debit (Tk)</th>
                                <th class="num" style="width:15%;">Credit (Tk)</th>
                                <th style="width:32%;">Memo</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($je->lines as $line)
                                <tr>
                                    <td>
                                        @if ($line->ledger)
                                            {{ $line->ledger->ledger_name }}
                                            <div class="sub">{{ $line->ledger->ledger_code }}</div>
                                        @else
                                            Ledger #{{ $line->ledger_id }}
                                        @endif
                                    </td>
                                    <td class="num">{{ (float) $line->debit > 0 ? $money($line->debit) : '—' }}</td>
                                    <td class="num">{{ (float) $line->credit > 0 ? $money($line->credit) : '—' }}</td>
                                    <td>{{ $line->memo ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr><td>Totals</td><td class="num">{{ $money($glDebitTotal) }}</td><td class="num">{{ $money($glCreditTotal) }}</td>
                                <td>{{ abs($glDebitTotal - $glCreditTotal) < 0.01 ? 'Balanced' : 'UNBALANCED' }}</td></tr>
                        </tfoot>
                    </table>
                @else
                    <div class="rp-empty">No journal lines.</div>
                @endif
            @else
                <div class="rp-empty">No GL journal entry is attached to this invoice.</div>
            @endif
        </div>

        {{-- 05 Customer ledger entries --}}
        <div class="rp-section">
            <div class="rp-section-title"><span class="num">05</span>Customer ledger entries <span class="bn">/ ক্রেতা হিসাব</span></div>
            @if ($customerLedgerEntries && $customerLedgerEntries->count() > 0)
                <table class="rp">
                    <thead>
                        <tr>
                            <th style="width:14%;">Date</th>
                            <th style="width:15%;">Type</th>
                            <th class="num" style="width:14%;">Debit (Tk)</th>
                            <th class="num" style="width:14%;">Credit (Tk)</th>
                            <th class="num" style="width:15%;">Balance (Tk)</th>
                            <th>Description</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($customerLedgerEntries as $le)
                            <tr>
                                <td>{{ $date($le->transaction_date) }}</td>
                                <td>{{ $le->transaction_type }}</td>
                                <td class="num">{{ (float) $le->debit > 0 ? $money($le->debit) : '—' }}</td>
                                <td class="num">{{ (float) $le->credit > 0 ? $money($le->credit) : '—' }}</td>
                                <td class="num">{{ $money($le->balance) }}</td>
                                <td>{{ $le->description ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="rp-empty">No customer ledger entries for this invoice.</div>
            @endif
        </div>

        {{-- 06 Workflow + notes --}}
        <div class="rp-section">
            <div class="rp-section-title"><span class="num">06</span>Workflow &amp; notes <span class="bn">/ কর্মপ্রবাহ ও নোট</span></div>
            <table class="rp-flow">
                <tr>
                    <td class="done"><div class="st"><span class="ok">✔</span>Invoice created</div><div class="sd">{{ $date($invoice->invoice_date) }} · GL + ledger posted</div></td>
                    <td class="{{ $invoice->is_godown_prepared ? 'done' : '' }}"><div class="st"><span class="{{ $invoice->is_godown_prepared ? 'ok' : 'no' }}">{{ $invoice->is_godown_prepared ? '✔' : '○' }}</span>Godown prepared</div><div class="sd">{{ $invoice->is_godown_prepared ? $date($invoice->godown_prepared_at) : 'Pending' }}</div></td>
                    <td class="{{ $invoice->is_challan_issued ? 'done' : '' }}"><div class="st"><span class="{{ $invoice->is_challan_issued ? 'ok' : 'no' }}">{{ $invoice->is_challan_issued ? '✔' : '○' }}</span>Challan issued</div><div class="sd">{{ $invoice->is_challan_issued ? $date($invoice->challan_issued_at) . ' · stock OUT' : 'Pending · stock not moved' }}</div></td>
                    <td class="{{ (float) $invoice->due_amount < 0.01 ? 'done' : '' }}"><div class="st"><span class="{{ (float) $invoice->due_amount < 0.01 ? 'ok' : 'no' }}">{{ (float) $invoice->due_amount < 0.01 ? '✔' : '○' }}</span>Payment received</div><div class="sd">Paid {{ $money($invoice->paid_amount) }} · Due {{ $money($invoice->due_amount) }}</div></td>
                </tr>
            </table>
            @if (!empty($invoice->notes))
                <div class="rp-notes"><strong>Notes:</strong> {{ $invoice->notes }}</div>
            @endif
            @if ($invoice->isCancelled() || $invoice->isReversed())
                <div class="rp-notes"><strong class="neg">{{ $statusLabel }}:</strong>
                    @if ($invoice->reversed_at) {{ $dateTime($invoice->reversed_at) }} @endif
                    @if (!empty($invoice->reverse_reason)) — {{ $invoice->reverse_reason }} @endif
                </div>
            @endif
        </div>

        {{-- Footer --}}
        <table class="rp-foot">
            <tr>
                <td>Generated by {{ config('app.name', 'Remote Center ERP') }} on {{ $dateTime($generatedAt) }}@if ($generatedBy) by {{ $generatedBy }}@endif · Invoice {{ $invoice->invoice_code }} · Internal document</td>
                <td class="rb">{{ $branch?->branch_code ?? '' }} · {{ $invoice->invoice_code }}</td>
            </tr>
        </table>
    </div>
</body>
</html>
