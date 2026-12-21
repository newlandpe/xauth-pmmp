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

use JsonException;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\scheduler\TaskHandler;

/**
 * Persists xauthd session JWTs locally by lowercase username so auto-login
 * can call ValidateSession across PocketMine-MP server restarts.
 */
class SessionTokenStore {

    private const FLUSH_DELAY_TICKS = 100;

    private string $filePath;

    /** @var array<string, string> */
    private array $tokens = [];

    private bool $dirty = false;
    private ?TaskHandler $flushTask = null;

    public function __construct(private PluginBase $plugin) {
        $this->filePath = rtrim($this->plugin->getDataFolder(), "/\\") . DIRECTORY_SEPARATOR . "sessions.json";
        $this->load();
    }

    public function get(string $username): ?string {
        $key = strtolower($username);
        $token = $this->tokens[$key] ?? null;
        if ($token !== null && $this->isTokenExpired($token, time())) {
            unset($this->tokens[$key]);
            $this->dirty = true;
            $this->scheduleFlush();
            return null;
        }
        return $token;
    }

    public function set(string $username, string $token): void {
        $key = strtolower($username);
        if (($this->tokens[$key] ?? null) === $token) {
            return;
        }
        $this->tokens[$key] = $token;
        $this->dirty = true;
        $this->scheduleFlush();
    }

    public function remove(string $username): void {
        $key = strtolower($username);
        if (!isset($this->tokens[$key])) {
            return;
        }
        unset($this->tokens[$key]);
        $this->dirty = true;
        $this->scheduleFlush();
    }

    public function pruneExpired(?int $now = null): int {
        $cutoff = $now ?? time();
        $removed = 0;

        foreach ($this->tokens as $key => $token) {
            if ($this->isTokenExpired($token, $cutoff)) {
                unset($this->tokens[$key]);
                $removed++;
            }
        }

        if ($removed > 0) {
            $this->dirty = true;
        }

        return $removed;
    }

    public function load(): void {
        if (!is_file($this->filePath)) {
            $this->tokens = [];
            return;
        }

        $raw = @file_get_contents($this->filePath);
        if ($raw === false || $raw === "") {
            $this->tokens = [];
            return;
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($decoded)) {
                $this->tokens = [];
                return;
            }
            $this->tokens = array_filter(
                $decoded,
                static fn ($v, $k): bool => is_string($k) && is_string($v) && $v !== "",
                ARRAY_FILTER_USE_BOTH
            );
            $this->pruneExpired();
        } catch (JsonException $e) {
            $this->plugin->getLogger()->warning("Failed to parse sessions.json, starting empty: " . $e->getMessage());
            $this->tokens = [];
        }
    }

    public function save(): void {
        if ($this->flushTask !== null) {
            $this->flushTask->cancel();
            $this->flushTask = null;
        }

        if (!$this->dirty && is_file($this->filePath)) {
            return;
        }

        $this->pruneExpired();

        try {
            $encoded = json_encode($this->tokens, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $this->plugin->getLogger()->error("Failed to encode sessions.json: " . $e->getMessage());
            return;
        }

        $tmpPath = $this->filePath . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmpPath, $encoded, LOCK_EX) === false) {
            $this->plugin->getLogger()->warning(sprintf('Failed to write temporary session store file: %s', $tmpPath));
            return;
        }
        @chmod($tmpPath, 0600);
        if (!@rename($tmpPath, $this->filePath)) {
            @unlink($tmpPath);
            $this->plugin->getLogger()->warning(sprintf('Failed to replace session store file: %s', $this->filePath));
            return;
        }

        $this->dirty = false;
    }

    private function scheduleFlush(): void {
        if ($this->flushTask !== null) {
            return;
        }

        $this->flushTask = $this->plugin->getScheduler()->scheduleDelayedTask(
            new ClosureTask(function (): void {
                $this->flushTask = null;
                $this->flushAsync();
            }),
            self::FLUSH_DELAY_TICKS
        );
    }

    private function flushAsync(): void {
        if (!$this->dirty) {
            return;
        }

        $this->pruneExpired();

        try {
            $encoded = json_encode($this->tokens, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $this->plugin->getLogger()->error("Failed to encode sessions.json: " . $e->getMessage());
            return;
        }

        $this->dirty = false;
        $this->plugin->getServer()->getAsyncPool()->submitTask(new SaveSessionStoreTask($this->filePath, $encoded));
    }

    private function isTokenExpired(string $token, int $now): bool {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return false;
        }

        $decoded = base64_decode(strtr($parts[1], '-_', '+/'), true);
        if ($decoded === false) {
            return false;
        }

        try {
            $claims = json_decode($decoded, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return false;
        }

        return is_array($claims) && isset($claims['exp']) && is_numeric($claims['exp']) && (int)$claims['exp'] <= $now;
    }
}
