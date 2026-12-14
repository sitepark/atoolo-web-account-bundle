<?php

declare(strict_types=1);

namespace Atoolo\WebAccount\Dto;

/**
 * @codeCoverageIgnore
 */
class PasswordRejectedError
{
    /**
     * @param list<PasswordRuleViolation> $violations every broken rule
     */
    public function __construct(
        public readonly string $message,
        public readonly array $violations,
    ) {}
}
