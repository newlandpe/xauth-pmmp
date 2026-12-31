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

namespace Newlandpe\XAuth\Presentation\Form;

use Newlandpe\Language\TranslatorInterface;
use Newlandpe\XAuth\Application\Auth\AuthenticationFacade;
use Newlandpe\XAuth\Application\Auth\Pipeline\AuthenticationFlowManager;
use Newlandpe\XAuth\Domain\Exception\DaemonUnavailableException;
use Newlandpe\XAuth\Infrastructure\Daemon\SessionTokenStore;
use Newlandpe\XAuth\Infrastructure\Daemon\XAuthDaemonClient;
use jojoe77777\FormAPI\CustomForm;
use jojoe77777\FormAPI\SimpleForm;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use SOFe\AwaitGenerator\Await;
use Throwable;

class AccountFormManager {

    public function __construct(
        private readonly PluginBase $plugin,
        private readonly TranslatorInterface $translator,
        private readonly AccountMenuIcons $menuIcons,
        private readonly AuthenticationFacade $authenticationService,
        private readonly AuthenticationFlowManager $authenticationFlowManager,
        private readonly SessionTokenStore $sessionTokenStore,
        private readonly XAuthDaemonClient $daemonClient,
    ) {}

    public function open(Player $player): void {
        if (!$this->authenticationService->isPlayerAuthenticated($player)) {
            $player->sendMessage($this->translator->translateFor($player, 'messages.not_logged_in'));
            return;
        }

        $this->request($player, 'status', [], function (array $result) use ($player): void {
            $this->showMenu($player, (bool)($result['has_2fa'] ?? false));
        });
    }

    /** @param callable(array<string, mixed>): void $onSuccess */
    private function request(Player $player, string $action, array $fields, callable $onSuccess): void {
        $sessionToken = $this->sessionTokenStore->get($player->getName());
        if ($sessionToken === null) {
            $this->requireLoginAgain($player);
            return;
        }

        Await::g2c(
            $this->daemonClient->manageAccount(
                $sessionToken,
                $player->getNetworkSession()->getIp(),
                $action,
                $fields,
            ),
            function (array $result) use ($player, $onSuccess): void {
                if (!$player->isOnline()) {
                    return;
                }
                if (($result['success'] ?? false) !== true) {
                    $this->showActionError($player, (string)($result['code'] ?? ''));
                    return;
                }
                $onSuccess($result);
            },
            function (Throwable $error) use ($player): void {
                if (!$player->isOnline()) {
                    return;
                }
                if ($error instanceof DaemonUnavailableException) {
                    $player->sendMessage($this->translator->translateFor($player, 'messages.daemon_unavailable'));
                    return;
                }
                $this->plugin->getLogger()->error('Account action failed: ' . $error->getMessage());
                $player->sendMessage($this->translator->translateFor($player, 'messages.unexpected_error'));
            }
        );
    }

    private function showMenu(Player $player, bool $has2fa): void {
        $form = new SimpleForm(function (Player $player, ?int $choice) use ($has2fa): void {
            if ($choice === null) {
                return;
            }
            match ($choice) {
                0 => $this->showPasswordForm($player, $has2fa),
                1 => $has2fa ? $this->showDisableTotpForm($player) : $this->showBeginTotpSetupForm($player),
                2 => $this->loadSessions($player, $has2fa),
                default => null,
            };
        });
        $form->setTitle($this->text($player, 'forms.account.title'));
        $form->setContent($this->text($player, 'forms.account.content'));
        $this->menuIcons->changePassword->addButton(
            $form,
            $this->text($player, 'forms.account.change_password_button')
        );
        $this->menuIcons->twoFactor->addButton(
            $form,
            $this->text(
                $player,
                $has2fa ? 'forms.account.disable_totp_button' : 'forms.account.enable_totp_button'
            )
        );
        $this->menuIcons->endSessions->addButton(
            $form,
            $this->text($player, 'forms.account.manage_sessions_button')
        );
        $player->sendForm($form);
    }

