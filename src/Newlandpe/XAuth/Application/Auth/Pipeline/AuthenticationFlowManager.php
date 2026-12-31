<?php

/*
 *
 *  _          _   _     __  __  ____ _      __  __    _         _   _
 * | |   _   _| |_| |__ |  \/  |/ ___( )___  \ \/ /   / \  _   _| |_| |__
 * | |  | | | | __| '_ \| |\/| | |   |// __|  \  /   / _ \| | | | __| '_ \
 * | |__| |_| | |_| | | | |  | | |___  \__ \  /  \  / ___ \ |_| | |_| | | |
 * |_____\__,_|\__|_| |_|_|  |_|\____| |___/ /_/\_\/_/   \_\__,_|\__|_| |_|
 *
 * This program is free software: you can redistribute and/or modify
 * it under the terms of the CSSM Unlimited License v2.0.
 *
 * This license permits unlimited use, modification, and distribution
 * for any purpose while maintaining authorship attribution.
 *
 * The software is provided "as is" without warranty of any kind.
 *
 * @author LuthMC
 * @author Serhii Cherneha
 * @link https://chernega.eu.org/
 *
 *
 */

declare(strict_types=1);

namespace Newlandpe\XAuth\Application\Auth\Pipeline;

use Newlandpe\Language\TranslatorInterface;
use Newlandpe\XAuth\Application\Auth\AuthenticationFacade;
use Newlandpe\XAuth\Application\Auth\Pipeline\Steps\AuthenticationStep;
use Newlandpe\XAuth\Application\Auth\Pipeline\Steps\FinalizableStep;
use Newlandpe\XAuth\Application\Player\PlayerStateFacade;
use Newlandpe\XAuth\Domain\Event\PlayerAuthenticationFailedEvent;
use Newlandpe\XAuth\Domain\Event\PlayerPreAuthenticateEvent;
use Newlandpe\XAuth\Domain\Exception\AuthStepException;
use Newlandpe\XAuth\Domain\Exception\DaemonUnavailableException;
use Newlandpe\XAuth\Infrastructure\Daemon\Protocol\AuthErrorCode;
use Newlandpe\XAuth\Infrastructure\Daemon\Dto\AuthStepResult;
use Newlandpe\XAuth\Infrastructure\Daemon\Dto\SessionValidationResult;
use Newlandpe\XAuth\Infrastructure\Daemon\SessionTokenStore;
use Newlandpe\XAuth\Infrastructure\Daemon\XAuthDaemonClient;
use Newlandpe\XAuth\Infrastructure\KickTaskManager;
use Newlandpe\XAuth\Infrastructure\VisibilityManager;
use Newlandpe\XAuth\Presentation\Title\TitleService;
use Closure;
use Generator;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use SOFe\AwaitGenerator\Await;
use Throwable;

class AuthenticationFlowManager {

    /** @var array<string, AuthenticationStep> */
    private array $availableAuthenticationSteps = [];

    /** @var array<string, AuthenticationContext> */
    private array $playerContexts = [];

    private ?Closure $promptHandler = null;

    public function __construct(
        private PluginBase $plugin,
        private TranslatorInterface $translator,
        private XAuthDaemonClient $daemonClient,
        private SessionTokenStore $sessionTokenStore,
        private PlayerStateFacade $playerStateService,
        private AuthenticationFacade $authenticationService,
        private VisibilityManager $visibilityManager,
        private TitleService $titleService,
        private KickTaskManager $kickTaskManager,
    ) {}

    public function setPromptHandler(Closure $handler): void {
        $this->promptHandler = $handler;
    }

    public function registerAuthenticationStep(AuthenticationStep $step): void {
        $stepId = $step->getId();
        if (isset($this->availableAuthenticationSteps[$stepId])) {
            $this->plugin->getLogger()->warning(sprintf("Authentication step '%s' is already registered. Overwriting.", $stepId));
        }
        $this->availableAuthenticationSteps[$stepId] = $step;
        $this->plugin->getLogger()->debug(sprintf("Custom authentication step '%s' registered.", $stepId));
    }

    public function getStep(string $stepId): ?AuthenticationStep {
        return $this->availableAuthenticationSteps[$stepId] ?? null;
    }

    /**
     * @return array<string, AuthenticationStep>
     */
    public function getAuthenticationSteps(): array {
        return $this->availableAuthenticationSteps;
    }

    public function getContextForPlayer(Player $player): ?AuthenticationContext {
        return $this->playerContexts[strtolower($player->getName())] ?? null;
    }

