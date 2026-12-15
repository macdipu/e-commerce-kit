<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Access\Permission as P;
use App\Domain\Landing\LandingDraft;
use App\Domain\Landing\LandingTemplates;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Support\Money;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Previews for staff who manage landing pages (route permission + checked again here):
 * a template with a sample product, and the live preview inside the builder, which shows
 * the unsaved edits of the person editing. Nothing is counted and no pixels load.
 */
class LandingPreviewController extends Controller
{
    public function template(Request $request, string $template): View
    {
        Gate::authorize(P::ManageLandingPages->value);
        abort_unless(LandingTemplates::exists($template), 404);

        return view('landing.show', ['page' => LandingDraft::template($template), 'preview' => true, 'builder' => false, 'templatePreview' => true]);
    }

    public function draft(Request $request, LandingPage $landingPage): View
    {
        Gate::authorize(P::ManageLandingPages->value);
        $state = LandingDraft::recall((int) $request->user()->id, $landingPage->id);
        if ($state === null) {
            // No unsaved edits (yet): show the saved page.
            $landingPage->load(['sections', 'products.product.primaryImage', 'products.product.images', 'products.variant']);
            $state = [
                'title' => $landingPage->title, 'slug' => $landingPage->slug, 'settings' => (array) $landingPage->settings,
                'sections' => $landingPage->sections->map(fn ($s) => ['type' => $s->type, 'data' => (array) $s->data, 'is_visible' => $s->is_visible])->all(),
                'products' => $landingPage->products->map(fn ($p) => ['product_id' => $p->product_id, 'variant_id' => $p->product_variant_id, 'offer_price' => Money::toInput($p->offer_price), 'label' => $p->label, 'default_quantity' => $p->default_quantity, 'is_preselected' => $p->is_preselected])->all(),
            ];
        }

        return view('landing.show', ['page' => LandingDraft::page($state), 'preview' => true, 'builder' => true]);
    }
}
