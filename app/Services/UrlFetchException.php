<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Raised when a URL cannot be read (Jina Reader) — invalid URL, connection
 * failure or a non-successful HTTP response.
 */
class UrlFetchException extends RuntimeException {}