    public function clearPlayerFlow(Player $player): void {
        unset($this->playerContexts[strtolower($player->getName())]);
    }

    private function protectAndHidePlayer(Player $player): void {
        $this->playerStateService->protectPlayer($player);
        $this->visibilityManager->updatePlayerVisibility(
            $player,
            fn (Player $p): bool => $this->authenticationService->isPlayerAuthenticated($p)
        );
    }

    public function startAuthenticationFlow(Player $player, bool $allowResume = false): void {
        $context = new AuthenticationContext();
        $this->playerContexts[strtolower($player->getName())] = $context;
        $connectionId = $allowResume ? $this->authenticationService->proxyConnectionId($player) : null;
        $autoLogin = $allowResume && (bool)$this->plugin->getConfig()->getNested('xauthd.auto_login_enabled', true);
        $cachedToken = $autoLogin ? $this->sessionTokenStore->get($player->getName()) : null;

        Await::f2c(function () use ($player, $context, $connectionId, $cachedToken): Generator {
            $ip = $player->getNetworkSession()->getIp();
            $username = $player->getName();
            try {
                // A transfer takes precedence over any older server-local cache.
                if ($connectionId !== null) {
                    $session = yield from $this->daemonClient->resumeProxySession($username, $ip, $connectionId);
                    if (!$player->isOnline() || $this->getContextForPlayer($player) !== $context) {
                        return;
                    }
                    if ($session->isValid && strcasecmp($session->username, $username) === 0) {
                        $context->setLoginType(PlayerPreAuthenticateEvent::LOGIN_TYPE_AUTO);
                        yield from $this->finalizeFlow($player, '');
                        return;
                    }
                }

                if ($cachedToken !== null && $cachedToken !== '') {
                    /** @var SessionValidationResult $validation */
                    $validation = yield from $this->daemonClient->validateSession($cachedToken, $ip);
                    if (!$player->isOnline() || $this->getContextForPlayer($player) !== $context) {
                        return;
                    }
                    if ($validation->isValid && strcasecmp($validation->username, $username) === 0) {
                        $context->setLoginType(PlayerPreAuthenticateEvent::LOGIN_TYPE_AUTO);
                        yield from $this->finalizeFlow($player, $cachedToken);
                        return;
                    }
                    $this->sessionTokenStore->remove($username);
                }

                $this->protectAndHidePlayer($player);
                /** @var AuthStepResult $result */
                $result = yield from $this->daemonClient->processAuthStep($player->getName(), $ip, 'init');
                if (!$player->isOnline() || $this->getContextForPlayer($player) !== $context) {
                    return;
                }
                if (!$result->success) {
                    throw new AuthStepException(
                        $result->message !== '' ? $result->message : 'Authentication initialization failed.',
                        0,
                        $result->errorCode,
                    );
                }
                yield from $this->handleStepResult($player, $result);
            } catch (Throwable $e) {
                if ($player->isOnline() && $this->getContextForPlayer($player) === $context) {
                    $this->handleDaemonError($player, $e);
                }
            }
        });
    }

    public function submitStep(Player $player, string $stepType, string $inputData): Generator {
        $context = $this->getContextForPlayer($player);
        if ($context === null) {
            throw new AuthStepException('No active authentication flow.');
        }

        $ip = $player->getNetworkSession()->getIp();

        try {
            /** @var AuthStepResult $result */
            $result = yield from $this->daemonClient->processAuthStep(
                $player->getName(),
                $ip,
                $stepType,
                $inputData,
                $context->getFlowToken(),
            );
        } catch (AuthStepException $e) {
            $attempts = $context->incrementFailedAttempts();
            $failedEvent = new PlayerAuthenticationFailedEvent($player, $attempts);
            $failedEvent->call();
            if ($failedEvent->isCancelled() && !$e->isFatal()) {
                return;
            }
            throw $e;
        }

        if (!$player->isOnline() || $this->getContextForPlayer($player) !== $context) {
            return;
        }

        if ($result->flowToken !== '') {
            $context->setFlowToken($result->flowToken);
        }

        if (!$result->success) {
            $attempts = $context->incrementFailedAttempts();
            $exception = new AuthStepException(
                $result->message !== '' ? $result->message : 'Authentication step failed.',
                0,
                $result->errorCode,
            );
            $failedEvent = new PlayerAuthenticationFailedEvent($player, $attempts);
            $failedEvent->call();
            if ($failedEvent->isCancelled() && !$exception->isFatal()) {
                return;
            }
            throw $exception;
        }

        if ($stepType === 'register') {
            $context->setLoginType(PlayerPreAuthenticateEvent::LOGIN_TYPE_REGISTRATION);
        }

        yield from $this->handleStepResult($player, $result);
    }

