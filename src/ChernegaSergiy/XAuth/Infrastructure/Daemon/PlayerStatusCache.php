<?php

/*
 *
 *  _          _   _     __  __  ____ _      __  __    _         _   _
 * | |   _   _| |_| |__ |  \/  |/ ___( )___  \ \/ /   / \  _   _| |_| |__
 * | |  | | | | __| '_ \| |\/| | |   |// __|  \  /   / _ \| | | | __| '_ \
 * | |__| |_| | |_| | | | |  | | |___  \__ \  /  \  / ___ \ |_| | |_| | | |
 * |_____\__,_|\__|_| |_|_|  |_|\____| |___/ /_/\_\/_/   \_\__,_|\__|_| |_|
 *
 * This program is free software: you can redistribute it and/or modify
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

namespace ChernegaSergiy\XAuth\Infrastructure\Daemon;

use ChernegaSergiy\XAuth\Domain\Event\PlayerAuthenticateEvent;
use ChernegaSergiy\XAuth\Domain\Event\PlayerDeauthenticateEvent;
use ChernegaSergiy\XAuth\Domain\Event\PlayerRegisterEvent;
use ChernegaSergiy\XAuth\Infrastructure\Daemon\Dto\PlayerInfoResult;
use Generator;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\player\Player;
use SOFe\AwaitGenerator\Await;
use Throwable;
use function strtolower;

class PlayerStatusCache implements Listener {

    /** @var array<string, PlayerInfoResult> */
    private array $cache = [];

    public function __construct(
        private XAuthDaemonClient $daemonClient,
    ) {}

    public function get(string $username): ?PlayerInfoResult {
        return $this->cache[strtolower($username)] ?? null;
    }

    public function markRegistered(string $username): void {
        $key = strtolower($username);
        $existing = $this->cache[$key] ?? null;
        if ($existing !== null) {
            $this->cache[$key] = new PlayerInfoResult(
                true,
                $existing->username,
                $existing->isBanned,
                $existing->has2fa,
                $existing->lastIp,
                $existing->lastLogin,
                $existing->failedAttempts,
            );
            return;
        }

        $this->cache[$key] = new PlayerInfoResult(true, $username, false, false, '', 0, 0);
    }

    public function remove(string $username): void {
        unset($this->cache[strtolower($username)]);
    }

    public function fetchAndCache(Player $player, string $requestorId = 'status-cache'): Generator {
        /** @var PlayerInfoResult $info */
        $info = yield from $this->daemonClient->getPlayerInfo($player->getName(), $requestorId);
        if ($player->isOnline()) {
            $this->cache[strtolower($player->getName())] = $info;
        }
        return $info;
    }

    public function refresh(Player $player): void {
        Await::f2c(function () use ($player): Generator {
            try {
                yield from $this->fetchAndCache($player);
            } catch (Throwable) {
            }
        });
    }

    public function onPlayerJoin(PlayerJoinEvent $event): void {
        $this->refresh($event->getPlayer());
    }

    public function onPlayerRegister(PlayerRegisterEvent $event): void {
        $player = $event->getPlayer();
        $this->markRegistered($player->getName());
        $this->refresh($player);
    }

    public function onPlayerAuthenticate(PlayerAuthenticateEvent $event): void {
        $player = $event->getPlayer();
        $this->markRegistered($player->getName());
        $this->refresh($player);
    }

    public function onPlayerDeauthenticate(PlayerDeauthenticateEvent $event): void {
        if (!$event->isQuit()) {
            $this->refresh($event->getPlayer());
        }
    }

    public function onPlayerQuit(PlayerQuitEvent $event): void {
        $this->remove($event->getPlayer()->getName());
    }
}
