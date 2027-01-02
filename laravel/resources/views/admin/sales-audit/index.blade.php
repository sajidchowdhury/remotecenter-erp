{{--
    Sales audit trail — design-system shell (x-layouts.erp).

    Same shell as the invoice / challan pages (DB-driven sidebar, shared top
    nav, optional tab strip, amber design system), so the sidebar and the
    content column line up exactly like everywhere else in the sales module.
    Markup is Tailwind-only (coexistence rule 2 of resources/css/rc-erp.css);
    Bootstrap component classes must not be mixed onto these elements.
--}}
<x-layouts.erp
    :title="$title ?? 'Sales Audit Trail'"
    :tabs="[
        ['label' => 'Invoices', 'href' => route('admin.sales-invoices.index')],
        ['label' => 'Challans', 'href' => route('admin.sales-challans.index')],
    ]">
@php
    $actionLabels = $actionLabels ?? [];
    $users = $users ?? collect();
    $filters = $filters ?? [];

    // Event colour (controller's action labels) → design-system pill classes.
    // Full class strings live here so Tailwind's scanner can see them.
    $pillStyles = [
        'success'   => 'bg-green-100 text-green-800 border-green-300',
        'primary'   => 'bg-indigo-100 text-indigo-800 border-indigo-300',
        'danger'    => 'bg-red-100 text-red-800 border-red-300',
        'warning'   => 'bg-amber-100 text-amber-800 border-amber-300',
        'info'      => 'bg-cyan-100 text-cyan-800 border-cyan-300',
        'secondary' => 'bg-slate-100 text-slate-700 border-slate-300',
    ];

    $branchNames = $branches->pluck('branch_name', 'id');
    $actionOptions = [['value' => '', 'label' => 'All actions']];
    foreach ($actionLabels as $key => $meta) {
        $actionOptions[] = ['value' => $key, 'label' => $meta['label']];
    }
    $branchOptions = [['value' => '', 'label' => 'All branches']];
    foreach ($branches as $branch) {
        $branchOptions[] = ['value' => (string) $branch->id, 'label' => $branch->branch_name . ' (' . $branch->branch_code . ')'];
    }
    $limitOptions = [['value' => '100', 'label' => '100 events'], ['value' => '300', 'label' => '300 events'], ['value' => '500', 'label' => '500 events']];
@endphp

