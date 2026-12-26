<?php

namespace App\Domain\CustomerApi;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/** "No" to an app, with a code it can act on and a message it can show. */
class ApiRefusal extends RuntimeException implements ShouldntReport
{
    /** @param  array<string, mixed>  $extra */
    public function __construct(private int $status, private string $error, string $message, private array $extra = [])
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['error' => $this->error, 'message' => $this->getMessage()] + $this->extra, $this->status);
    }
}
