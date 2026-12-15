<?php

namespace App\Http\Controllers\Agents;

use App\Domain\Agents\AgentDetector;
use App\Domain\Agents\AgentShop;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The shop as an MCP server (Model Context Protocol, "streamable HTTP" without streaming):
 * assistants such as Claude or ChatGPT can add https://<shop>/agent/mcp as a connector and
 * get the same tools as the ordering API (search_products, get_quote, place_order…).
 * Stateless: every POST is one JSON-RPC message and gets one JSON answer.
 */
class McpController extends Controller
{
    private const VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

    public function __construct(private AgentShop $shop) {}

    public function __invoke(Request $request): Response
    {
        $message = $request->json()->all();
        if (($message['jsonrpc'] ?? null) !== '2.0' || ! is_string($message['method'] ?? null)) {
            return $this->error(null, -32600, 'Send one JSON-RPC 2.0 message.');
        }
        $id = $message['id'] ?? null;
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];

        // Notifications (no id) get no answer.
        if (! array_key_exists('id', $message)) {
            return response('', 202);
        }

        return match ($message['method']) {
            'initialize' => $this->result($id, [
                'protocolVersion' => in_array($params['protocolVersion'] ?? null, self::VERSIONS, true) ? $params['protocolVersion'] : self::VERSIONS[0],
                'capabilities' => ['tools' => (object) []],
                'serverInfo' => ['name' => (string) settings('business.name', config('app.name')), 'version' => '1.0.0'],
                'instructions' => 'A Bangladeshi online shop. Prices are in BDT. Orders are cash on delivery and are real: place one only after the person has seen the total and said yes.',
            ]),
            'ping' => $this->result($id, (object) []),
            'tools/list' => $this->result($id, ['tools' => collect(OpenApi::tools())->map(fn ($t, $name) => [
                'name' => $name, 'description' => $t['description'], 'inputSchema' => $t['schema'],
                'annotations' => ['readOnlyHint' => ! in_array($name, ['place_order', 'verify_phone'], true), 'openWorldHint' => false],
            ])->values()->all()]),
            'tools/call' => $this->call($id, $params, $request),
            default => $this->error($id, -32601, 'Unknown method.'),
        };
    }

    /** @param  array<string, mixed>  $params */
    private function call(mixed $id, array $params, Request $request): JsonResponse
    {
        $name = (string) ($params['name'] ?? '');
        $in = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
        if (! isset(OpenApi::tools()[$name])) {
            return $this->error($id, -32602, 'Unknown tool.');
        }

        [$status, $data] = match ($name) {
            'shop_info' => $this->shop->info(),
            'search_products' => $this->shop->products($in),
            'get_product' => $this->shop->show((string) ($in['product'] ?? '')),
            'list_delivery_areas' => $this->shop->areas($in),
            'get_quote' => $this->shop->quote($in),
            'verify_phone' => $this->shop->verify($in, $request),
            'place_order' => $this->shop->order($in, AgentDetector::detect($request, 'mcp', is_array($in['agent'] ?? null) ? ($in['agent']['name'] ?? null) : null),
                $request, is_string($in['idempotency_key'] ?? null) ? $in['idempotency_key'] : null),
            default => [404, ['error' => 'unknown_tool']],
        };
        $data = array_filter($data, fn ($v) => $v !== null);

        return $this->result($id, [
            'content' => [['type' => 'text', 'text' => json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]],
            'structuredContent' => (object) $data,
            'isError' => $status >= 400,
        ]);
    }

    private function result(mixed $id, mixed $result): JsonResponse
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result], 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function error(mixed $id, int $code, string $message): JsonResponse
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]], $code === -32600 ? 400 : 200);
    }
}
