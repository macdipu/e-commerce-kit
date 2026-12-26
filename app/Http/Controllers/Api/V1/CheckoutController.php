<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\CustomerApi\AppCheckout;
use App\Domain\CustomerApi\Present;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** From cart to order. All rules are in AppCheckout. */
class CheckoutController extends Controller
{
    public function __construct(private AppCheckout $checkout) {}

    public function quote(Request $request): JsonResponse
    {
        return response()->json(['quote' => $this->checkout->quote($request->all(), (string) $request->ip())]);
    }

    public function place(Request $request): JsonResponse
    {
        $placed = $this->checkout->place($request->all(), $request);

        return response()->json(['order' => Present::order($placed['order'])], $placed['repeated'] ? 200 : 201);
    }

    public function verify(Request $request): JsonResponse
    {
        $in = $request->validate(['phone' => ['required', 'string', 'max:20'], 'code' => ['required', 'digits:6']], attributes: ['phone' => __('mobile number'), 'code' => __('code')]);
        $this->checkout->verify($in['phone'], (string) $in['code']);

        return response()->json(['verified' => true]);
    }
}
