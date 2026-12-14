<?php

declare(strict_types=1);

namespace Atoolo\WebAccount\Service\Password;

use Atoolo\WebAccount\Dto\FinishPasswordRecoveryRequest;
use Atoolo\WebAccount\Dto\FinishPasswordRecoveryResult;
use Atoolo\WebAccount\Exception\CodeVerificationFailedException;
use Atoolo\WebAccount\Exception\PasswordRejectedException;
use Atoolo\WebAccount\Service\ConfigurationLoader;
use Atoolo\WebAccount\Service\GraphQLClient;
use Atoolo\WebAccount\Service\RateLimit\RateLimitedOperation;
use Atoolo\WebAccount\Service\RateLimit\RequestRateLimiter;
use Atoolo\WebAccount\Service\ServiceException;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

class FinishPasswordRecovery
{
    public function __construct(
        private readonly GraphQLClient $graphQLClient,
        private readonly ConfigurationLoader $configurationLoader,
        private readonly RequestRateLimiter $rateLimiter,
    ) {}

    /**
     * @throws CodeVerificationFailedException if the IES did not accept the code
     * @throws ServiceException if the IES could not finish the recovery
     * @throws PasswordRejectedException if the new password breaks password rules; the code stays valid
     * @throws TransportExceptionInterface
     */
    public function finishPasswordRecovery(FinishPasswordRecoveryRequest $request): FinishPasswordRecoveryResult
    {

        $config = $this->configurationLoader->load($request->configName);
        $this->rateLimiter->consume(RateLimitedOperation::FINISH_PASSWORD_RECOVERY, $config);

        $query = <<<'GRAPHQL'
mutation finishPasswordRecovery($input: WebAccountFinishPasswordRecoveryInput!) {
  webAccount {
    finishPasswordRecovery(input: $input) {
      __typename
      ... on WebAccountFinishPasswordRecoveryResult {
        recovered
      }
      ... on CodeVerificationFailedError {
        message
        reason
      }
      ... on PasswordRejectedError {
        message
        violations
      }
    }
  }
}
GRAPHQL;

        $variables = [
            'input' => [
                'challengeId' => $request->challengeId,
                'code' => $request->code,
                'newPassword' => $request->newPassword,
                'signedConfig' => $config->signedConfig,
                'lang' => $request->lang,
            ],
        ];

        /**
         * @param array{data: array{webAccount: array{finishPasswordRecovery: array{__typename: string, recovered?: bool, message?: string, reason?: string, violations?: list<string>}}}} $data
         */
        $responseMapper = static function (array $data): FinishPasswordRecoveryResult {
            $result = $data['data']['webAccount']['finishPasswordRecovery'];
            $type = $result['__typename'];
            switch ($type) {
                case 'WebAccountFinishPasswordRecoveryResult':
                    return new FinishPasswordRecoveryResult($result['recovered'] ?? false);
                case 'CodeVerificationFailedError':
                    throw CodeVerificationFailedException::fromGraphQLError($result);
                case 'PasswordRejectedError':
                    throw PasswordRejectedException::fromGraphQLError($result);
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
                if ($errorClass === 'FinishPasswordRecoveryException') {
                    return new ServiceException('Finish password recovery failed');
                }
                return null;
            },
        );
    }
}
