<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Raised when an Apify Actor lookup cannot be completed — missing credentials,
 * connection failure, insufficient balance or a non-successful HTTP response.
 */
class ApifyException extends RuntimeException {}
