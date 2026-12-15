<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Raised when a web search provider (Tavily) cannot answer a query — missing
 * credentials, connection failure or a non-successful HTTP response.
 */
class WebSearchException extends RuntimeException {}