    private function loadSessions(Player $player, bool $has2fa): void {
        $this->request($player, 'list_sessions', [], function (array $result) use ($player, $has2fa): void {
            $sessions = $result['sessions'] ?? [];
            if (!is_array($sessions)) {
                $sessions = [];
            }
            $sessions = array_values(array_filter(
                $sessions,
                static fn(mixed $session): bool => is_array($session) && (int)($session['id'] ?? 0) > 0
            ));
            /** @var list<array<string, mixed>> $sessions */
            $this->showSessionsList($player, $has2fa, $sessions);
        });
    }

    /** @param list<array<string, mixed>> $sessions */
    private function showSessionsList(Player $player, bool $has2fa, array $sessions): void {
        $form = new SimpleForm(function (Player $player, ?int $choice) use ($has2fa, $sessions): void {
            if ($choice === null) {
                return;
            }
            if ($choice === 0) {
                $this->showEndOtherSessionsForm($player, $has2fa);
                return;
            }
            if ($choice === count($sessions) + 1) {
                $this->showMenu($player, $has2fa);
                return;
            }
            $session = $sessions[$choice - 1] ?? null;
            if (is_array($session)) {
                $this->showSessionDetails($player, $has2fa, $session);
            }
        });
        $form->setTitle($this->text($player, 'forms.account.sessions.title'));
        $form->setContent($this->text(
            $player,
            $sessions === [] ? 'forms.account.sessions.empty' : 'forms.account.sessions.content'
        ));
        $this->menuIcons->endAllSessions->addButton(
            $form,
            $this->text($player, 'forms.account.sessions.end_all_button')
        );
        foreach ($sessions as $session) {
            $isCurrent = (bool)($session['is_current'] ?? false);
            $icon = $isCurrent ? $this->menuIcons->activeSession : $this->menuIcons->session;
            $icon->addButton(
                $form,
                $this->text(
                    $player,
                    $isCurrent ? 'forms.account.sessions.active_entry' : 'forms.account.sessions.entry',
                    [
                        'ip' => (string)($session['ip_address'] ?? ''),
                        'created_at' => $this->formatSessionTimestamp($session['created_at'] ?? 0),
                    ]
                )
            );
        }
        $this->menuIcons->back->addButton(
            $form,
            $this->text($player, 'forms.account.sessions.back_button')
        );
        $player->sendForm($form);
    }

    /** @param array<string, mixed> $session */
    private function showSessionDetails(Player $player, bool $has2fa, array $session): void {
        $sessionId = (int)($session['id'] ?? 0);
        $isCurrent = (bool)($session['is_current'] ?? false);
        if ($sessionId <= 0) {
            $this->loadSessions($player, $has2fa);
            return;
        }

        $form = new SimpleForm(function (Player $player, ?int $choice) use ($sessionId, $has2fa, $isCurrent): void {
            if ($choice === null) {
                return;
            }
            if (!$isCurrent && $choice === 0) {
                $this->showEndSessionForm($player, $has2fa, $sessionId);
                return;
            }
            if ($choice === ($isCurrent ? 0 : 1)) {
                $this->loadSessions($player, $has2fa);
            }
        });
        $form->setTitle($this->text($player, 'forms.account.sessions.details_title'));
        $form->setContent($this->text(
            $player,
            $isCurrent ? 'forms.account.sessions.active_details' : 'forms.account.sessions.details',
            [
                'ip' => (string)($session['ip_address'] ?? ''),
                'created_at' => $this->formatSessionTimestamp($session['created_at'] ?? 0),
                'expires_at' => $this->formatSessionTimestamp($session['expires_at'] ?? 0),
            ]
        ));
        if (!$isCurrent) {
            $this->menuIcons->endSession->addButton(
                $form,
                $this->text($player, 'forms.account.sessions.end_button')
            );
        }
        $this->menuIcons->back->addButton(
            $form,
            $this->text($player, 'forms.account.sessions.back_button')
        );
        $player->sendForm($form);
    }

