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

namespace ChernegaSergiy\XAuth\Infrastructure\Daemon;

use ChernegaSergiy\XAuth\Domain\Event\FetchScopesEvent;
use ChernegaSergiy\XAuth\Domain\Exception\AuthStepException;
use ChernegaSergiy\XAuth\Domain\Exception\DaemonUnavailableException;
use ChernegaSergiy\XAuth\Infrastructure\Daemon\Protocol\CommandType;
use ChernegaSergiy\XAuth\Infrastructure\Daemon\Protocol\EventType;
use Closure;
use Generator;
use JsonException;
use pmmp\thread\Thread as NativeThread;
use pmmp\thread\ThreadSafeArray;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\snooze\SleeperHandlerEntry;
use SOFe\AwaitGenerator\Await;
use Throwable;

/**
 * Coordinates the single persistent NDJSON-RPC TCP/TLS connection to xauthd,
 * multiplexing unary RPC calls, outbound events, and inbound CoreCommands.
 */
class DaemonStreamManager {

    private const STATUS_DEADLINE_EXCEEDED = 4;
    private const STATUS_UNAVAILABLE = 14;

    private ?DaemonRpcThread $thread = null;
    private ?ThreadSafeArray $outboundQueue = null;
    private ?ThreadSafeArray $inboundQueue = null;
    private ?SleeperHandlerEntry $sleeperEntry = null;
    private ?Closure $requireReauthHandler = null;

    /** @var array<int, array{0: callable, 1: callable}> */
    private array $pendingRpcs = [];
    private int $nextRequestId = 1;

    public function __construct(
        private PluginBase $plugin,
    ) {}

    public function setRequireReauthHandler(Closure $handler): void {
        $this->requireReauthHandler = $handler;
    }

    public function start(): void {
        if ($this->thread !== null) {
            return;
        }

        $address = $this->resolveRpcAddress();
        $serverId = (string)($this->plugin->getConfig()->getNested('xauthd.server_id') ?? 'pmmp-1');
        $tlsCaCert = (string)($this->plugin->getConfig()->getNested('xauthd.tls_ca_cert') ?? '');
        $reconnectSeconds = (int)($this->plugin->getConfig()->getNested('xauthd.reconnect_interval_seconds') ?? 5);

        $this->outboundQueue = new ThreadSafeArray();
        $this->inboundQueue = new ThreadSafeArray();
        $this->sleeperEntry = $this->plugin->getServer()->getTickSleeper()->addNotifier(function (): void {
            $this->drainInbound();
        });

        $this->thread = new DaemonRpcThread(
            $address,
            $serverId,
            $tlsCaCert,
            $reconnectSeconds,
            $this->outboundQueue,
            $this->inboundQueue,
            $this->sleeperEntry,
        );
        $this->thread->start(NativeThread::INHERIT_NONE);
    }

    public function stop(): void {
        foreach ($this->pendingRpcs as $callbacks) {
            $callbacks[1](new DaemonUnavailableException('xauthd client shutting down.', self::STATUS_UNAVAILABLE));
        }
        $this->pendingRpcs = [];

        if ($this->thread !== null) {
            $this->thread->requestStop();
            try {
                $this->thread->quit();
            } catch (Throwable) {
            }
            $this->thread = null;
        }

        if ($this->sleeperEntry !== null) {
            $this->plugin->getServer()->getTickSleeper()->removeNotifier($this->sleeperEntry->getNotifierId());
            $this->sleeperEntry = null;
        }

        $this->outboundQueue = null;
        $this->inboundQueue = null;
    }

    /**
     * @param array<string, mixed> $params
     */
    public function callRpc(string $method, array $params, int $timeoutSeconds): Generator {
        return yield from Await::promise(function ($resolve, $reject) use ($method, $params, $timeoutSeconds): void {
            if ($this->thread === null) {
                $reject(new DaemonUnavailableException('xauthd connection is not running.', self::STATUS_UNAVAILABLE));
                return;
            }

            $id = $this->nextRequestId++;
            $this->pendingRpcs[$id] = [$resolve, $reject];
            $this->thread->enqueueRpc($id, $method, $params, $timeoutSeconds);
        });
    }

    public function emitPlayerJoin(Player $player): void {
        $this->submitEvent(
            EventType::PLAYER_JOIN,
            $player->getName(),
            $player->getNetworkSession()->getIp(),
            ''
        );
    }

