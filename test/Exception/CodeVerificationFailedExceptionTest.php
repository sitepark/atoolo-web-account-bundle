<?php

declare(strict_types=1);

namespace Atoolo\WebAccount\Test\Exception;

use Atoolo\WebAccount\Dto\CodeVerificationFailedError;
use Atoolo\WebAccount\Dto\CodeVerificationFailureReason;
use Atoolo\WebAccount\Exception\CodeVerificationFailedException;
use Atoolo\WebAccount\Service\ServiceException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CodeVerificationFailedException::class)]
class CodeVerificationFailedExceptionTest extends TestCase
{
    public function testFromGraphQLError(): void
    {
        $e = CodeVerificationFailedException::fromGraphQLError([
            'message' => 'Too many wrong codes',
            'reason' => 'LOCKED',
        ]);

        $this->assertSame('Too many wrong codes', $e->getMessage());
        $this->assertSame(CodeVerificationFailureReason::LOCKED, $e->reason);
    }

    public function testFromGraphQLErrorWithUnknownReason(): void
    {
        $e = CodeVerificationFailedException::fromGraphQLError([
            'message' => 'Code verification failed',
            'reason' => 'SOME_FUTURE_REASON',
        ]);

        $this->assertSame(CodeVerificationFailureReason::NOT_FOUND, $e->reason);
    }

    public function testFromGraphQLErrorWithoutFields(): void
    {
        $e = CodeVerificationFailedException::fromGraphQLError([]);

        $this->assertSame('Code verification failed', $e->getMessage());
        $this->assertSame(CodeVerificationFailureReason::NOT_FOUND, $e->reason);
    }

    public function testIsServiceException(): void
    {
        $this->assertInstanceOf(
            ServiceException::class,
            new CodeVerificationFailedException('wrong code', CodeVerificationFailureReason::INVALID_CODE),
        );
    }

    public function testToError(): void
    {
        $e = new CodeVerificationFailedException('wrong code', CodeVerificationFailureReason::INVALID_CODE);

        $this->assertEquals(
            new CodeVerificationFailedError('wrong code', CodeVerificationFailureReason::INVALID_CODE),
            $e->toError(),
        );
    }
}
