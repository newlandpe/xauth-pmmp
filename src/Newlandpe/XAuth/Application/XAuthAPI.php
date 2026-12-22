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

namespace Newlandpe\XAuth\Application;

use Newlandpe\XAuth\Application\Auth\AuthenticationFacade;
use Newlandpe\XAuth\Application\Auth\Pipeline\AuthenticationFlowManager;
use Newlandpe\XAuth\Application\Auth\Pipeline\Steps\AuthenticationStep;
use Newlandpe\XAuth\Infrastructure\Daemon\PlayerStatusCache;
use pocketmine\player\Player;

final class XAuthAPI {

    public function __construct(
        private readonly AuthenticationFacade $authenticationFacade,
        private readonly PlayerStatusCache $playerStatusCache,
        private readonly AuthenticationFlowManager $authenticationFlowManager,
    ) {}

    public function isAuthenticated(Player $player): bool {
        return $this->authenticationFacade->isPlayerAuthenticated($player);
    }

    public function isRegistered(string $username): bool {
        return $this->playerStatusCache->get($username)->exists ?? false;
    }

    public function isLocked(string $username): bool {
        return $this->playerStatusCache->get($username)->isBanned ?? false;
    }

    /**
     * @return string[]
     */
    public function getAuthenticatedPlayers(): array {
        return $this->authenticationFacade->getAuthenticatedPlayers();
    }

    public function registerAuthenticationStep(AuthenticationStep $step): void {
        $this->authenticationFlowManager->registerAuthenticationStep($step);
    }

    public function completeAuthenticationStep(Player $player, string $stepId): void {
        $this->authenticationFlowManager->completeStep($player, $stepId);
    }

    public function skipAuthenticationStep(Player $player, string $stepId): void {
        $this->authenticationFlowManager->skipStep($player, $stepId);
    }

    public function cancelLoginTimeout(Player $player): void {
        $this->authenticationFlowManager->cancelKickTask($player);
    }

    public function restartLoginTimeout(Player $player): void {
        $this->authenticationFlowManager->scheduleKickTask($player);
    }

    public function repromptPlayer(Player $player): void {
        $this->authenticationFlowManager->repromptPlayer($player);
    }
}
