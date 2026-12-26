<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\BroadcastMessage;
use Illuminate\Http\Request;

/**
 * BroadcastMessageController — admin CRUD for the scrolling notice ticker.
 *
 * The admin writes a message; EVERY user sees it as an always-visible
 * scrolling marquee bar under the top nav (no button, no click-to-open —
 * visibility is the feature). Multiple messages scroll in one loop.
 *
 * Authorization: the whole route group sits behind `role:admin`
 * middleware (EnsureRole lets superadmin through on every route), so no
 * per-method checks are needed here. Menu visibility is gated by the
 * user_menu_permissions row granted to superadmin in
 * 2026_12_27_000002_add_broadcast_messages_menu.php.
 *
 * Cache: every mutation calls BroadcastMessage::bustCache() so the ticker
 * (60s cached payload rendered on every page) reflects changes instantly.
 */
class BroadcastMessageController extends Controller
{
    public function index(Request $request)
    {
        $editing = null;

        if ($request->filled('edit')) {
            $editing = BroadcastMessage::findOrFail($request->query('edit'));
        }

        $messages = BroadcastMessage::with('branch')
            ->orderBy('sort_order')
            ->orderBy('id', 'desc')
            ->get();

        $stats = [
            'total'     => $messages->count(),
            'live'      => $messages->filter(fn ($m) => $m->statusKey() === 'live')->count(),
            'scheduled' => $messages->filter(fn ($m) => $m->statusKey() === 'scheduled')->count(),
            'paused'    => $messages->filter(fn ($m) => $m->statusKey() === 'paused')->count(),
        ];

        return view('admin.broadcast-messages.index', [
            'title'    => 'Broadcast Messages',
            'messages' => $messages,
            'stats'    => $stats,
            'editing'  => $editing,
            'types'    => BroadcastMessage::TYPES,
            'branches' => Branch::active()->orderBy('branch_name')->get(),
        ]);
    }

    /**
     * The edit link points at ?edit={id} on the index page — bookmarkable
     * and keeps the form + live preview in one place.
     */
    public function edit($id)
    {
        BroadcastMessage::findOrFail($id);

        return redirect()->route('admin.broadcast-messages.index', ['edit' => $id]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['created_by'] = auth()->id();

        BroadcastMessage::create($data);
        BroadcastMessage::bustCache();

        return redirect()
            ->route('admin.broadcast-messages.index')
            ->with('success', 'Message published — it is now scrolling on every user\'s screen.');
    }

    public function update(Request $request, $id)
    {
        $message = BroadcastMessage::findOrFail($id);
        $message->update($this->validated($request));
        BroadcastMessage::bustCache();

        return redirect()
            ->route('admin.broadcast-messages.index')
            ->with('success', 'Message updated.');
    }

    public function toggle($id)
    {
        $message = BroadcastMessage::findOrFail($id);
        $message->update(['is_active' => ! $message->is_active]);
        BroadcastMessage::bustCache();

        return back()->with(
            'success',
            $message->is_active ? 'Message is live on the ticker again.' : 'Message paused — it no longer scrolls anywhere.'
        );
    }

    public function destroy($id)
    {
        BroadcastMessage::findOrFail($id)->delete();
        BroadcastMessage::bustCache();

        return back()->with('success', 'Message deleted.');
    }

    /**
     * Shared validation for store/update. starts_at/ends_at are plain
     * dates (past starts allowed — admins backdate edits); ends_at only
     * has to be after starts_at when BOTH are provided.
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'message'    => ['required', 'string', 'max:300'],
            'type'       => ['required', 'in:announcement,info,success,warning,danger'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'starts_at'  => ['nullable', 'date'],
            'ends_at'    => [
                'nullable', 'date',
                function ($attribute, $value, $fail) use ($request) {
                    $start = $request->input('starts_at');
                    if ($start && $value && strtotime($value) <= strtotime($start)) {
                        $fail('The end time must be after the start time.');
                    }
                },
            ],
            'branch_id'  => ['nullable', 'integer', 'exists:branches,id'],
        ]);

        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['branch_id']  = $data['branch_id'] ?? null;
        $data['starts_at']  = $data['starts_at'] ?? null;
        $data['ends_at']    = $data['ends_at'] ?? null;

        return $data;
    }
}
