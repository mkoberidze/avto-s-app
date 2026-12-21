<?php

namespace App\Services\Catalog;

use RuntimeException;

/**
 * A catalog feed could not be fetched or was not a non-empty JSON list.
 */
class FeedException extends RuntimeException
{
    public const UNREADABLE = 'unreadable';

    public const REQUEST_FAILED = 'request_failed';

    public const HTTP_STATUS = 'http_status';

    public const INVALID = 'invalid';

    public const MISCONFIGURED = 'misconfigured';

    public function __construct(
        public readonly string $kind,
        string $detail,
        public readonly ?int $httpStatus = null,
        public readonly ?int $responseBytes = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($detail, 0, $previous);
    }
}