    private function showEndSessionForm(Player $player, bool $has2fa, int $sessionId): void {
        $form = new CustomForm(function (Player $player, ?array $data) use ($has2fa, $sessionId): void {
            if ($data === null) {
                $this->loadSessions($player, $has2fa);
                return;
            }
            $fields = [
                'session_id' => $sessionId,
                'current_password' => (string)($data['current_password'] ?? ''),
            ];
            if ($has2fa) {
                $fields['totp_code'] = trim((string)($data['totp_code'] ?? ''));
            }
            $this->request($player, 'end_session', $fields, function () use ($player, $has2fa): void {
                $player->sendMessage($this->text($player, 'messages.account_session_ended'));
                $this->loadSessions($player, $has2fa);
            });
        });
        $form->setTitle($this->text($player, 'forms.account.sessions.end_title'));
        $form->addLabel($this->text($player, 'forms.account.sessions.end_content'));
        $form->addInput($this->text($player, 'forms.account.current_password_label'), '', null, 'current_password');
        if ($has2fa) {
            $form->addInput($this->text($player, 'forms.account.totp_code_label'), '123456', null, 'totp_code');
        }
        $player->sendForm($form);
    }

    private function formatSessionTimestamp(mixed $timestamp): string {
        $timestamp = (int)$timestamp;
        return $timestamp > 0 ? date('Y-m-d H:i:s', $timestamp) : '—';
    }

    private function showPasswordForm(Player $player, bool $has2fa): void {
        $form = new CustomForm(function (Player $player, ?array $data) use ($has2fa): void {
            if ($data === null) {
                return;
            }
            $currentPassword = (string)($data['current_password'] ?? '');
            $newPassword = (string)($data['new_password'] ?? '');
            $confirmPassword = (string)($data['confirm_password'] ?? '');
            if ($newPassword !== $confirmPassword) {
                $player->sendMessage($this->text($player, 'messages.password_mismatch'));
                return;
            }
            $fields = [
                'current_password' => $currentPassword,
                'new_password' => $newPassword,
                'end_other_sessions' => (bool)($data['end_other_sessions'] ?? true),
            ];
            if ($has2fa) {
                $fields['totp_code'] = trim((string)($data['totp_code'] ?? ''));
            }
            $this->request($player, 'change_password', $fields, function (array $result) use ($player, $has2fa): void {
                $player->sendMessage($this->text($player, 'messages.account_password_changed'));
                $this->showMenu($player, $has2fa);
            });
        });
        $form->setTitle($this->text($player, 'forms.account.password.title'));
        $form->addLabel($this->text($player, 'forms.account.password.content'));
        $form->addInput($this->text($player, 'forms.account.current_password_label'), '', null, 'current_password');
        $form->addInput($this->text($player, 'forms.account.new_password_label'), '', null, 'new_password');
        $form->addInput($this->text($player, 'forms.account.confirm_password_label'), '', null, 'confirm_password');
        if ($has2fa) {
            $form->addInput($this->text($player, 'forms.account.totp_code_label'), '123456', null, 'totp_code');
        }
        $form->addToggle(
            $this->text($player, 'forms.account.end_other_sessions_toggle_label'),
            true,
            'end_other_sessions'
        );
        $player->sendForm($form);
    }

    private function showBeginTotpSetupForm(Player $player): void {
        $form = new CustomForm(function (Player $player, ?array $data): void {
            if ($data === null) {
                return;
            }
            $this->request(
                $player,
                'begin_totp_setup',
                ['current_password' => (string)($data['current_password'] ?? '')],
                function (array $result) use ($player): void {
                    $secret = (string)($result['totp_secret'] ?? '');
                    $uri = (string)($result['otpauth_uri'] ?? '');
                    if ($secret === '' || $uri === '') {
                        $player->sendMessage($this->text($player, 'messages.unexpected_error'));
                        return;
                    }
                    $this->showConfirmTotpSetupForm($player, $secret, $uri);
                }
            );
        });
        $form->setTitle($this->text($player, 'forms.account.setup_totp.title'));
        $form->addLabel($this->text($player, 'forms.account.setup_totp.content'));
        $form->addInput($this->text($player, 'forms.account.current_password_label'), '', null, 'current_password');
        $player->sendForm($form);
    }

