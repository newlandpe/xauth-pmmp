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
use Grpc\ChannelCredentials;
use Throwable;

/**
 * Maintains thread-local persistent gRPC channels per AsyncWorker thread.
 */
class GrpcClientPool {

    /** @var array<string, AuthServiceClient> */
    private static array $clients = [];

    public static function getClient(string $grpcAddress, string $tlsCaCert): AuthServiceClient {
        $key = $grpcAddress . "\0" . $tlsCaCert;

        if (isset(self::$clients[$key])) {
            $client = self::$clients[$key];
            if ($client->getConnectivityState(false) !== \Grpc\CHANNEL_FATAL_FAILURE) {
                return $client;
            }
            self::evict($grpcAddress, $tlsCaCert);
        }

        $credentials = ChannelCredentials::createInsecure();
        if ($tlsCaCert !== '' && is_file($tlsCaCert)) {
            $pem = file_get_contents($tlsCaCert);
            if ($pem !== false) {
                $credentials = ChannelCredentials::createSsl($pem);
            }
        }

        $client = new AuthServiceClient($grpcAddress, [
            'credentials' => $credentials,
        ]);
        self::$clients[$key] = $client;

        return $client;
    }

    public static function evict(string $grpcAddress, string $tlsCaCert): void {
        $key = $grpcAddress . "\0" . $tlsCaCert;

        if (!isset(self::$clients[$key])) {
            return;
        }

        $client = self::$clients[$key];
        unset(self::$clients[$key]);

        try {
            $client->close();
        } catch (Throwable) {
        }
    }
}
