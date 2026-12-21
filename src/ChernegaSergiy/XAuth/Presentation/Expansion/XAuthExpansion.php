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

namespace ChernegaSergiy\XAuth\Presentation\Expansion;

use ChernegaSergiy\Language\TranslatorInterface;
use ChernegaSergiy\XAuth\Application\Auth\AuthenticationFacade;
use ChernegaSergiy\XAuth\Infrastructure\Daemon\PlayerStatusCache;
use MohamadRZ4\Placeholder\expansion\PlaceholderExpansion;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;

class XAuthExpansion extends PlaceholderExpansion {

    protected $plugin;

    public function __construct(
        private AuthenticationFacade $authenticationService,
        private PlayerStatusCache $playerStatusCache,
        private TranslatorInterface $translator,
        PluginBase $plugin,
    ) {
        $this->plugin = $plugin;
    }

    public function getIdentifier(): string {
        return "xauth";
    }

    public function getAuthor(): string {
        return "ChernegaSergiy, Luthfi";
    }

    public function getVersion(): string {
        return "2.0.0";
    }

    public function onPlaceholderRequest(?Player $player, string $placeholder): ?string {
        switch ($placeholder) {
            case "authenticated_players":
                return (string)count($this->authenticationService->getAuthenticatedPlayers());
            case "unauthenticated_players":
                $authenticated = count($this->authenticationService->getAuthenticatedPlayers());
                $online = count($this->plugin->getServer()->getOnlinePlayers());
                return (string)max(0, $online - $authenticated);
        }

        if ($player === null) {
            return null;
        }

        switch ($placeholder) {
            case "is_authenticated":
                return $this->getTranslatedText($placeholder, $this->authenticationService->isPlayerAuthenticated($player), $player);
            case "is_registered":
                $info = $this->playerStatusCache->get($player->getName());
                $isRegistered = $info !== null ? $info->exists : $this->authenticationService->isPlayerAuthenticated($player);
                return $this->getTranslatedText($placeholder, $isRegistered, $player);
            case "is_locked":
                $info = $this->playerStatusCache->get($player->getName());
                $isLocked = $info !== null && $info->isBanned;
                return $this->getTranslatedText($placeholder, $isLocked, $player);
        }

        return null;
    }

    private function getTranslatedText(string $placeholder, bool $value, Player $player): string {
        $key = "placeholders." . $placeholder . "." . ($value ? "true" : "false");
        return $this->translator->translateFor($player, $key);
    }
}
