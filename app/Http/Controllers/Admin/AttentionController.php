<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Reports\Attention;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Read state of the top bar bell ("Needs your attention").
 *
 * Each item needs its own permission (Attention::definitions), so these routes check it here:
 * a staff member can only mark or open items they are allowed to see (404 otherwise, so the
 * list of items is not revealed). Marking read never changes the work itself, only the dot.
 */
class AttentionController extends Controller
{
    /** Mark every item this person can see as read. */
    public function readAll(Request $request): RedirectResponse|JsonResponse
    {
        Attention::for($request->user())->markRead();

        return $this->done($request);
    }

    /** Mark one item as read. */
    public function read(Request $request, string $key): RedirectResponse|JsonResponse
    {
        $attention = Attention::for($request->user());
        abort_unless($attention->canSee($key), 404);
        $attention->markRead($key);

        return $this->done($request);
    }

    /** Open an item: mark it read, then go to the list it points to. */
    public function open(Request $request, string $key): RedirectResponse
    {
        $attention = Attention::for($request->user());
        abort_unless($attention->canSee($key), 404);
        $attention->markRead($key);
        $def = Attention::definitions()[$key];

        return redirect()->route($def['route'], $def['params']);
    }

    private function done(Request $request): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            $attention = Attention::for($request->user());

            return response()->json(['unread' => $attention->unread(), 'unread_count' => $attention->unreadCount()]);
        }

        return back();
    }
}
