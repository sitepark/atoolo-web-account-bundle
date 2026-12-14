<?php

declare(strict_types=1);

namespace Atoolo\WebAccount\Test\GraphQL;

use Atoolo\WebAccount\Dto\CodeVerificationFailedError;
use Atoolo\WebAccount\Dto\CodeVerificationFailureReason;
use Atoolo\WebAccount\Dto\FinishPasswordRecoveryResult;
use Atoolo\WebAccount\Dto\PasswordRejectedError;
use Atoolo\WebAccount\Dto\PasswordRules;
use Atoolo\WebAccount\Dto\PasswordRuleViolation;
use Atoolo\WebAccount\Dto\StartPasswordRecoveryResult;
use Atoolo\WebAccount\Exception\CodeVerificationFailedException;
use Atoolo\WebAccount\Exception\PasswordRejectedException;
use Atoolo\WebAccount\GraphQL\Input\FinishPasswordRecoveryInput;
use Atoolo\WebAccount\GraphQL\Input\StartPasswordRecoveryInput;
use Atoolo\WebAccount\GraphQL\Password;
use Atoolo\WebAccount\Service\Password\FinishPasswordRecovery;
use Atoolo\WebAccount\Service\Password\PasswordRulesLoader;
use Atoolo\WebAccount\Service\Password\StartPasswordRecovery;
use DateTime;
use GraphQL\Type\Definition\ObjectType;
use Overblog\GraphQLBundle\Resolver\TypeResolver;
use Overblog\GraphQLBundle\Resolver\UnresolvableException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

#[CoversClass(Password::class)]
class PasswordTest extends TestCase
{
    private readonly StartPasswordRecovery&MockObject $startPasswordRecovery;

    private readonly FinishPasswordRecovery&MockObject $finishPasswordRecovery;

    private readonly PasswordRulesLoader&MockObject $passwordRulesLoader;

    private readonly Password $password;

    /**
     * @throws Exception
     */
    public function setUp(): void
    {
        $this->startPasswordRecovery = $this->createMock(StartPasswordRecovery::class);
        $this->finishPasswordRecovery = $this->createMock(FinishPasswordRecovery::class);
        $this->passwordRulesLoader = $this->createMock(PasswordRulesLoader::class);

        $this->password = new Password(
            $this->startPasswordRecovery,
            $this->finishPasswordRecovery,
            $this->passwordRulesLoader,
        );
    }

    /**
     * @throws TransportExceptionInterface
     */
    public function testStartPasswordRecovery(): void
    {
        $input = new StartPasswordRecoveryInput();
        $input->configName = 'default';
        $input->lang = 'en';
        $input->username = 'johndoe';

        $this->startPasswordRecovery
            ->expects($this->once())
            ->method('startPasswordRecovery')
            ->with($this->callback(function ($request) use ($input) {
                return $request->configName === $input->configName
                    && $request->lang === $input->lang
                    && $request->username === $input->username;
            }))
            ->willReturn(new StartPasswordRecoveryResult(
                challengeId: 'challenge-id-123',
                createAt: new DateTime('09-01-2026 08:06'),
                expiresAt: new DateTime('09-01-2026 08:36'),
            ));

        $result = $this->password->startPasswordRecovery($input);
        $expected = new StartPasswordRecoveryResult(
            challengeId: 'challenge-id-123',
            createAt: new DateTime('09-01-2026 08:06'),
            expiresAt: new DateTime('09-01-2026 08:36'),
        );

        $this->assertEquals($expected, $result, "The result should match the expected StartPasswordRecoveryResult.");
    }

    /**
     * @throws TransportExceptionInterface
     */
    public function testFinishPasswordRecovery(): void
    {
        $input = new FinishPasswordRecoveryInput();
        $input->configName = 'default';
        $input->lang = 'en';
        $input->challengeId = 'challenge-id-123';
        $input->code = 123456;
        $input->newPassword = 'newSecurePassword!';
        $this->finishPasswordRecovery
            ->expects($this->once())
            ->method('finishPasswordRecovery')
            ->with($this->callback(function ($request) use ($input) {
                return $request->configName === $input->configName
                    && $request->lang === $input->lang
                    && $request->challengeId === $input->challengeId
                    && $request->code === $input->code
                    && $request->newPassword === $input->newPassword;
            }))
            ->willReturn(new FinishPasswordRecoveryResult(true));
        $result = $this->password->finishPasswordRecovery($input);
        $this->assertEquals(new FinishPasswordRecoveryResult(true), $result);
    }