    public function emitPlayerQuit(Player $player): void {
        $this->submitEvent(
            EventType::PLAYER_QUIT,
            $player->getName(),
            '',
            ''
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public function emitScopeDataResponse(string $username, string $requestId, array $data): void {
        try {
            $payload = json_encode([
                'request_id' => $requestId,
                'data' => $data,
            ], JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $this->plugin->getLogger()->error("Failed to encode SCOPE_DATA_RESPONSE: " . $e->getMessage());
            return;
        }

        $this->submitEvent(
            EventType::SCOPE_DATA_RESPONSE,
            $username,
            '',
            $payload
        );
    }

    private function resolveRpcAddress(): string {
        $rpcAddress = $this->plugin->getConfig()->getNested('xauthd.rpc_address');
        if (is_string($rpcAddress) && $rpcAddress !== '') {
            return $rpcAddress;
        }

        $legacyAddress = $this->plugin->getConfig()->getNested('xauthd.grpc_address');
        if (is_string($legacyAddress) && $legacyAddress !== '') {
            return $legacyAddress;
        }

        return '127.0.0.1:50052';
    }

    private function submitEvent(int $eventType, string $username, string $ipAddress, string $payload): void {
        $this->thread?->enqueueEvent($eventType, $username, $ipAddress, $payload);
    }

    private function drainInbound(): void {
        if ($this->inboundQueue === null) {
            return;
        }

        while (($raw = $this->inboundQueue->shift()) !== null) {
            if (!is_string($raw)) {
                continue;
            }
            try {
                $msg = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                continue;
            }
            if (!is_array($msg)) {
                continue;
            }

            if (isset($msg['id']) && is_int($msg['id'])) {
                $this->handleRpcResponse($msg['id'], $msg);
                continue;
            }

            if (isset($msg['command']) && is_array($msg['command'])) {
                $cmd = $msg['command'];
                $type = (int)($cmd['type'] ?? -1);
                $targetUsername = (string)($cmd['target_username'] ?? '');
                $payload = (string)($cmd['payload'] ?? '');
                $this->handleCommand($type, $targetUsername, $payload);
            }
        }
    }

    /**
     * @param array<string, mixed> $msg
     */
    private function handleRpcResponse(int $id, array $msg): void {
        $callbacks = $this->pendingRpcs[$id] ?? null;
        if ($callbacks === null) {
            return;
        }
        unset($this->pendingRpcs[$id]);
        [$resolve, $reject] = $callbacks;

        if (isset($msg['error']) && is_array($msg['error'])) {
            $code = (int)($msg['error']['code'] ?? 13);
            $error = (string)($msg['error']['message'] ?? 'Unknown RPC error');
            if ($code === self::STATUS_UNAVAILABLE || $code === self::STATUS_DEADLINE_EXCEEDED) {
                $reject(new DaemonUnavailableException($error, $code));
            } else {
                $reject(new AuthStepException($error, $code));
            }
            return;
        }

        $resolve(is_array($msg['result'] ?? null) ? $msg['result'] : []);
    }

    private function handleCommand(int $type, string $targetUsername, string $payload): void {
        $player = $this->plugin->getServer()->getPlayerExact($targetUsername);
        if ($player === null || !$player->isOnline()) {
            return;
        }

        switch ($type) {
            case CommandType::KICK_PLAYER:
                $player->kick($payload !== '' ? $payload : "Disconnected by xauthd.");
                break;

            case CommandType::SEND_MESSAGE:
                if ($payload !== '') {
                    $player->sendMessage($payload);
                }
                break;

            case CommandType::REQUIRE_REAUTH:
                if ($this->requireReauthHandler !== null) {
                    ($this->requireReauthHandler)($player, $payload);
                }
                break;

            case CommandType::FETCH_SCOPES:
                $this->handleFetchScopes($player, $payload);
                break;

            case CommandType::FORCE_STATE_SYNC:
                $this->plugin->getLogger()->debug("Received FORCE_STATE_SYNC for {$player->getName()}.");
                break;
        }
    }

    private function handleFetchScopes(Player $player, string $payload): void {
        try {
            $decoded = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return;
        }

        if (!is_array($decoded) || !isset($decoded['request_id']) || !is_string($decoded['request_id'])) {
            return;
        }

        $requestId = $decoded['request_id'];
        $scopes = array_values(array_filter(
            (array)($decoded['scopes'] ?? []),
            static fn ($s): bool => is_string($s)
        ));

        $event = new FetchScopesEvent($player, $requestId, $scopes);
        $event->call();

        $resolved = $event->getResolvedData();
        if ($resolved === []) {
            return;
        }

        $this->emitScopeDataResponse($player->getName(), $requestId, $resolved);
    }
}
