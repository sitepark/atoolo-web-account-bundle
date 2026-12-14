<?php

declare(strict_types=1);

namespace Atoolo\WebAccount\Service\Password;

use Atoolo\WebAccount\Dto\PasswordRules;
use Atoolo\WebAccount\Service\GraphQLClient;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

/**
 * Reads the password rules of the IES, so forms can show them and check a password before
 * submitting it. The IES serves them without login.
 */
class PasswordRulesLoader
{
    public function __construct(
        private readonly GraphQLClient $graphQLClient,
    ) {}

    /**
     * @throws TransportExceptionInterface
     */
    public function load(): PasswordRules
    {
        $query = <<<'GRAPHQL'
query passwordRules {
  security {
    authenticationInfo {
      passwordRules {
        minLength
        minUppercase
        minLowercase
        minDigits
        minSpecial
        pattern
        patternText
      }
    }
  }
}
GRAPHQL;

        /**
         * @param array{data: array{security: array{authenticationInfo: array{passwordRules: array{minLength: int, minUppercase: int, minLowercase: int, minDigits: int, minSpecial: int, pattern?: ?string, patternText?: ?string}}}}} $data
         */
        $responseMapper = static function (array $data): PasswordRules {
            $rules = $data['data']['security']['authenticationInfo']['passwordRules'];
            return new PasswordRules(
                minLength: $rules['minLength'],
                minUppercase: $rules['minUppercase'],
                minLowercase: $rules['minLowercase'],
                minDigits: $rules['minDigits'],
                minSpecial: $rules['minSpecial'],
                pattern: $rules['pattern'] ?? null,
                patternText: $rules['patternText'] ?? null,
            );
        };

        return $this->graphQLClient->request(
            $query,
            [],
            null,
            $responseMapper,
            static fn(string $errorClass, string $errorMessage, array $errorData): ?\Exception => null,
        );
    }
}
