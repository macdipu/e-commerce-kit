<?php

namespace App\Http\Controllers\Agents;

use App\Domain\Agents\AgentDetector;
use App\Domain\Agents\AgentShop;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Open ordering API for AI agents (ChatGPT, Claude, Gemini… acting for a real person):
 * read the catalogue, ask for a price, place a cash-on-delivery order.
 * No key is needed, exactly like the public checkout page; the same limits and fraud
 * checks apply (App\Domain\Agents\AgentShop). Described for programs at /agent/v1/openapi.json.
 */
class AgentApiController extends Controller
{
    public function __construct(private AgentShop $shop) {}

    public function info(): JsonResponse
    {
        return $this->answer($this->shop->info());
    }

    public function products(Request $request): JsonResponse
    {
        return $this->answer($this->shop->products($request->query()));
    }

    public function product(string $slug): JsonResponse
    {
        return $this->answer($this->shop->show($slug));
    }

    public function areas(Request $request): JsonResponse
    {
        return $this->answer($this->shop->areas($request->query()));
    }

    public function quote(Request $request): JsonResponse
    {
        return $this->answer($this->shop->quote((array) $request->json()->all()));
    }

    public function order(Request $request): JsonResponse
    {
        $in = (array) $request->json()->all();
        $agent = AgentDetector::detect($request, 'api', is_array($in['agent'] ?? null) ? ($in['agent']['name'] ?? null) : null);

        return $this->answer($this->shop->order($in, $agent, $request, $request->header('Idempotency-Key')));
    }

    public function verify(Request $request): JsonResponse
    {
        return $this->answer($this->shop->verify((array) $request->json()->all(), $request));
    }

    public function openapi(): JsonResponse
    {
        return response()->json(OpenApi::document(), 200, ['Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** @param  array{0: int, 1: array<string, mixed>}  $result */
    private function answer(array $result): JsonResponse
    {
        return response()->json(array_filter($result[1], fn ($v) => $v !== null), $result[0], ['X-Robots-Tag' => 'noindex'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
