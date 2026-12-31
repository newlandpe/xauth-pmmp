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

namespace Newlandpe\XAuth\Presentation\Command;

use Newlandpe\Language\TranslatorInterface;
use Newlandpe\XAuth\Presentation\Form\AccountFormManager;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\plugin\PluginOwned;
use pocketmine\plugin\PluginOwnedTrait;

class AccountCommand extends Command implements PluginOwned {
    use PluginOwnedTrait;

    public function __construct(
        private readonly AccountFormManager $accountFormManager,
        private readonly TranslatorInterface $translator,
        private readonly PluginBase $plugin
    ) {
        parent::__construct(
            'account',
            $this->translator->translate($this->translator->getDefaultLocale(), 'messages.account_command_description', [], null),
            $this->translator->translate($this->translator->getDefaultLocale(), 'messages.account_command_usage', [], null)
        );
        $this->setPermission('xauth.command.account');
    }

    public function execute(CommandSender $sender, string $label, array $args): bool {
        if (!$sender instanceof Player) {
            $sender->sendMessage($this->translator->translateFor($sender, 'messages.command_only_in_game'));
            return false;
        }
        if (count($args) !== 0) {
            $sender->sendMessage($this->translator->translateFor($sender, 'messages.account_usage'));
            return false;
        }

        $this->accountFormManager->open($sender);
        return true;
    }

    public function getOwningPlugin(): PluginBase {
        return $this->plugin;
    }
}