<div class="space-y-6">
    {{-- Filters --}}
    <x-erp.left-accent-card accent="amber" icon="filter" title="Filter events" title-bn="ফিল্টার">
        <form method="GET" action="{{ route('admin.sales.audit') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_0.6fr_auto_auto] gap-3 items-end">
            <x-erp.form-select name="action" label="Action" label-bn="অ্যাকশন"
                :options="$actionOptions" :selected="$filters['action'] ?? ''" field-class="min-w-0" />
            <x-erp.form-select name="branch_id" label="Branch" label-bn="শাখা"
                :options="$branchOptions" :selected="$filters['branch_id'] ?? ''" field-class="min-w-0" />
            <x-erp.form-select name="limit" label="Limit" label-bn="সীমা"
                :options="$limitOptions" :selected="($filters['limit'] ?? '300') . ''" field-class="min-w-0" />
            <x-erp.primary-button type="submit" icon="filter" class="w-full sm:w-auto">Apply</x-erp.primary-button>
            <x-erp.outline-button :href="route('admin.sales.audit')" icon="x" class="w-full sm:w-auto">Clear</x-erp.outline-button>
        </form>
    </x-erp.left-accent-card>

    {{-- Events --}}
    <x-erp.left-accent-card
        accent="orange" icon="list"
        :title="number_format($events->count()) . ' Event' . ($events->count() === 1 ? '' : 's')"
        title-bn="ইভেন্ট"
        body-class="!p-0">
        @if ($events->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs font-semibold text-gray-500 uppercase tracking-wider border-b border-gray-200">
                            <th class="py-2.5 px-4 w-12 hidden xl:table-cell">#</th>
                            <th class="py-2.5 px-3">When</th>
                            <th class="py-2.5 px-3">Event</th>
                            <th class="py-2.5 px-3">User</th>
                            <th class="py-2.5 px-3">Branch</th>
                            <th class="py-2.5 px-3 hidden xl:table-cell">IP</th>
                            <th class="py-2.5 px-4">Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($events as $event)
                            @php
                                $meta = $actionLabels[$event->action] ?? ['label' => $event->action, 'icon' => 'fa-circle-info', 'color' => 'secondary'];
                                $details = json_decode($event->details ?? '{}', true) ?: [];
                                $userName = $users[$event->user_id] ?? ('User #' . $event->user_id);
                                $refLabel = $details['invoice_code'] ?? $details['challan_code'] ?? $details['return_code'] ?? $details['payment_code'] ?? null;
                            @endphp
                            <tr class="border-b border-gray-100 last:border-b-0 hover:bg-amber-50/40 align-top">
                                <td class="py-2.5 px-4 text-xs text-gray-400 hidden xl:table-cell">{{ $event->id }}</td>
                                <td class="py-2.5 px-3 text-gray-600 xl:whitespace-nowrap">
                                    @if ($event->created_at)
                                        {{ \Carbon\Carbon::parse($event->created_at)->format('d M Y') }}
                                        <span class="text-gray-400">{{ \Carbon\Carbon::parse($event->created_at)->format('H:i') }}</span>
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3">
                                    <span class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs font-medium {{ $pillStyles[$meta['color']] ?? $pillStyles['secondary'] }}">
                                        <i class="fas {{ $meta['icon'] }} text-[0.65rem]"></i>{{ $meta['label'] }}
                                    </span>
                                    <code class="block mt-1 text-[0.7rem] text-gray-400">{{ $event->action }}</code>
                                </td>
                                <td class="py-2.5 px-3 text-gray-800">{{ $userName }}</td>
                                <td class="py-2.5 px-3 text-gray-600">{{ $branchNames[$event->branch_id] ?? ($event->branch_id ? '#' . $event->branch_id : '—') }}</td>
                                <td class="py-2.5 px-3 text-gray-500 font-mono text-xs hidden xl:table-cell">{{ $event->ip_address ?? '—' }}</td>
                                <td class="py-2.5 px-4">
                                    @if (!empty($details))
                                        <details>
                                            <summary class="cursor-pointer select-none text-gray-800 font-semibold hover:text-amber-700 transition-colors">
                                                {{ $refLabel ?? 'View details' }}
                                            </summary>
                                            <pre class="mt-2 mb-0 p-3 bg-gray-50 border border-gray-100 rounded-lg text-[0.7rem] leading-relaxed text-gray-700 overflow-x-auto">{{ json_encode($details, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                                        </details>
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-4 py-2.5 border-t border-gray-100 text-xs text-gray-500 flex items-center justify-between gap-2">
                <span>Newest first</span>
                <span>Showing up to {{ number_format($events->count()) }} of the most recent events</span>
            </div>
        @else
            <x-erp.empty-state icon="inbox" title="No sales audit events found" title-bn="কোনো সেলস অডিট ইভেন্ট নেই"
                message="Try clearing the action or branch filter." message-bn="অ্যাকশন বা শাখা ফিল্টার পরিষ্কার করে দেখুন" />
        @endif
    </x-erp.left-accent-card>

    {{-- How this log works --}}
    <x-erp.left-accent-card accent="cyan" icon="check-circle" title="About this audit trail" title-bn="এই অডিট ট্রেইল সম্পর্কে" body-class="!p-0">
        <div class="p-4 text-xs text-gray-600 leading-relaxed space-y-1">
            <p class="mb-0">Every sales business event is recorded here — invoice create / edit / cancel, cart changes, payments, returns, godown &amp; challan operations, commission and stale-draft cleanup.</p>
            <p class="mb-0">Events are dual-written to the database and to <code class="text-[0.7rem] text-gray-500 bg-gray-50 px-1 rounded">logs/user_audit.log</code>. Read-only: accountant, manager and admin.</p>
        </div>
    </x-erp.left-accent-card>
</div>
</x-layouts.erp>
