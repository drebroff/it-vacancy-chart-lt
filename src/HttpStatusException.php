<?php

declare(strict_types=1);

namespace CvbankasChart;

use RuntimeException;

final class HttpStatusException extends RuntimeException
{
    public function __construct(
        public readonly int $statusCode,
        public readonly string $url,
        public readonly string $location = '',
    ) {
        parent::__construct('HTTP '.$statusCode.' while fetching '.$url);
    }
}
