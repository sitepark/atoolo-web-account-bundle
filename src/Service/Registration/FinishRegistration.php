<?php

declare(strict_types=1);

namespace Atoolo\WebAccount\Service\Registration;

use Atoolo\WebAccount\Dto\FinishRegistrationRequest;
use Atoolo\WebAccount\Dto\FinishRegistrationResult;
use Atoolo\WebAccount\Exception\CodeVerificationFailedException;
use Atoolo\WebAccount\Exception\EmailAlreadyExistsException;
use Atoolo\WebAccount\Exception\PasswordRejectedException;
use Atoolo\WebAccount\Service\ConfigurationLoader;
use Atoolo\WebAccount\Service\GraphQLClient;
use Atoolo\WebAccount\Service\RateLimit\RateLimitedOperation;
use Atoolo\WebAccount\Service\RateLimit\RequestRateLimiter;
use Atoolo\WebAccount\Service\ServiceException;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

class FinishRegistration
{
    public function __construct(
        private readonly GraphQLClient $graphQLClient,
        private readonly ConfigurationLoader $configurationLoader,
        private readonly RequestRateLimiter $rateLimiter,
    ) {}

    /**
     * @throws ServiceException
     * @throws TransportExceptionInterface
     * @throws EmailAlreadyExistsException
     * @throws PasswordRejectedException if the password breaks password rules; the code stays valid
     * @throws CodeVerificationFailedException if the IES does not accept the code; its reason says whether
     *     the user can try again
     */
    public function finishRegistration(FinishRegistrationRequest $request): FinishRegistrationResult
    {
        $config = $this->configurationLoader->load($request->configName);
        $this->rateLimiter->consume(RateLimitedOperation::FINISH_REGISTRATION, $config);

        $query = <<<'GRAPHQL'
mutation finishRegistration($input: WebAccountFinishRegistrationInput!) {
    webAccount {
        finishRegistration(input: $input) {
            __typename
            ... on WebAccountFinishRegistrationResult {
                id
                email
            }
            ... on EmailAlreadyExistsError {
                email
            }
            ... on PasswordRejectedError {
                message
                violations
            }
            ... on CodeVerificationFailedError {
                message
                reason
            }
        }
    }
}
GRAPHQL;

        $variables = [
            'input' => [
                'challengeId' => $request->challengeId,
                'code' => $request->code,
                'firstName' => $request->firstName,
                'lastName' => $request->lastName,
                'password' => $request->password,
                'signedConfig' => $config->signedConfig,
                'lang' => $request->lang,
            ],
        ];

        /**
         * @param array{data: array{webAccount: array{finishRegistration: array{__typename: string, id?: string, email?: string, message?: string, violations?: list<string>, reason?: string}}}} $data
         */
        $responseMapper = static function (array $data): FinishRegistrationResult {
            $result = $data['data']['webAccount']['finishRegistration'];
            $type = $result['__typename'];
            switch ($type) {
                case 'WebAccountFinishRegistrationResult':
                    return new FinishRegistrationResult($result['id'] ?? '', $result['email'] ?? '');
                case 'EmailAlreadyExistsError':
                    throw new EmailAlreadyExistsException($result['email'] ?? '');
                case 'PasswordRejectedError':
                    throw PasswordRejectedException::fromGraphQLError($result);
                case 'CodeVerificationFailedError':
                    throw CodeVerificationFailedException::fromGraphQLError($result);
                default:
                    throw new RuntimeException('Unexpected response type: ' . $type);
            }
        };

        return $this->graphQLClient->request(
            $query,
            $variables,
            $config->apiKey,
            $responseMapper,
            static function (string $errorClass, string $errorMessage, array $errorData): ?\Exception {
                if ($errorClass === 'FinishUserRegistrationException') {
                    return new ServiceException('Finish user registration failed: ' . $errorMessage);
                }
                return null;
            },
        );
    }
}
