<?php

declare(strict_types=1);

namespace Atoolo\WebAccount\Test\Service\Password;

use Atoolo\WebAccount\Dto\Config\EmailConfiguration;
use Atoolo\WebAccount\Dto\Config\RegistrationConfiguration;
use Atoolo\WebAccount\Dto\Config\WebAccountConfiguration;
use Atoolo\WebAccount\Dto\CodeVerificationFailureReason;
use Atoolo\WebAccount\Dto\FinishPasswordRecoveryRequest;
use Atoolo\WebAccount\Dto\FinishPasswordRecoveryResult;
use Atoolo\WebAccount\Dto\PasswordRuleViolation;
use Atoolo\WebAccount\Exception\CodeVerificationFailedException;
use Atoolo\WebAccount\Exception\PasswordRejectedException;
use Atoolo\WebAccount\Exception\RateLimitExceededException;
use Atoolo\WebAccount\Service\ConfigurationLoader;
use Atoolo\WebAccount\Service\GraphQLClient;
use Atoolo\WebAccount\Service\Password\FinishPasswordRecovery;
use Atoolo\WebAccount\Service\RateLimit\RateLimitedOperation;
use Atoolo\WebAccount\Service\RateLimit\RequestRateLimiter;
use Atoolo\WebAccount\Service\ServiceException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

#[CoversClass(FinishPasswordRecovery::class)]
class FinishPasswordRecoveryTest extends TestCase
{
    private readonly GraphQLClient&MockObject $graphQLClient;

    private readonly ConfigurationLoader&MockObject $configurationLoader;

    private readonly RequestRateLimiter&MockObject $rateLimiter;

    private readonly FinishPasswordRecovery $finishPasswordRecovery;

    private static function createTestConfig(): WebAccountConfiguration
    {
        return new WebAccountConfiguration(
            name: 'test',
            apiKey: 'test-api-key',
            registration: new RegistrationConfiguration(['ROLE_USER']),
            email: new EmailConfiguration(
                theme: 'default',
                from: new Address('noreply@example.com', 'Example'),
                replyTo: new Address('support@example.com', 'Support'),
            ),
            signedConfig: 'signed-config',
        );
    }

    protected function setUp(): void
    {
        $this->graphQLClient = $this->createMock(GraphQLClient::class);
        $this->configurationLoader = $this->createMock(ConfigurationLoader::class);
        $this->rateLimiter = $this->createMock(RequestRateLimiter::class);

        $this->finishPasswordRecovery = new FinishPasswordRecovery(
            $this->graphQLClient,
            $this->configurationLoader,
            $this->rateLimiter,
        );
    }

    /**
     * @throws TransportExceptionInterface
     */
    public function testFinishPasswordRecovery(): void
    {
        $request = new FinishPasswordRecoveryRequest(
            configName: 'test',
            lang: 'en',
            challengeId: 'challenge-id-123',
            code: 123456,
            newPassword: 'NewSecurePassword123!',
        );

        $config = self::createTestConfig();

        $this->configurationLoader
            ->expects($this->once())
            ->method('load')
            ->with('test')
            ->willReturn($config);

        $this->graphQLClient
            ->expects($this->once())
            ->method('request')
            ->with(
                $this->logicalAnd(
                    $this->stringContains('mutation finishPasswordRecovery'),
                    $this->stringContains('__typename'),
                    $this->stringContains('... on CodeVerificationFailedError'),
                    $this->stringContains('reason'),
                    $this->stringContains('... on PasswordRejectedError'),
                ),
                $this->callback(function ($variables) {
                    return $variables['input']['challengeId'] === 'challenge-id-123'
                        && $variables['input']['code'] === 123456
                        && $variables['input']['newPassword'] === 'NewSecurePassword123!'
                        && $variables['input']['lang'] === 'en'
                        && $variables['input']['signedConfig'] === 'signed-config'
                        && !isset($variables['input']['emailParameters']);
                }),
                'test-api-key',
                $this->anything(),
                $this->callback(function ($errorCallback) {
                    return $errorCallback('', '', []) === null;
                }),
            )
            ->willReturnCallback(fn($query, $variables, $token, $responseMapper) => $responseMapper(
                self::response(['__typename' => 'WebAccountFinishPasswordRecoveryResult', 'recovered' => true]),
            ));

        $result = $this->finishPasswordRecovery->finishPasswordRecovery($request);

        $this->assertEquals(new FinishPasswordRecoveryResult(true), $result);
    }

    public function testFinishPasswordRecoveryWithoutRecoveredField(): void
    {
        $this->givenResponse(['__typename' => 'WebAccountFinishPasswordRecoveryResult']);

        $result = $this->finishPasswordRecovery->finishPasswordRecovery(self::createRequest());

        $this->assertEquals(new FinishPasswordRecoveryResult(false), $result);
    }

