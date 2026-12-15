<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Payments\Gateways\MockGateway;
use App\Domain\Payments\Models\Payment;
use App\Domain\Settings\AppMode;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The fake "bank page" of the demo payment gateway. Demo mode only. */
class DemoPaymentController extends Controller
{
    public function show(string $attempt): View
    {
        abort_unless(AppMode::isDemo(), 404);
        $payment = Payment::query()->where('gateway', 'mock')->where('attempt_id', $attempt)->with('order')->firstOrFail();

        return view('storefront.demo-payment', ['payment' => $payment]);
    }

    public function decide(Request $request, string $attempt): RedirectResponse
    {
        abort_unless(AppMode::isDemo(), 404);
        $return = MockGateway::decide($attempt, $request->input('result') === 'pay');
        abort_if($return === null, 404);

        return redirect()->to($return);
    }
}
