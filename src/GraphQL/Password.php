<?php

declare(strict_types=1);

namespace Atoolo\WebAccount\GraphQL;

use Atoolo\WebAccount\Dto\CodeVerificationFailedError;
use Atoolo\WebAccount\Dto\FinishPasswordRecoveryRequest;
use Atoolo\WebAccount\Dto\FinishPasswordRecoveryResult;
use Atoolo\WebAccount\Dto\PasswordRejectedError;
use Atoolo\WebAccount\Dto\PasswordRules;
use Atoolo\WebAccount\Dto\StartPasswordRecoveryRequest;
use Atoolo\WebAccount\Dto\StartPasswordRecoveryResult;
use Atoolo\WebAccount\Exception\CodeVerificationFailedException;
use Atoolo\WebAccount\Exception\PasswordRejectedException;
use Atoolo\WebAccount\GraphQL\Input\FinishPasswordRecoveryInput;
use Atoolo\WebAccount\GraphQL\Input\StartPasswordRecoveryInput;
use Atoolo\WebAccount\Service\Password\FinishPasswordRecovery;
use Atoolo\WebAccount\Service\Password\PasswordRulesLoader;
use Atoolo\WebAccount\Service\Password\StartPasswordRecovery;
use Atoolo\WebAccount\Service\ServiceException;
use GraphQL\Type\Definition\Type;
use Overblog\GraphQLBundle\Annotation as GQL;
use Overblog\GraphQLBundle\Definition\Resolver\AliasedInterface;
use Overblog\GraphQLBundle\Definition\Resolver\MutationInterface;
use Overblog\GraphQLBundle\Resolver\TypeResolver;
use Overblog\GraphQLBundle\Resolver\UnresolvableException;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

#[GQL\Provider]
class Password implements MutationInterface, AliasedInterface
{
    public function __construct(
        private readonly StartPasswordRecovery $startPasswordRecovery,
        private readonly FinishPasswordRecovery $finishPasswordRecovery,
        private readonly PasswordRulesLoader $passwordRulesLoader,
    ) {}

    /**
     * @throws TransportExceptionInterface
     */
    #[GQL\Mutation(name: 'webAccountStartPasswordRecovery', type: 'StartPasswordRecoveryResult!')]
    #[GQL\Access('true')] // Allow this even in extranet scenarios without authorization
    public function startPasswordRecovery(
        StartPasswordRecoveryInput $input,
    ): StartPasswordRecoveryResult {
        return $this->startPasswordRecovery->startPasswordRecovery(
            new StartPasswordRecoveryRequest(
                configName: $input->configName,
                lang: $input->lang,
                username: $input->username,
            ),
        );
    }

    /**
     * A code the IES does not accept is reported as CodeVerificationFailedError, its reason says whether
     * the user can try again. A password that breaks password rules is reported as PasswordRejectedError;
     * the code then stays valid, so the user can try another password.
     *
     * @throws ServiceException
     * @throws TransportExceptionInterface
     */
    #[GQL\Mutation(name: 'webAccountFinishPasswordRecovery', type: 'FinishPasswordRecoveryResultType!')]
    #[GQL\Access('true')] // Allow this even in extranet scenarios without authorization
    public function finishPasswordRecovery(
        FinishPasswordRecoveryInput $input,
    ): FinishPasswordRecoveryResult|PasswordRejectedError|CodeVerificationFailedError {
        try {
            return $this->finishPasswordRecovery->finishPasswordRecovery(
                new FinishPasswordRecoveryRequest(
                    configName: $input->configName,
                    lang: $input->lang,
                    challengeId: $input->challengeId,
                    code: $input->code,
                    newPassword: $input->newPassword,
                ),
            );
        } catch (PasswordRejectedException|CodeVerificationFailedException $e) {
            return $e->toError();
        }
    }

    /**
     * @throws TransportExceptionInterface
     */
    #[GQL\Query(name: 'webAccountPasswordRules', type: 'PasswordRules!')]
    #[GQL\Access('true')] // Forms need the rules before anyone is logged in
    public function passwordRules(): PasswordRules
    {
        return $this->passwordRulesLoader->load();
    }

    public function mapFinishPasswordRecoveryType(mixed $value, TypeResolver $typeResolver): ?Type
    {
        if ($value instanceof FinishPasswordRecoveryResult) {
            return $typeResolver->resolve('FinishPasswordRecoveryResult');
        }

        if ($value instanceof PasswordRejectedError) {
            return $typeResolver->resolve('PasswordRejectedError');
        }

        if ($value instanceof CodeVerificationFailedError) {
            return $typeResolver->resolve('CodeVerificationFailedError');
        }

        throw new UnresolvableException("Couldn't resolve type for union 'FinishPasswordRecoveryResultType'");
    }

    /**
     * @return string[]
     */
    public static function getAliases(): array
    {
        return [
            'mapFinishPasswordRecoveryType' => 'map_finish_password_recovery_type',
        ];
    }
}
