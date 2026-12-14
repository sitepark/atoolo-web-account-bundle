<?php

declare(strict_types=1);

namespace Atoolo\WebAccount\Dto;

/**
 * The rules every new password must follow, as configured in the IES. A `min*` value of 0 means
 * the character class is not required.
 *
 * @codeCoverageIgnore
 */
class PasswordRules
{
    public function __construct(
        public readonly int $minLength,
        public readonly int $minUppercase,
        public readonly int $minLowercase,
        public readonly int $minDigits,
        public readonly int $minSpecial,
        public readonly ?string $pattern = null,
        public readonly ?string $patternText = null,
    ) {}
}
