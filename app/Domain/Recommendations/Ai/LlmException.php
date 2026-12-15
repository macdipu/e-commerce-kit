<?php

namespace App\Domain\Recommendations\Ai;

use RuntimeException;

/** The AI provider failed or declined; the assistant falls back to plain search results. */
class LlmException extends RuntimeException {}