    /**
     * @throws TransportExceptionInterface
     */
    public function testFinishPasswordRecoveryWithRejectedPassword(): void
    {
        $input = new FinishPasswordRecoveryInput();
        $input->configName = 'default';
        $input->lang = 'en';
        $input->challengeId = 'challenge-id-123';
        $input->code = 123456;
        $input->newPassword = 'short';
        $violations = [PasswordRuleViolation::TOO_SHORT, PasswordRuleViolation::TOO_FEW_DIGITS];
        $this->finishPasswordRecovery
            ->method('finishPasswordRecovery')
            ->willThrowException(new PasswordRejectedException('Password rejected', $violations));

        $result = $this->password->finishPasswordRecovery($input);

        $this->assertEquals(new PasswordRejectedError('Password rejected', $violations), $result);
    }

    /**
     * @throws TransportExceptionInterface
     */
    public function testFinishPasswordRecoveryWithFailedCodeVerification(): void
    {
        $input = new FinishPasswordRecoveryInput();
        $input->configName = 'default';
        $input->lang = 'en';
        $input->challengeId = 'challenge-id-123';
        $input->code = 123456;
        $input->newPassword = 'newSecurePassword!';
        $this->finishPasswordRecovery
            ->method('finishPasswordRecovery')
            ->willThrowException(
                new CodeVerificationFailedException('locked', CodeVerificationFailureReason::LOCKED),
            );

        $result = $this->password->finishPasswordRecovery($input);

        $this->assertEquals(
            new CodeVerificationFailedError('locked', CodeVerificationFailureReason::LOCKED),
            $result,
        );
    }

    /**
     * @throws TransportExceptionInterface
     */
    public function testPasswordRules(): void
    {
        $rules = new PasswordRules(15, 0, 0, 0, 0);
        $this->passwordRulesLoader
            ->expects($this->once())
            ->method('load')
            ->willReturn($rules);

        $this->assertSame($rules, $this->password->passwordRules());
    }

    public function testMapFinishPasswordRecoveryTypeForResult(): void
    {
        $type = new ObjectType(['name' => 'FinishPasswordRecoveryResult', 'fields' => []]);
        $typeResolver = $this->createMock(TypeResolver::class);
        $typeResolver
            ->expects($this->once())
            ->method('resolve')
            ->with('FinishPasswordRecoveryResult')
            ->willReturn($type);

        $this->assertSame(
            $type,
            $this->password->mapFinishPasswordRecoveryType(new FinishPasswordRecoveryResult(true), $typeResolver),
        );
    }

    public function testMapFinishPasswordRecoveryTypeForPasswordRejectedError(): void
    {
        $type = new ObjectType(['name' => 'PasswordRejectedError', 'fields' => []]);
        $typeResolver = $this->createMock(TypeResolver::class);
        $typeResolver
            ->expects($this->once())
            ->method('resolve')
            ->with('PasswordRejectedError')
            ->willReturn($type);

        $this->assertSame(
            $type,
            $this->password->mapFinishPasswordRecoveryType(new PasswordRejectedError('rejected', []), $typeResolver),
        );
    }

    public function testMapFinishPasswordRecoveryTypeForCodeVerificationFailedError(): void
    {
        $type = new ObjectType(['name' => 'CodeVerificationFailedError', 'fields' => []]);
        $typeResolver = $this->createMock(TypeResolver::class);
        $typeResolver
            ->expects($this->once())
            ->method('resolve')
            ->with('CodeVerificationFailedError')
            ->willReturn($type);

        $this->assertSame(
            $type,
            $this->password->mapFinishPasswordRecoveryType(
                new CodeVerificationFailedError('wrong code', CodeVerificationFailureReason::INVALID_CODE),
                $typeResolver,
            ),
        );
    }

    public function testMapFinishPasswordRecoveryTypeThrowsUnresolvableException(): void
    {
        $this->expectException(UnresolvableException::class);
        $this->password->mapFinishPasswordRecoveryType(new \stdClass(), $this->createMock(TypeResolver::class));
    }

    public function testGetAliases(): void
    {
        $this->assertSame(
            ['mapFinishPasswordRecoveryType' => 'map_finish_password_recovery_type'],
            Password::getAliases(),
        );
    }
}
