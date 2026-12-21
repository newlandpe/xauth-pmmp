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

use ChernegaSergiy\XAuth\Grpc\AuthServiceClient;
use ChernegaSergiy\XAuth\Grpc\PluginEvent;
use ChernegaSergiy\XAuth\Grpc\PluginEvent\EventType;
use Grpc\ChannelCredentials;
use JsonException;
use pmmp\thread\ThreadSafeArray;
use pocketmine\thread\Thread;
use Throwable;

/**
 * Background thread maintaining a persistent outbound ConnectServer gRPC stream
 * to send PluginEvent messages to xauthd without opening a channel per event.
 */
class DaemonEventThread extends Thread {

    private const MAX_QUEUE_SIZE = 2048;

    private bool $running = true;

    public function __construct(
        private string $grpcAddress,
        private string $serverId,
        private string $tlsCaCert,
        private int $reconnectIntervalSeconds,
        private string $autoloadPath,
        private ThreadSafeArray $outgoingEvents,
    ) {}

    public function enqueue(int $eventType, string $username, string $ipAddress, string $payload): void {
        try {
            $encoded = json_encode([
                'type' => $eventType,
                'username' => $username,
                'ip_address' => $ipAddress,
                'payload' => $payload,
            ], JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return;
        }

        $this->synchronized(function () use ($encoded): void {
            if ($this->outgoingEvents->count() >= self::MAX_QUEUE_SIZE) {
                $this->outgoingEvents->shift();
            }
            $this->outgoingEvents[] = $encoded;
            $this->notify();
        });
    }

    public function requestStop(): void {
        $this->synchronized(function (): void {
            $this->running = false;
            $this->notify();
        });
    }

    protected function onRun(): void {
        if ($this->autoloadPath !== '' && is_file($this->autoloadPath)) {
            require_once $this->autoloadPath;
        }

        while (true) {
            $raw = $this->nextEvent();
            if ($raw === null) {
                break;
            }

            $client = null;
            $stopping = false;

            try {
                $client = new AuthServiceClient($this->grpcAddress, [
                    'credentials' => $this->buildCredentials(),
                ]);
                $call = $client->ConnectServer();

                while (true) {
                    $state = $client->getConnectivityState(false);
                    if ($state === \Grpc\CHANNEL_TRANSIENT_FAILURE || $state === \Grpc\CHANNEL_FATAL_FAILURE) {
                        $this->requeue($raw);
                        break;
                    }

                    $event = $this->decodeEvent($raw);
                    if ($event !== null) {
                        $call->write($event);
                    }

                    $raw = $this->nextEvent();
                    if ($raw === null) {
                        $stopping = true;
                        break;
                    }
                }

                $call->writesDone();
                $client->close();
            } catch (Throwable) {
                if ($client !== null) {
                    try {
                        $client->close();
                    } catch (Throwable) {
                    }
                }
            }

            if ($stopping) {
                break;
            }

            $deadline = microtime(true) + max(1, $this->reconnectIntervalSeconds);
            $this->synchronized(function () use ($deadline): void {
                while ($this->running) {
                    $remainingUs = (int) (($deadline - microtime(true)) * 1_000_000);
                    if ($remainingUs <= 0) {
                        break;
                    }
                    $this->wait($remainingUs);
                }
            });
        }

        $this->sendServerStop();
    }

    private function nextEvent(): ?string {
        return $this->synchronized(function (): ?string {
            while ($this->running && $this->outgoingEvents->count() === 0) {
                $this->wait();
            }
            $item = $this->outgoingEvents->shift();
            return is_string($item) ? $item : null;
        });
    }

    private function decodeEvent(string $raw): ?PluginEvent {
        try {
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (!is_array($data)) {
            return null;
        }

        return (new PluginEvent())
            ->setServerId($this->serverId)
            ->setType((int)($data['type'] ?? 0))
            ->setUsername((string)($data['username'] ?? ''))
            ->setIpAddress((string)($data['ip_address'] ?? ''))
            ->setPayload((string)($data['payload'] ?? ''));
    }

    private function sendServerStop(): void {
        try {
            $client = new AuthServiceClient($this->grpcAddress, [
                'credentials' => $this->buildCredentials(),
            ]);
            $call = $client->ConnectServer([], ['timeout' => 1_000_000]);
            $stopEvent = (new PluginEvent())
                ->setServerId($this->serverId)
                ->setType(EventType::SERVER_STOP);

            $call->write($stopEvent);
            $call->writesDone();
            $call->getStatus();
            $client->close();
        } catch (Throwable) {
        }
    }

    private function requeue(string $raw): void {
        $this->synchronized(function () use ($raw): void {
            if ($this->outgoingEvents->count() < self::MAX_QUEUE_SIZE) {
                $this->outgoingEvents[] = $raw;
            }
        });
    }

    private function buildCredentials(): ?ChannelCredentials {
        if ($this->tlsCaCert !== '' && is_file($this->tlsCaCert)) {
            $pem = file_get_contents($this->tlsCaCert);
            if ($pem !== false) {
                return ChannelCredentials::createSsl($pem);
            }
        }
        return ChannelCredentials::createInsecure();
    }
}
