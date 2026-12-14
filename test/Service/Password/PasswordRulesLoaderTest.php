<?php

declare(strict_types=1);

namespace Atoolo\WebAccount\Test\Service\Password;

use Atoolo\WebAccount\Dto\PasswordRules;
use Atoolo\WebAccount\Service\GraphQLClient;
use Atoolo\WebAccount\Service\Password\PasswordRulesLoader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PasswordRulesLoader::class)]
class PasswordRulesLoaderTest extends TestCase
{
    public function testLoad(): void
    {
        $graphQLClient = $this->createMock(GraphQLClient::class);
        $graphQLClient
            ->expects($this->once())
            ->method('request')
            ->with(
                $this->stringContains('passwordRules'),
                [],
                null,
                $this->anything(),
                $this->callback(fn($errorMapper) => $errorMapper('AnyException', 'message', []) === null),
            )
            ->willReturnCallback(fn($query, $variables, $token, $responseMapper) => $responseMapper([
                'data' => ['security' => ['authenticationInfo' => ['passwordRules' => [
                    'minLength' => 15,
                    'minUppercase' => 1,
                    'minLowercase' => 2,
                    'minDigits' => 3,
                    'minSpecial' => 4,
                    'pattern' => '^[a-z0-9]+$',
                    'patternText' => 'only lower case letters and digits',
                ]]]],
            ]));

        $rules = (new PasswordRulesLoader($graphQLClient))->load();

        $this->assertEquals(
            new PasswordRules(15, 1, 2, 3, 4, '^[a-z0-9]+$', 'only lower case letters and digits'),
            $rules,
        );
    }

    public function testLoadWithoutPattern(): void
    {
        $graphQLClient = $this->createMock(GraphQLClient::class);
        $graphQLClient
            ->method('request')
            ->willReturnCallback(fn($query, $variables, $token, $responseMapper) => $responseMapper([
                'data' => ['security' => ['authenticationInfo' => ['passwordRules' => [
                    'minLength' => 15,
                    'minUppercase' => 0,
                    'minLowercase' => 0,
                    'minDigits' => 0,
                    'minSpecial' => 0,
                    'pattern' => null,
                    'patternText' => null,
                ]]]],
            ]));

        $rules = (new PasswordRulesLoader($graphQLClient))->load();

        $this->assertEquals(new PasswordRules(15, 0, 0, 0, 0), $rules);
    }
}
