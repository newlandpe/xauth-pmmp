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

use pocketmine\scheduler\AsyncTask;
use pocketmine\Server;

/**
 * Persists encoded session tokens atomically off the PocketMine-MP main thread.
 */
class SaveSessionStoreTask extends AsyncTask {

    public function __construct(
        private string $filePath,
        private string $encodedJson,
    ) {}

    public function onRun(): void {
        $tmpPath = $this->filePath . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmpPath, $this->encodedJson, LOCK_EX) === false) {
            $this->setResult(sprintf('Failed to write temporary session store file: %s', $tmpPath));
            return;
        }
        @chmod($tmpPath, 0600);
        if (!@rename($tmpPath, $this->filePath)) {
            @unlink($tmpPath);
            $this->setResult(sprintf('Failed to replace session store file: %s', $this->filePath));
            return;
        }
        $this->setResult(null);
    }

    public function onCompletion(): void {
        $result = $this->getResult();
        if (is_string($result) && $result !== '') {
            Server::getInstance()->getLogger()->warning($result);
        }
    }
}
