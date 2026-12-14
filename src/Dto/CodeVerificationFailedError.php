<?php

declare(strict_types=1);

namespace Atoolo\WebAccount\Dto;

/**
 * @codeCoverageIgnore
 */
class CodeVerificationFailedError
{
    public function __construct(
        public readonly string $message,
        public readonly CodeVerificationFailureReason $reason,
    ) {}
}