    public function cancelKickTask(Player $player): void {
        $this->kickTaskManager->cancel($player);
    }

    public function scheduleKickTask(Player $player): void {
        $this->kickTaskManager->schedule($player);
    }

    public function repromptPlayer(Player $player): void {
        $context = $this->getContextForPlayer($player);
        if ($context === null || $this->promptHandler === null) {
            return;
        }

        $action = $context->getCurrentAction();
        if ($action === 'require_password' || $action === 'require_register' || $action === 'require_totp') {
            ($this->promptHandler)($player, $action, $context->getActionMessage(), $context->getActionPayload());
        }
    }

    public function completeStep(Player $player, string $completedStepId): void {
        $context = $this->getContextForPlayer($player);
        if ($context !== null) {
            $context->setStepStatus($completedStepId, 'completed');
        }

        Await::f2c(function () use ($player, $completedStepId): Generator {
            try {
                yield from $this->submitStep($player, $completedStepId . '_complete', '');
            } catch (Throwable $e) {
                $this->handleDaemonError($player, $e);
            }
        });
    }

    public function skipStep(Player $player, string $skippedStepId): void {
        $context = $this->getContextForPlayer($player);
        if ($context !== null) {
            $context->setStepStatus($skippedStepId, 'skipped');
        }

        Await::f2c(function () use ($player, $skippedStepId): Generator {
            try {
                yield from $this->submitStep($player, $skippedStepId . '_complete', '');
            } catch (Throwable $e) {
                $this->handleDaemonError($player, $e);
            }
        });
    }

    private function handleStepResult(Player $player, AuthStepResult $result): Generator {
        $context = $this->getContextForPlayer($player);
        if ($context === null) {
            return;
        }

        if ($result->flowToken !== '') {
            $context->setFlowToken($result->flowToken);
        }
        $context->setCurrentAction($result->nextAction);
        $context->setActionMessage($result->message);
        $context->setActionPayload($result->actionPayload);

        if ($result->nextAction === 'authenticated') {
            yield from $this->finalizeFlow($player, $result->sessionToken);
            return;
        }

        $this->dispatchNextAction($player, $result->nextAction, $result->message, $result->actionPayload);
    }

    private function dispatchNextAction(
        Player $player,
        string $nextAction,
        string $message,
        string $actionPayload,
    ): void {
        $this->kickTaskManager->cancel($player);

        if ($nextAction === 'require_password' || $nextAction === 'require_register' || $nextAction === 'require_totp') {
            $this->kickTaskManager->schedule($player);
            if ($this->promptHandler !== null) {
                ($this->promptHandler)($player, $nextAction, $message, $actionPayload);
            }
            return;
        }

        if (str_starts_with($nextAction, 'require_')) {
            $stepId = substr($nextAction, strlen('require_'));
            if (isset($this->availableAuthenticationSteps[$stepId])) {
                $this->kickTaskManager->schedule($player);
                $this->availableAuthenticationSteps[$stepId]->start($player);
                return;
            }

            if ((bool)($this->plugin->getConfig()->getNested('xauthd.auto_complete_unhandled_steps') ?? false)) {
                $this->plugin->getLogger()->debug(
                    sprintf("Auto-completing unhandled xauthd step '%s' for %s.", $stepId, $player->getName())
                );
                $this->completeStep($player, $stepId);
                return;
            }

            $this->plugin->getLogger()->warning(
                sprintf("xauthd requested step '%s' for %s, but no handler is registered.", $stepId, $player->getName())
            );
            $player->kick($this->translator->translateFor(
                $player,
                'messages.custom_step_unavailable',
                ['step' => $stepId]
            ));
            return;
        }

        $this->plugin->getLogger()->warning(sprintf("Unknown next_action '%s' from xauthd for %s.", $nextAction, $player->getName()));
        $player->kick($this->translator->translateFor($player, 'messages.unexpected_error'));
    }

