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

namespace Newlandpe\XAuth\Infrastructure\Daemon;

use Newlandpe\XAuth\Infrastructure\Daemon\Dto\AuthStepResult;
use Newlandpe\XAuth\Infrastructure\Daemon\Dto\PlayerInfoResult;
use Newlandpe\XAuth\Infrastructure\Daemon\Dto\SessionValidationResult;
use Generator;
use pocketmine\plugin\PluginBase;

/**
 * Asynchronous NDJSON-RPC client for xauthd backed by the persistent DaemonStreamManager socket.
 */
class XAuthDaemonClient {

    public function __construct(
        private PluginBase $plugin,
        private DaemonStreamManager $streamManager,
    ) {}

    public function getServerId(): string {
        return (string)($this->plugin->getConfig()->getNested('xauthd.server_id') ?? 'pmmp-1');
    }

    public function processAuthStep(
        string $username,
        string $ipAddress,
        string $stepType,
        string $inputData = '',
        string $flowToken = '',
    ): Generator {
        /** @var array<string, mixed> $data */
        $data = yield from $this->call('ProcessAuthStep', [
            'username' => $username,
            'ip_address' => $ipAddress,
            'server_id' => $this->getServerId(),
            'step_type' => $stepType,
            'input_data' => $inputData,
            'flow_token' => $flowToken,
        ]);

        return new AuthStepResult(
            (bool)($data['success'] ?? false),
            (string)($data['message'] ?? ''),
            (string)($data['next_action'] ?? ''),
            (string)($data['session_token'] ?? ''),
            (string)($data['flow_token'] ?? ''),
            (string)($data['action_payload'] ?? ''),
            (int)($data['error_code'] ?? 0),
        );
    }

    public function validateSession(string $sessionToken, string $ipAddress): Generator {
        /** @var array<string, mixed> $data */
        $data = yield from $this->call('ValidateSession', [
            'session_token' => $sessionToken,
            'ip_address' => $ipAddress,
        ]);

        return $this->sessionResult($data);
    }

    /** @return Generator<mixed, mixed, mixed, SessionValidationResult> */
    public function bindProxySession(string $username, string $ipAddress, string $connectionId, string $sessionToken): Generator {
        $params = $this->proxyParams($username, $ipAddress, $connectionId);
        $params['session_token'] = $sessionToken;
        $data = yield from $this->call('BindProxySession', $params);
        return $this->sessionResult($data);
    }

    /** @return Generator<mixed, mixed, mixed, SessionValidationResult> */
    public function resumeProxySession(string $username, string $ipAddress, string $connectionId): Generator {
        $data = yield from $this->call('ResumeProxySession', $this->proxyParams($username, $ipAddress, $connectionId));
        return $this->sessionResult($data);
    }

    /** @return Generator<mixed, mixed, mixed, bool> */
    public function endProxySession(string $username, string $ipAddress, string $connectionId): Generator {
        $data = yield from $this->call('EndSession', $this->proxyParams($username, $ipAddress, $connectionId));
        return ($data['success'] ?? false) === true;
    }

    /** @return array<string, string> */
    private function proxyParams(string $username, string $ipAddress, string $connectionId): array {
        return [
            'username' => $username,
            'ip_address' => $ipAddress,
            'connection_id' => $connectionId,
        ];
    }

    /** @param array<string, mixed> $data */
    private function sessionResult(array $data): SessionValidationResult {
        return new SessionValidationResult(
            ($data['is_valid'] ?? false) === true,
            (string)($data['username'] ?? ''),
            (int)($data['expires_at'] ?? 0),
        );
    }

    public function endSession(string $username, string $sessionToken): Generator {
        /** @var array<string, mixed> $data */
        $data = yield from $this->call('EndSession', [
            'username' => $username,
            'session_token' => $sessionToken,
        ]);

        return (bool)($data['success'] ?? false);
    }

    public function getPlayerInfo(string $targetUsername, string $requestorId = 'pmmp'): Generator {
        /** @var array<string, mixed> $data */
        $data = yield from $this->call('GetPlayerInfo', [
            'target_username' => $targetUsername,
            'requestor_id' => $requestorId,
        ]);

        return new PlayerInfoResult(
            (bool)($data['exists'] ?? false),
            (string)($data['username'] ?? $targetUsername),
            (bool)($data['is_banned'] ?? false),
            (bool)($data['has_2fa'] ?? false),
            (string)($data['last_ip'] ?? ''),
            (int)($data['last_login'] ?? 0),
            (int)($data['failed_attempts'] ?? 0),
        );
    }

    public function forcePasswordChange(string $targetUsername, bool $immediateKick): Generator {
        /** @var array<string, mixed> $data */
        $data = yield from $this->call('ForcePasswordChange', [
            'target_username' => $targetUsername,
            'immediate_kick' => $immediateKick,
        ]);

        return (bool)($data['success'] ?? false);
    }

    /**
     * @param array<string, string|int|bool> $fields
     * @return Generator<mixed, mixed, mixed, array<string, mixed>>
     */
    public function manageAccount(string $sessionToken, string $ipAddress, string $action, array $fields = []): Generator {
        /** @var array<string, mixed> $data */
        $data = yield from $this->call('ManageAccount', [
            'action' => $action,
            'session_token' => $sessionToken,
            'ip_address' => $ipAddress,
            ...$fields,
        ]);

        return $data;
    }

    /**
     * @param array<string, mixed> $args
     */
    private function call(string $method, array $args): Generator {
        $timeoutSeconds = (int)($this->plugin->getConfig()->getNested('xauthd.request_timeout_seconds') ?? 5);
        return yield from $this->streamManager->callRpc($method, $args, $timeoutSeconds);
    }
}
