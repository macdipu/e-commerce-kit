<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Content\Models\Page;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

class PageController extends Controller
{
    public function show(string $slug): View
    {
        $page = Page::query()->published()->where('slug', $slug)->firstOrFail();

        return view('storefront.page', ['page' => $page]);
    }
}
