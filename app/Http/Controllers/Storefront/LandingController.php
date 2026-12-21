<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Access\Permission as P;
use App\Domain\Landing\Models\LandingPage;
use App\Http\Controllers\Controller;
use App\Http\Middleware\CountStoreVisit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class LandingController extends Controller
{
    public function show(Request $request, string $landingPage): View
    {
        $page = LandingPage::query()->where('slug', $landingPage)->firstOrFail();

        $preview = ! $page->isLive();
        if ($preview) {
            // Drafts and scheduled pages: only staff who manage landing pages may preview.
            abort_unless($request->user()?->can(P::ManageLandingPages->value), 404);
        } elseif ($this->countsAsVisit($request) && ! $request->session()->has('landing_viewed.'.$page->id)) {
            // One visit per browser session; no personal data is stored, only the number.
            $request->session()->put('landing_viewed.'.$page->id, true);
            LandingPage::query()->whereKey($page->id)->increment('views');
        }

        $page->load([
            'sections' => fn ($q) => $q->where('is_visible', true),
            'products.product.primaryImage', 'products.product.images', 'products.variant', 'design',
        ]);

        return view('landing.show', [
            'page' => $page,
            'preview' => $preview,
            // Staff see empty photo places of an own design as labelled boxes; shoppers never do.
            'showSlots' => $preview || ($request->boolean('slots') && (bool) $request->user()?->can(P::ManageLandingPages->value)),
        ]);
    }

    /** Real shoppers only: no crawlers or link previews, no signed-in staff, no prefetch. */
    private function countsAsVisit(Request $request): bool
    {
        return ! $request->prefetch()
            && $request->user() === null
            && ! CountStoreVisit::isBot($request->userAgent());
    }
}