    private function finalizeFlow(Player $player, string $sessionToken): Generator {
        $context = $this->getContextForPlayer($player);
        if ($context === null) {
            return;
        }

        $loginType = $context->getLoginType();
        $preEvent = new PlayerPreAuthenticateEvent($player, $loginType);
        $preEvent->call();

        if ($preEvent->isCancelled()) {
            $this->playerStateService->restorePlayerState($player);
            $player->kick($preEvent->getKickMessage() ?? 'Authentication cancelled by another plugin.');
            $this->clearPlayerFlow($player);
            return;
        }

        if (!$this->isFlowCurrent($player, $context)) {
            return;
        }
        $connectionId = $this->authenticationService->proxyConnectionId($player);
        if ($connectionId !== null && $sessionToken !== '') {
            // Wait until the binding is visible to other servers before firing PlayerAuthenticateEvent.
            try {
                $bound = yield from $this->daemonClient->bindProxySession(
                    $player->getName(), $player->getNetworkSession()->getIp(), $connectionId, $sessionToken
                );
                if (!$bound->isValid || strcasecmp($bound->username, $player->getName()) !== 0) {
                    throw new AuthStepException('xauthd rejected proxy session binding.');
                }
            } catch (Throwable $e) {
                if ($this->isFlowCurrent($player, $context)) {
                    $this->handleDaemonError($player, $e);
                }
                return;
            }
            if (!$this->isFlowCurrent($player, $context)) {
                return;
            }
        }

        $this->authenticationService->finalizeAuthentication($player, $context, $sessionToken);

        if ($loginType === PlayerPreAuthenticateEvent::LOGIN_TYPE_AUTO) {
            $player->sendMessage($this->translator->translateFor($player, 'messages.auto_login_success'));
            $this->titleService->sendTitle($player, 'auto_login_success', 2 * 20);
        } elseif ($loginType === PlayerPreAuthenticateEvent::LOGIN_TYPE_REGISTRATION) {
            $player->sendMessage($this->translator->translateFor($player, 'messages.register_success'));
            $this->titleService->sendTitle($player, 'register_success', 2 * 20);
        } elseif ($loginType === PlayerPreAuthenticateEvent::LOGIN_TYPE_MANUAL) {
            $player->sendMessage($this->translator->translateFor($player, 'messages.login_success'));
            $this->titleService->sendTitle($player, 'login_success', 2 * 20);
        }

        foreach ($this->availableAuthenticationSteps as $step) {
            if ($step instanceof FinalizableStep) {
                $step->onFlowComplete($player, $context);
            }
        }

        $this->clearPlayerFlow($player);
    }

    /** @phpstan-impure The player's online state can change while an async flow is suspended. */
    private function isFlowCurrent(Player $player, AuthenticationContext $context): bool {
        return $player->isOnline() && $this->getContextForPlayer($player) === $context;
    }

    public function translateError(Player $player, AuthStepException $e): string {
        $key = match ($e->getErrorCode()) {
            AuthErrorCode::AUTH_ERROR_INVALID_PASSWORD => 'messages.error_invalid_password',
            AuthErrorCode::AUTH_ERROR_USER_ALREADY_EXISTS => 'messages.error_user_already_exists',
            AuthErrorCode::AUTH_ERROR_INVALID_TOTP => 'messages.error_invalid_totp',
            AuthErrorCode::AUTH_ERROR_ACCOUNT_LOCKED => 'messages.error_account_locked',
            AuthErrorCode::AUTH_ERROR_RATE_LIMITED_IP => 'messages.error_rate_limited_ip',
            AuthErrorCode::AUTH_ERROR_RATE_LIMITED_USERNAME => 'messages.error_rate_limited_username',
            AuthErrorCode::AUTH_ERROR_INVALID_STEP => 'messages.error_invalid_step',
            default => null,
        };

        if ($key !== null) {
            return $this->translator->translateFor($player, $key);
        }

        return $this->translator->translateFor(
            $player,
            'messages.auth_step_failed',
            ['reason' => $e->getMessage()]
        );
    }

    private function handleDaemonError(Player $player, Throwable $e): void {
        $this->plugin->getLogger()->error(sprintf('xauthd flow error for %s: %s', $player->getName(), $e->getMessage()));
        if (!$player->isOnline()) {
            return;
        }

        if ($e instanceof DaemonUnavailableException) {
            $player->kick($this->translator->translateFor($player, 'messages.daemon_unavailable'));
        } elseif ($e instanceof AuthStepException) {
            $player->kick($this->translateError($player, $e));
        } else {
            $player->kick($this->translator->translateFor(
                $player,
                'messages.auth_step_failed',
                ['reason' => $e->getMessage()]
            ));
        }
        $this->clearPlayerFlow($player);
    }
}