    private function showConfirmTotpSetupForm(Player $player, string $secret, string $uri): void {
        $form = new CustomForm(function (Player $player, ?array $data) use ($secret): void {
            if ($data === null) {
                return;
            }
            $this->request(
                $player,
                'confirm_totp_setup',
                [
                    'current_password' => (string)($data['current_password'] ?? ''),
                    'totp_secret' => $secret,
                    'totp_code' => trim((string)($data['totp_code'] ?? '')),
                ],
                function () use ($player): void {
                    $player->sendMessage($this->text($player, 'messages.account_totp_enabled'));
                    $this->showMenu($player, true);
                }
            );
        });
        $form->setTitle($this->text($player, 'forms.account.setup_totp.title'));
        $form->addLabel($this->text($player, 'forms.account.setup_totp_uri', ['uri' => $uri]));
        $form->addInput($this->text($player, 'forms.account.current_password_label'), '', null, 'current_password');
        $form->addInput($this->text($player, 'forms.account.totp_code_label'), '123456', null, 'totp_code');
        $player->sendForm($form);
    }

    private function showDisableTotpForm(Player $player): void {
        $form = new CustomForm(function (Player $player, ?array $data): void {
            if ($data === null) {
                return;
            }
            $this->request(
                $player,
                'disable_totp',
                [
                    'current_password' => (string)($data['current_password'] ?? ''),
                    'totp_code' => trim((string)($data['totp_code'] ?? '')),
                ],
                function () use ($player): void {
                    $player->sendMessage($this->text($player, 'messages.account_totp_disabled'));
                    $this->showMenu($player, false);
                }
            );
        });
        $form->setTitle($this->text($player, 'forms.account.disable_totp.title'));
        $form->addLabel($this->text($player, 'forms.account.disable_totp.content'));
        $form->addInput($this->text($player, 'forms.account.current_password_label'), '', null, 'current_password');
        $form->addInput($this->text($player, 'forms.account.totp_code_label'), '123456', null, 'totp_code');
        $player->sendForm($form);
    }

    private function showEndOtherSessionsForm(Player $player, bool $has2fa): void {
        $form = new CustomForm(function (Player $player, ?array $data) use ($has2fa): void {
            if ($data === null) {
                $this->loadSessions($player, $has2fa);
                return;
            }
            $fields = ['current_password' => (string)($data['current_password'] ?? '')];
            if ($has2fa) {
                $fields['totp_code'] = trim((string)($data['totp_code'] ?? ''));
            }
            $this->request($player, 'end_other_sessions', $fields, function (array $result) use ($player, $has2fa): void {
                $player->sendMessage($this->text($player, 'messages.account_sessions_ended', [
                    'count' => (string)($result['sessions_ended'] ?? 0),
                ]));
                $this->loadSessions($player, $has2fa);
            });
        });
        $form->setTitle($this->text($player, 'forms.account.end_sessions.title'));
        $form->addLabel($this->text($player, 'forms.account.end_sessions.content'));
        $form->addInput($this->text($player, 'forms.account.current_password_label'), '', null, 'current_password');
        if ($has2fa) {
            $form->addInput($this->text($player, 'forms.account.totp_code_label'), '123456', null, 'totp_code');
        }
        $player->sendForm($form);
    }

    private function showActionError(Player $player, string $code): void {
        $key = match ($code) {
            'invalid_session' => 'messages.account_session_invalid',
            'account_locked' => 'messages.error_account_locked',
            'invalid_password' => 'messages.error_invalid_password',
            'invalid_totp' => 'messages.error_invalid_totp',
            'password_empty' => 'messages.account_password_empty',
            'password_unchanged' => 'messages.account_password_unchanged',
            'totp_already_enabled' => 'messages.account_totp_already_enabled',
            'totp_not_enabled' => 'messages.account_totp_not_enabled',
            'session_not_found' => 'messages.account_session_not_found',
            'current_session' => 'messages.account_current_session_protected',
            default => 'messages.unexpected_error',
        };
        $player->sendMessage($this->text($player, $key));
        if ($code === 'invalid_session') {
            $this->requireLoginAgain($player);
        }
    }

    private function requireLoginAgain(Player $player): void {
        $this->authenticationService->deauthenticatePlayer($player);
        $this->sessionTokenStore->remove($player->getName());
        $this->authenticationFlowManager->startAuthenticationFlow($player);
    }

    /** @param array<string, string> $arguments */
    private function text(Player $player, string $key, array $arguments = []): string {
        return $this->translator->translateFor($player, $key, $arguments);
    }
}
