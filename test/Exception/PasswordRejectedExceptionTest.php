<?php

declare(strict_types=1);

namespace Atoolo\WebAccount\Test\Exception;

use Atoolo\WebAccount\Dto\PasswordRejectedError;
use Atoolo\WebAccount\Dto\PasswordRuleViolation;
use Atoolo\WebAccount\Exception\PasswordRejectedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PasswordRejectedException::class)]
class PasswordRejectedExceptionTest extends TestCase
{
    public function testFromGraphQLError(): void
    {
        $e = PasswordRejectedException::fromGraphQLError([
            'message' => 'The password breaks 2 rules',
            'violations' => ['TOO_SHORT', 'TOO_FEW_UPPERCASE'],
        ]);

        $this->assertSame('The password breaks 2 rules', $e->getMessage());
        $this->assertSame(
            [PasswordRuleViolation::TOO_SHORT, PasswordRuleViolation::TOO_FEW_UPPERCASE],
            $e->violations,
        );
    }

    public function testFromGraphQLErrorSkipsUnknownViolations(): void
    {
        $e = PasswordRejectedException::fromGraphQLError([
            'message' => 'Password rejected',
            'violations' => ['TOO_SHORT', 'SOME_FUTURE_RULE'],
        ]);

        $this->assertSame([PasswordRuleViolation::TOO_SHORT], $e->violations);
    }

    public function testFromGraphQLErrorWithoutFields(): void
    {
        $e = PasswordRejectedException::fromGraphQLError([]);

        $this->assertSame('Password rejected', $e->getMessage());
        $this->assertSame([], $e->violations);
    }

    public function testToError(): void
    {
        $e = new PasswordRejectedException('Password rejected', [PasswordRuleViolation::EQUALS_LOGIN]);

        $this->assertEquals(
            new PasswordRejectedError('Password rejected', [PasswordRuleViolation::EQUALS_LOGIN]),
            $e->toError(),
        );
    }
}
