<?php

declare(strict_types=1);

namespace Atoolo\WebAccount\Dto;

/**
 * Why a code (e.g. of a password recovery) could not be verified, as the IES reports it in
 * `CodeVerificationFailedError.reason`.
 */
enum CodeVerificationFailureReason: string
{
    /** The code is wrong; further attempts are allowed. */
    case INVALID_CODE = 'INVALID_CODE';
    /** Too many wrong codes: every code is refused, the right one too, until the code expires. */
    case LOCKED = 'LOCKED';
    /** The code has expired; a new one must be requested. */
    case EXPIRED = 'EXPIRED';
    /** The code is unknown, e.g. already used, expired and removed, or of another user. */
    case NOT_FOUND = 'NOT_FOUND';
}
