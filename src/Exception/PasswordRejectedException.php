<?php

declare(strict_types=1);

namespace Atoolo\WebAccount\Exception;

use Atoolo\WebAccount\Dto\PasswordRejectedError;
use Atoolo\WebAccount\Dto\PasswordRuleViolation;
use Exception;

/**
 * The IES rejected a new password because it breaks password rules; nothing was stored.
 * Thrown by every service that sets a password (password recovery, registration).
 */
class PasswordRejectedException extends Exception
{
    /**
     * @param list<PasswordRuleViolation> $violations
     */
    public function __construct(
        string $message,
        public readonly array $violations,
    ) {
        parent::__construct($message);
    }

    /**
     * Creates the exception from the selection `... on PasswordRejectedError { message violations }`.
     * Violations this bundle does not know yet are left out; the message still describes them.
     *
     * @param array{message?: string, violations?: list<string>} $error
     */
    public static function fromGraphQLError(array $error): self
    {
        $violations = [];
        foreach ($error['violations'] ?? [] as $violation) {
            $known = PasswordRuleViolation::tryFrom($violation);
            if ($known !== null) {
                $violations[] = $known;
            }
        }
        return new self($error['message'] ?? 'Password rejected', $violations);
    }

    public function toError(): PasswordRejectedError
    {
        return new PasswordRejectedError($this->getMessage(), $this->violations);
    }
}
