<?php

declare(strict_types=1);

namespace Atoolo\WebAccount\Exception;

use Atoolo\WebAccount\Dto\CodeVerificationFailedError;
use Atoolo\WebAccount\Dto\CodeVerificationFailureReason;
use Atoolo\WebAccount\Service\ServiceException;

/**
 * The IES did not accept a code (e.g. of a password recovery); {@see $reason} says why.
 */
class CodeVerificationFailedException extends ServiceException
{
    public function __construct(
        string $message,
        public readonly CodeVerificationFailureReason $reason,
    ) {
        parent::__construct($message);
    }

    /**
     * Creates the exception from the selection `... on CodeVerificationFailedError { message reason }`.
     * A reason this bundle does not know yet becomes NOT_FOUND: the user then starts over instead of
     * retrying a code the IES may refuse for good.
     *
     * @param array{message?: string, reason?: string} $error
     */
    public static function fromGraphQLError(array $error): self
    {
        return new self(
            $error['message'] ?? 'Code verification failed',
            CodeVerificationFailureReason::tryFrom($error['reason'] ?? '')
                ?? CodeVerificationFailureReason::NOT_FOUND,
        );
    }

    public function toError(): CodeVerificationFailedError
    {
        return new CodeVerificationFailedError($this->getMessage(), $this->reason);
    }
}
