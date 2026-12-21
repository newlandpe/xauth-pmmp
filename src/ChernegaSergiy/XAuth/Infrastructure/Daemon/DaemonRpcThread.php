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

use ChernegaSergiy\XAuth\Infrastructure\Daemon\Protocol\EventType;
use JsonException;
use pmmp\thread\ThreadSafeArray;
use pocketmine\snooze\SleeperHandlerEntry;
use pocketmine\snooze\SleeperNotifier;
use pocketmine\thread\Thread;

/**
 * Single background thread multiplexing all xauthd RPC calls, plugin events,
 * and inbound server commands over one non-blocking TCP/TLS NDJSON socket.
 */
class DaemonRpcThread extends Thread {

    private const MAX_QUEUE_SIZE = 4096;
    private const STATUS_DEADLINE_EXCEEDED = 4;
    private const STATUS_UNAVAILABLE = 14;

    private bool $running = true;

    public function __construct(
        private string $address,
        private string $serverId,
        private string $rpcSecret,
        private string $tlsCaCert,
        private int $reconnectIntervalSeconds,
        private ThreadSafeArray $outboundQueue,
        private ThreadSafeArray $inboundQueue,
        private SleeperHandlerEntry $sleeperEntry,
    ) {}

    /**
     * @param array<string, mixed> $params
     */
    public function enqueueRpc(int $id, string $method, array $params, int $timeoutSeconds): void {
        try {
            $wire = json_encode([
                'id' => $id,
                'method' => $method,
                'params' => $params === [] ? new \stdClass() : $params,
            ], JSON_THROW_ON_ERROR) . "\n";

            $envelope = json_encode([
                'id' => $id,
                'timeout' => max(1, $timeoutSeconds),
                'wire' => $wire,
            ], JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return;
        }

        $this->pushOutbound($envelope);
    }

    public function enqueueEvent(int $eventType, string $username, string $ipAddress, string $payload): void {
        try {
            $wire = json_encode([
                'event' => [
                    'server_id' => $this->serverId,
                    'type' => $eventType,
                    'username' => $username,
                    'ip_address' => $ipAddress,
                    'payload' => $payload,
                ],
            ], JSON_THROW_ON_ERROR) . "\n";

            $envelope = json_encode([
                'id' => 0,
                'timeout' => 0,
                'wire' => $wire,
            ], JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return;
        }

        $this->pushOutbound($envelope);
    }

    public function requestStop(): void {
        $this->synchronized(function (): void {
            $this->running = false;
            $this->notify();
        });
    }

    private function pushOutbound(string $envelope): void {
        $this->synchronized(function () use ($envelope): void {
            if ($this->outboundQueue->count() >= self::MAX_QUEUE_SIZE) {
                $this->outboundQueue->shift();
            }
            $this->outboundQueue[] = $envelope;
            $this->notify();
        });
    }

    private function isStillRunning(): bool {
        return $this->synchronized(fn (): bool => $this->running);
    }

    protected function onRun(): void {
        $notifier = $this->sleeperEntry->createNotifier();

        while ($this->isStillRunning()) {
            $socket = $this->connect();
            if ($socket === null) {
                $this->waitDisconnected($notifier);
                continue;
            }

            $this->runConnectedLoop($socket, $notifier);
            @fclose($socket);

            if ($this->isStillRunning()) {
                $this->waitDisconnected($notifier);
            }
        }
    }

    /**
     * @return resource|null
     */
    private function connect() {
        $useTls = $this->tlsCaCert !== '' && is_file($this->tlsCaCert);
        $target = str_contains($this->address, '://')
            ? $this->address
            : ($useTls ? 'tls://' : 'tcp://') . $this->address;

        $contextOptions = [];
        if ($useTls) {
            $contextOptions['ssl'] = [
                'cafile' => $this->tlsCaCert,
                'verify_peer' => true,
                'verify_peer_name' => true,
            ];
        }

        $context = stream_context_create($contextOptions);
        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client($target, $errno, $errstr, 2.0, STREAM_CLIENT_CONNECT, $context);
        if (!is_resource($socket)) {
            return null;
        }

        stream_set_blocking($socket, false);
        stream_set_read_buffer($socket, 0);
        stream_set_write_buffer($socket, 0);
        return $socket;
    }

    /**
     * @param resource $socket
     */
    private function runConnectedLoop($socket, SleeperNotifier $notifier): void {
        /** @var array<int, float> $inFlight */
        $inFlight = [];
        $writeBuffer = $this->encodeEventLine(EventType::SERVER_START);
        $readBuffer = '';

        while ($this->isStillRunning()) {
            $now = microtime(true);

            while (($rawEnvelope = $this->shiftOutbound()) !== null) {
                $envelope = $this->decodeEnvelope($rawEnvelope);
                if ($envelope === null) {
                    continue;
                }
                $writeBuffer .= $envelope['wire'];
                if ($envelope['id'] > 0) {
                    $inFlight[$envelope['id']] = $now + max(1, $envelope['timeout']);
                }
            }

            /** @var array<int, resource> $read */
            $read = [$socket];
            /** @var array<int, resource>|null $write */
            $write = $writeBuffer !== '' ? [$socket] : null;
            $except = null;

            $ready = @stream_select($read, $write, $except, 0, $writeBuffer !== '' ? 1_000 : 5_000);
            if ($ready === false) {
                break;
            }

            if ($write !== null && $write !== []) {
                $written = @fwrite($socket, $writeBuffer);
                if ($written === false) {
                    break;
                }
                if ($written > 0) {
                    $writeBuffer = substr($writeBuffer, $written);
                }
            }

            if ($read !== []) {
                $chunk = @fread($socket, 65536);
                if ($chunk === false || ($chunk === '' && feof($socket))) {
                    break;
                }
                if ($chunk !== '') {
                    $readBuffer .= $chunk;
                    $woke = false;
                    while (($newlinePos = strpos($readBuffer, "\n")) !== false) {
                        $line = trim(substr($readBuffer, 0, $newlinePos));
                        $readBuffer = substr($readBuffer, $newlinePos + 1);
                        if ($line === '') {
                            continue;
                        }

                        $decoded = $this->decodeJsonArray($line);
                        if ($decoded !== null && isset($decoded['id']) && is_int($decoded['id'])) {
                            unset($inFlight[$decoded['id']]);
                        }

                        $this->inboundQueue[] = $line;
                        $woke = true;
                    }
                    if ($woke) {
                        $notifier->wakeupSleeper();
                    }
                }
            }

            $now = microtime(true);
            $timedOut = false;
            foreach ($inFlight as $id => $deadline) {
                if ($now >= $deadline) {
                    unset($inFlight[$id]);
                    $this->pushError($id, self::STATUS_DEADLINE_EXCEEDED, 'xauthd request timed out.');
                    $timedOut = true;
                }
            }
            if ($timedOut) {
                $notifier->wakeupSleeper();
            }
        }

        if (!$this->isStillRunning()) {
            $stopLine = $this->encodeEventLine(EventType::SERVER_STOP);
            if ($stopLine !== '') {
                stream_set_blocking($socket, true);
                stream_set_timeout($socket, 1);
                @fwrite($socket, $stopLine);
                @fflush($socket);
            }
        }

        if ($inFlight !== []) {
            foreach (array_keys($inFlight) as $id) {
                $this->pushError($id, self::STATUS_UNAVAILABLE, 'Connection to xauthd lost.');
            }
            $notifier->wakeupSleeper();
        }
    }

    private function waitDisconnected(SleeperNotifier $notifier): void {
        $deadline = microtime(true) + max(1, $this->reconnectIntervalSeconds);

        while ($this->isStillRunning()) {
            $failed = false;
            while (($rawEnvelope = $this->shiftOutbound()) !== null) {
                $envelope = $this->decodeEnvelope($rawEnvelope);
                if ($envelope !== null && $envelope['id'] > 0) {
                    $this->pushError($envelope['id'], self::STATUS_UNAVAILABLE, 'xauthd daemon is unavailable.');
                    $failed = true;
                }
            }
            if ($failed) {
                $notifier->wakeupSleeper();
            }

            $remainingUs = (int)(($deadline - microtime(true)) * 1_000_000);
            if ($remainingUs <= 0) {
                break;
            }

            $sleepUs = min($remainingUs, 50_000);
            $this->synchronized(function () use ($sleepUs): void {
                if ($this->running) {
                    $this->wait($sleepUs);
                }
            });
        }
    }

    private function shiftOutbound(): ?string {
        $item = $this->outboundQueue->shift();
        return is_string($item) ? $item : null;
    }

    /**
     * @return array{id: int, timeout: int, wire: string}|null
     */
    private function decodeEnvelope(string $raw): ?array {
        $decoded = $this->decodeJsonArray($raw);
        if ($decoded === null || !isset($decoded['wire']) || !is_string($decoded['wire'])) {
            return null;
        }
        return [
            'id' => (int)($decoded['id'] ?? 0),
            'timeout' => (int)($decoded['timeout'] ?? 5),
            'wire' => $decoded['wire'],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJsonArray(string $json): ?array {
        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            return is_array($decoded) ? $decoded : null;
        } catch (JsonException) {
            return null;
        }
    }

    private function encodeEventLine(int $eventType): string {
        $payload = '';
        if ($eventType === EventType::SERVER_START && $this->rpcSecret !== '') {
            try {
                $payload = json_encode(['secret' => $this->rpcSecret], JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                return '';
            }
        }

        try {
            return json_encode([
                'event' => [
                    'server_id' => $this->serverId,
                    'type' => $eventType,
                    'username' => '',
                    'ip_address' => '',
                    'payload' => $payload,
                ],
            ], JSON_THROW_ON_ERROR) . "\n";
        } catch (JsonException) {
            return '';
        }
    }

    private function pushError(int $id, int $code, string $message): void {
        try {
            $this->inboundQueue[] = json_encode([
                'id' => $id,
                'error' => [
                    'code' => $code,
                    'message' => $message,
                ],
            ], JSON_THROW_ON_ERROR);
        } catch (JsonException) {
        }
    }
}