    public function testFinishPasswordRecoveryWithWrongCode(): void
    {
        $this->givenResponse([
            '__typename' => 'CodeVerificationFailedError',
            'message' => 'wrong code',
            'reason' => 'EXPIRED',
        ]);

        try {
            $this->finishPasswordRecovery->finishPasswordRecovery(self::createRequest());
            $this->fail('CodeVerificationFailedException expected');
        } catch (CodeVerificationFailedException $e) {
            $this->assertSame('wrong code', $e->getMessage());
            $this->assertSame(CodeVerificationFailureReason::EXPIRED, $e->reason);
        }
    }

    public function testFinishPasswordRecoveryWithRejectedPassword(): void
    {
        $this->givenResponse([
            '__typename' => 'PasswordRejectedError',
            'message' => 'Password rejected',
            'violations' => ['TOO_SHORT', 'TOO_FEW_DIGITS', 'EQUALS_LOGIN'],
        ]);

        try {
            $this->finishPasswordRecovery->finishPasswordRecovery(self::createRequest());
            $this->fail('PasswordRejectedException expected');
        } catch (PasswordRejectedException $e) {
            $this->assertSame('Password rejected', $e->getMessage());
            $this->assertSame(
                [
                    PasswordRuleViolation::TOO_SHORT,
                    PasswordRuleViolation::TOO_FEW_DIGITS,
                    PasswordRuleViolation::EQUALS_LOGIN,
                ],
                $e->violations,
            );
        }
    }

    public function testFinishPasswordRecoveryWithUnexpectedType(): void
    {
        $this->givenResponse(['__typename' => 'SomethingElse']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unexpected response type: SomethingElse');

        $this->finishPasswordRecovery->finishPasswordRecovery(self::createRequest());
    }

    /**
     * @param array<string,mixed> $result
     */
    private function givenResponse(array $result): void
    {
        $this->configurationLoader->method('load')->willReturn(self::createTestConfig());
        $this->graphQLClient
            ->method('request')
            ->willReturnCallback(fn($query, $variables, $token, $responseMapper) => $responseMapper(
                self::response($result),
            ));
    }

    /**
     * @param array<string,mixed> $result
     * @return array<string,mixed>
     */
    private static function response(array $result): array
    {
        return ['data' => ['webAccount' => ['finishPasswordRecovery' => $result]]];
    }

    private static function createRequest(): FinishPasswordRecoveryRequest
    {
        return new FinishPasswordRecoveryRequest(
            configName: 'test',
            lang: 'en',
            challengeId: 'challenge-id-123',
            code: 123456,
            newPassword: 'NewSecurePassword123!',
        );
    }


    /**
     * @throws TransportExceptionInterface
     */
    public function testFinishPasswordRecoveryThrowsServiceException(): void
    {
        $request = new FinishPasswordRecoveryRequest(
            configName: 'test',
            lang: 'en',
            challengeId: 'challenge-id-123',
            code: 123456,
            newPassword: 'NewSecurePassword123!',
        );

        $config = self::createTestConfig();

        $this->configurationLoader
            ->method('load')
            ->willReturn($config);

        $this->graphQLClient
            ->method('request')
            ->willThrowException(new ServiceException('Finish password recovery failed'));

        $this->graphQLClient
            ->expects($this->once())
            ->method('request')
            ->with(
                $this->stringContains('mutation finishPasswordRecovery'),
                $this->callback(function ($variables) {
                    return $variables['input']['challengeId'] === 'challenge-id-123'
                        && $variables['input']['code'] === 123456
                        && $variables['input']['newPassword'] === 'NewSecurePassword123!';
                }),
                'test-api-key',
                $this->anything(),
                $this->callback(function ($errorCallback) {
                    $result = $errorCallback(
                        'FinishPasswordRecoveryException',
                        'Finish password recovery failed',
                        [],
                    );
                    return $result instanceof ServiceException;
                }),
            );

        $this->expectException(ServiceException::class);
        $this->expectExceptionMessage('Finish password recovery failed');

        $this->finishPasswordRecovery->finishPasswordRecovery($request);
    }

    public function testFinishPasswordRecoveryRateLimitExceeded(): void
    {
        $config = self::createTestConfig();
        $this->configurationLoader
            ->method('load')
            ->willReturn($config);

        $this->rateLimiter
            ->expects($this->once())
            ->method('consume')
            ->with(RateLimitedOperation::FINISH_PASSWORD_RECOVERY, $config)
            ->willThrowException(new RateLimitExceededException());

        $this->graphQLClient
            ->expects($this->never())
            ->method('request');

        $this->expectException(RateLimitExceededException::class);

        $this->finishPasswordRecovery->finishPasswordRecovery(new FinishPasswordRecoveryRequest(
            configName: 'test',
            lang: 'en',
            challengeId: 'challenge-id-123',
            code: 123456,
            newPassword: 'NewSecurePassword123!',
        ));
    }
}
