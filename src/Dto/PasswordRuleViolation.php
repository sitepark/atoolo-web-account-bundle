<?php

declare(strict_types=1);

namespace Atoolo\WebAccount\Dto;

/**
 * A password rule that a new password breaks, as the IES reports it in `PasswordRejectedError.violations`.
 * The required numbers are in {@see PasswordRules}.
 */
enum PasswordRuleViolation: string
{
    case TOO_SHORT = 'TOO_SHORT';
    case TOO_FEW_UPPERCASE = 'TOO_FEW_UPPERCASE';
    case TOO_FEW_LOWERCASE = 'TOO_FEW_LOWERCASE';
    case TOO_FEW_DIGITS = 'TOO_FEW_DIGITS';
    case TOO_FEW_SPECIAL = 'TOO_FEW_SPECIAL';
    case PATTERN_MISMATCH = 'PATTERN_MISMATCH';
    case EQUALS_LOGIN = 'EQUALS_LOGIN';
    case EQUALS_CURRENT_PASSWORD = 'EQUALS_CURRENT_PASSWORD';
}
