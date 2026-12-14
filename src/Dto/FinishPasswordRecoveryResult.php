<?php

declare(strict_types=1);

namespace Atoolo\WebAccount\Dto;

/**
 * @codeCoverageIgnore
 */
class FinishPasswordRecoveryResult
{
    public function __construct(
        public readonly bool $recovered,
    ) {}
}
