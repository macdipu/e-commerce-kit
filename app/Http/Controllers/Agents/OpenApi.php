<?php

namespace App\Http\Controllers\Agents;

/**
 * The ordering API described for programs (OpenAPI 3.1) and the same actions as MCP tools.
 * One list of inputs feeds both, so the API document and the MCP tools never disagree.
 */
final class OpenApi
{
    private const ITEMS = [
        'type' => 'array', 'minItems' => 1, 'maxItems' => 30,
        'description' => 'What to buy.',
        'items' => [
            'type' => 'object', 'required' => ['product'],
            'properties' => [
                'product' => ['type' => 'string', 'description' => 'The product slug from the product list.'],
                'variant_id' => ['type' => 'integer', 'description' => 'Needed when the product has options (needs_variant is true).'],
                'quantity' => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                'answers' => ['type' => 'object', 'description' => 'Answers to the product\'s own questions (questions in get_product), by question id: {"12": "Rahim"}, or a list for "a list of choices": {"13": ["Extra cheese"]}. choice_prices are added to the price of each unit. For a service with booking_times: {"booking": "<booking key>"}.'],
            ],
        ],
    ];

    /** @return array<string, array{description: string, schema: array<string, mixed>}> */
    public static function tools(): array
    {
        return [
            'shop_info' => [
                'description' => 'Who the shop is, how payment works (cash on delivery or online payment, prices in the shop currency) and whether agents may place orders.',
                'schema' => ['type' => 'object', 'properties' => (object) []],
            ],
            'search_products' => [
                'description' => 'Search or list the shop\'s products with prices, stock and options. Without q it lists best sellers and the categories.',
                'schema' => ['type' => 'object', 'properties' => [
                    'q' => ['type' => 'string', 'description' => 'Search words.'],
                    'category' => ['type' => 'string', 'description' => 'A category slug.'],
                    'page' => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                ]],
            ],
            'get_product' => [
                'description' => 'Full details of one product: description, price, stock, options (variant_id values), rating.',
                'schema' => ['type' => 'object', 'required' => ['product'], 'properties' => ['product' => ['type' => 'string', 'description' => 'The product slug.']]],
            ],
            'list_delivery_areas' => [
                'description' => 'Delivery areas the shop serves, with the district_id an order needs. Send district_id to get that area\'s sub-areas.',
                'schema' => ['type' => 'object', 'properties' => ['district_id' => ['type' => 'integer']]],
            ],
            'get_quote' => [
                'description' => 'The exact cost of an order (items, discount, delivery charge, total in the shop currency). Saves nothing. Show this total to the person before ordering.',
                'schema' => ['type' => 'object', 'required' => ['items'], 'properties' => ['items' => self::ITEMS, 'district_id' => ['type' => 'integer'], 'thana_id' => ['type' => 'integer']]],
            ],
            'place_order' => [
                'description' => 'Place a real cash-on-delivery order for a real person who asked for it. Only call this after the person has seen the products and the total and said yes. The shop may phone the customer to confirm. If the answer is "verification_required", ask the person for the SMS code, call verify_phone, then call place_order again with the same idempotency_key.',
                'schema' => ['type' => 'object', 'required' => ['items', 'customer', 'customer_confirmed'], 'properties' => [
                    'items' => self::ITEMS,
                    'customer' => ['type' => 'object', 'required' => ['name', 'phone', 'address'], 'properties' => [
                        'name' => ['type' => 'string', 'description' => 'Full name of the person receiving the parcel.'],
                        'phone' => ['type' => 'string', 'description' => 'Their mobile number, e.g. 01XXXXXXXXX (from abroad: with the country code). The shop calls this number.'],
                        'address' => ['type' => 'string', 'description' => 'House, road, area: the full delivery address.'],
                        'district_id' => ['type' => 'integer', 'description' => 'From list_delivery_areas.'],
                        'thana_id' => ['type' => 'integer'],
                        'email' => ['type' => 'string'],
                        'note' => ['type' => 'string', 'description' => 'A note for the shop, e.g. gift wrapping or delivery time.'],
                    ]],
                    'age_confirmed' => ['type' => 'boolean', 'description' => 'Needed for products with min_age: true only after the person said they are old enough.'],
                    'answers' => ['type' => 'object', 'description' => 'Answers to order_questions from shop_info, by question id.'],
                    'customer_confirmed' => ['type' => 'boolean', 'description' => 'true only when the person approved this exact order and total.'],
                    'agent' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string', 'description' => 'Your assistant\'s name, e.g. ChatGPT, Claude, Gemini. Shown to the shop.']]],
                    'idempotency_key' => ['type' => 'string', 'description' => 'Any unique text for this order. Sending it again never orders twice.'],
                ]],
            ],
            'verify_phone' => [
                'description' => 'Confirm the customer\'s phone with the 6-digit SMS code they received, when place_order asked for it.',
                'schema' => ['type' => 'object', 'required' => ['phone', 'code'], 'properties' => ['phone' => ['type' => 'string'], 'code' => ['type' => 'string', 'pattern' => '^\d{6}$']]],
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function document(): array
    {
        $tools = self::tools();
        $json = fn (array $schema) => ['required' => true, 'content' => ['application/json' => ['schema' => $schema]]];
        $ok = ['200' => ['description' => 'OK', 'content' => ['application/json' => ['schema' => ['type' => 'object']]]]];
        $query = fn (string $tool) => collect($tools[$tool]['schema']['properties'])->map(fn ($s, $name) => ['name' => $name, 'in' => 'query', 'required' => false, 'schema' => $s])->values()->all();
        $orderSchema = $tools['place_order']['schema'];
        unset($orderSchema['properties']['idempotency_key']);

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => settings('business.name', config('app.name')).' — ordering API for AI agents',
                'version' => '1.0.0',
                'description' => 'Read the catalogue and place cash-on-delivery orders for a real person. Prices are in the shop currency. No key is needed. The server decides every price, discount, delivery charge and stock level. Orders are checked for fraud and the shop may phone the customer before sending. Never order without the person\'s clear yes.',
            ],
            'servers' => [['url' => url('/')]],
            'paths' => [
                '/agent/v1' => ['get' => ['operationId' => 'shop_info', 'summary' => $tools['shop_info']['description'], 'responses' => $ok]],
                '/agent/v1/products' => ['get' => ['operationId' => 'search_products', 'summary' => $tools['search_products']['description'], 'parameters' => $query('search_products'), 'responses' => $ok]],
                '/agent/v1/products/{product}' => ['get' => ['operationId' => 'get_product', 'summary' => $tools['get_product']['description'],
                    'parameters' => [['name' => 'product', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]], 'responses' => $ok + ['404' => ['description' => 'No such product']]]],
                '/agent/v1/areas' => ['get' => ['operationId' => 'list_delivery_areas', 'summary' => $tools['list_delivery_areas']['description'], 'parameters' => $query('list_delivery_areas'), 'responses' => $ok]],
                '/agent/v1/quote' => ['post' => ['operationId' => 'get_quote', 'summary' => $tools['get_quote']['description'], 'requestBody' => $json($tools['get_quote']['schema']), 'responses' => $ok + ['422' => ['description' => 'Something is wrong with the items']]]],
                '/agent/v1/orders' => ['post' => ['operationId' => 'place_order', 'summary' => $tools['place_order']['description'],
                    'parameters' => [['name' => 'Idempotency-Key', 'in' => 'header', 'required' => false, 'schema' => ['type' => 'string'], 'description' => 'Any unique text for this order. Sending it again never orders twice.']],
                    'requestBody' => $json($orderSchema),
                    'responses' => [
                        '201' => ['description' => 'Order placed: order_number, total, order_page'],
                        '202' => ['description' => 'verification_required: an SMS code was sent to the customer; verify it, then send the order again'],
                        '409' => ['description' => 'payment_required: cash on delivery is not possible (also for pre-orders), the person must order on the website'],
                        '422' => ['description' => 'Something is wrong with the order (message says what)'],
                        '429' => ['description' => 'Too many orders from this connection or phone number'],
                    ]]],
                '/agent/v1/orders/verify' => ['post' => ['operationId' => 'verify_phone', 'summary' => $tools['verify_phone']['description'], 'requestBody' => $json($tools['verify_phone']['schema']), 'responses' => $ok + ['422' => ['description' => 'Wrong or expired code']]]],
            ],
        ];
    }
}
