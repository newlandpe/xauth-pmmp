[![Stand With Ukraine](https://raw.githubusercontent.com/vshymanskyy/StandWithUkraine/main/banner-direct.svg)](https://stand-with-ukraine.pp.ua)

# <img src=".github/logo.png" align="right" width="128" alt="XAuth logo">XAuth (`xauth-pmmp`) [![Build](https://github.com/newlandpe/xauth-pmmp/actions/workflows/build.yml/badge.svg)](https://github.com/newlandpe/xauth-pmmp/actions/workflows/build.yml)

> [!CAUTION]
> **Experimental Software Notice**
>
> `xauth-pmmp` v2.0 is a rewrite of XAuth designed to operate as a thin PocketMine-MP / Axolotl-PM 5 client plugin for the centralized [`xauthd`](https://github.com/newlandpe/xauthd) authentication daemon over a single persistent TCP/TLS NDJSON-RPC socket.
>
> - **Works out of the box** on standard PocketMine-MP / Axolotl-PM PHP binaries — no `ext-grpc` or `ext-protobuf` required.
> - Backward compatibility with v1.x local SQLite/MySQL storage is **not** provided; accounts, password hashes, brute-force lockouts, TOTP secrets, and sessions live in `xauthd`.

PocketMine-MP / Axolotl-PM 5 authentication plugin powered by the centralized [`xauthd`](https://github.com/newlandpe/xauthd) Rust daemon.

## Features

- **Centralized `xauthd` Authentication:** Delegates registration, login, and TOTP 2FA verification to `xauthd` over a single multiplexed non-blocking TCP/TLS NDJSON-RPC socket without storing passwords or running local SQL queries in PocketMine-MP.
- **Auto-Login Sessions:** Caches `xauthd` session JWTs locally (`sessions.json`) and validates them on join via `ValidateSession` (with `xauthd` IP verification modes and ban/password-reset checks).
- **Dynamic Authentication Flows:** Follows `register_chain` and `login_chain` defined in `xauthd.toml`, and lets third-party PocketMine-MP plugins register custom `AuthenticationStep` handlers (e.g. captchas).
- **Real-Time Daemon Stream:** Shares the persistent background TCP/TLS socket to handle instant `xauthd` commands (`KICK_PLAYER`, `SEND_MESSAGE`, `REQUIRE_REAUTH`) and resolve dynamic OAuth2 scopes via `FetchScopesEvent`.
- **Player Protection & Restrictions:** Saves and hides unauthenticated players' full state (inventory, armor, effects, health, XP, gamemode, safe-spawn teleport, visibility) and blocks configurable actions until login completes.
- **Forms & Titles UI:** Optional `libFormAPI` login, registration, and TOTP forms as well as customizable titles.
- **Player Account Management:** `/account` lets authenticated players change their password, enable or disable TOTP 2FA, and end other sessions. Account changes require the current password and, when enabled, a valid 2FA code.
- **Admin Controls:** In-game `/xauth` commands for account lookup (`GetPlayerInfo`), forced password changes (`ForcePasswordChange`), online session management, and configuration reload.
- **Multi-language Support:** Per-locale ICU translations powered by `libLanguage` (`en_US`, `uk_UA`, `id_ID`).
- **[PlaceholderAPI](https://github.com/MohamadRZ4/Placeholder) Integration:** Display authentication status and online counts through placeholders.
- **ScoreHud Integration:** Show authentication, registration, lock status, and online player counts on scoreboards.
- **WaterdogPE & GeoIP Protection:** Handles real player IP and XUID behind WaterdogPE proxy, enforces concurrent IP join limits, and supports GeoIP whitelist/blacklist filtering.

## Architecture

Instead of storing passwords or running database queries inside PocketMine-MP, `xauth-pmmp` delegates security-critical logic to `xauthd` over a single persistent NDJSON-RPC TCP/TLS connection while managing in-game player protection locally:

- **`xauthd` (Central Core):** User accounts, Argon2id/Bcrypt password hashing, dynamic `[auth_flow]` chains, TOTP 2FA, rate limiting, session JWT validation (`ValidateSession`), and OAuth2/OIDC web flows.
- **`xauth-pmmp` (Game Server Plugin):** Player state protection (inventory/effects/gamemode/teleport), movement/chat/action restrictions, forms & titles, ScoreHud/PlaceholderAPI integration, WaterdogPE/GeoIP checks, and custom in-game steps (e.g. `captcha`) over the multiplexed `DaemonRpcThread` socket.

## Prerequisites

1. **Running `xauthd` daemon:** Set up and start [`xauthd`](https://github.com/newlandpe/xauthd) (`rpc_address`, `templates/`, database).
2. **Standard PocketMine-MP / Axolotl-PM 5 PHP binary:** No extra PHP extensions (`ext-grpc` / `ext-protobuf`) are needed; `xauth-pmmp` only uses built-in PHP streams and JSON.
3. **Virions (if building from source):** `sof3/await-generator`, `jojoe77777/FormAPI`, and `newlandpe/libLanguage`.

## Installation

To bring XAuth online, install the plugin and connect it to your `xauthd` instance:

1. Clone or download `xauth-pmmp` into your server's plugin workspace (or drop the prebuilt `XAuth.phar` into `plugins/`).
2. Start your PocketMine-MP / Axolotl-PM server once to generate `plugin_data/XAuth/config.yml`, then stop it.
3. Edit `plugin_data/XAuth/config.yml` to point to your `xauthd` NDJSON-RPC instance:
   ```yaml
   xauthd:
     rpc_address: "127.0.0.1:50052"
     server_id: "pmmp-1"
     tls_ca_cert: ""
     request_timeout_seconds: 5
     reconnect_interval_seconds: 5
     auto_login_enabled: true
     auto_complete_unhandled_steps: false
   ```
4. Make sure `xauthd`'s RPC port (`50052`) is firewalled or bound to a private network — only trusted game servers should be able to reach it.
5. Start the server. On startup, the plugin opens a single persistent TCP/TLS connection (`SERVER_START`) to `xauthd`.

## Configuration Split (`xauthd.toml` vs `config.yml`)

| Responsibility | Where to Configure |
| --- | --- |
| Database (`sqlite` / `mysql` / `postgres`), password hashing, rate limiting, TOTP requirement, `register_chain` / `login_chain`, session IP check (`strict` / `subnet` / `off`) | `xauthd.toml` |
| `xauthd` NDJSON-RPC endpoint & `server_id`, auto-login local token cache, login timeout, forms/titles, restrictions, safe teleport, player visibility, GeoIP, WaterdogPE fix | `plugin_data/XAuth/config.yml` |

The `/account` forms use configurable resource-pack texture paths from the `button-icons` section. Their default icons are included in the shared [NewLand Plugin Icons](https://github.com/newlandpe/plugin-icons-rp) resource pack; add its default or `colored` variant to the server's resource stack to display them.

Local auto-login session tokens are cached in `plugin_data/XAuth/sessions.json` (persisted asynchronously with debouncing and automatic pruning of expired JWTs) and validated against `xauthd` via `ValidateSession(session_token, ip_address)` on join.

> [!TIP]
> For high-concurrency servers or heavy registration spikes, configure **PostgreSQL** or **MySQL** in `xauthd.toml` instead of SQLite to avoid SQLite write-lock contention.

## WaterdogPE network sessions

A player can log in on the lobby and switch to survival without repeating the authentication chain. The destination asks `xauthd` to resume the session using the fingerprint of the current WaterdogPE connection. Each backend keeps its own files. No extra proxy plugin is required.

1. Upgrade `xauthd` first. Set a non-empty `network.rpc_secret` in `xauthd.toml` and configure the same secret on **all** RPC clients. Restrict the RPC listener to trusted clients.
2. Enable `use_login_extras` in WaterdogPE. Restrict backend ports to the proxy. Use a WaterdogPE build that signs downstream logins with a different key for each upstream connection.
3. Merge the following settings into each backend's XAuth configuration. Use unique server IDs and the actual source IP of the proxy. Restart the backends.

```yaml
xauthd:
  server_id: "lobby-1" # use "survival-1" on the other backend
  rpc_secret: "<same secret as xauthd>"
  network_sessions:
    enabled: true
    provider: "waterdogpe"
waterdog-fix:
  enabled: true
  force-players-to-waterdog: true
  waterdog-bind-address: "127.0.0.1"
```

Network sessions are off by default. On a transfer, XAuth tries `ResumeProxySession` first. A full reconnect gets a new fingerprint. If no binding matches, the usual local auto-login and manual login rules apply. Set `xauthd.auto_login_enabled: false` on every backend to require a fresh login on reconnect while keeping transfers automatic.

A resumed login fires the normal cancellable pre-authentication event and uses the `auto` login type. Switching servers keeps the binding alive. Logging out on the destination revokes the original session without sending its JWT to that backend.

## Commands & Permissions

| Command | Permission | Default | Description |
| --- | --- | --- | --- |
| `/register <password> <confirm>` | `xauth.command.register` | `true` | Complete the `register` step in `xauthd`. |
| `/login <password>` | `xauth.command.login` | `true` | Complete the `password` step in `xauthd`. |
| `/totp <code>` | `xauth.command.totp` | `true` | Complete the `totp` 2FA step in `xauthd`. |
| `/logout` | `xauth.command.logout` | `true` | End the session on `xauthd` and re-enter auth flow. |
| `/account` | `xauth.command.account` | `true` | Change your password, manage TOTP 2FA, or end other sessions. |
| `/xauth help` | `xauth.command.admin` | `op` | Show admin subcommands. |
| `/xauth lookup <player>` | `xauth.command.admin` | `op` | Query player status from `xauthd` (`GetPlayerInfo`). |
| `/xauth forcepasswordchange <player>` | `xauth.command.admin` | `op` | Trigger `ForcePasswordChange` in `xauthd`. |
| `/xauth status <list\|end> [player]` | `xauth.command.admin` | `op` | Inspect or end an online player's session. |
| `/xauth reload` | `xauth.command.admin` | `op` | Reload `config.yml` and refresh visibility. |

> [!NOTE]
> Password resets and account unbans are managed centrally via `xauth-core admin reset-password` and `xauth-core admin unban` on the `xauthd` host.

## Developer API

### `XAuthAPI` Facade

Access the public developer API through `Main::getInstance()?->getApi()` instead of reaching into internal container services:

```php
use Newlandpe\XAuth\Main as XAuthMain;

$api = XAuthMain::getInstance()?->getApi();
if ($api !== null) {
    $isAuth = $api->isAuthenticated($player);
    $isRegistered = $api->isRegistered($player->getName());
    $isLocked = $api->isLocked($player->getName());
    $onlineAuth = $api->getAuthenticatedPlayers();
}
```

Additional flow & prompt helpers on `XAuthAPI`:

- `$api->registerAuthenticationStep(AuthenticationStep $step): void` — register a custom step for `xauthd` `[auth_flow]` chains.
- `$api->completeAuthenticationStep(Player $player, string $stepId): void` — mark a custom step as completed.
- `$api->skipAuthenticationStep(Player $player, string $stepId): void` — skip a custom step.
- `$api->cancelLoginTimeout(Player $player): void` — pause the active login kick timer (e.g., while showing a manual captcha).
- `$api->restartLoginTimeout(Player $player): void` — cancel any existing timer and restart `session.login-timeout`.
- `$api->repromptPlayer(Player $player): void` — resend the active prompt (`require_password`, `require_register`, or `require_totp`) using forms/titles/messages.

### Daemon RPC Authentication (`xauthd.rpc_secret`)

When `network.rpc_secret` is configured in `xauthd.toml`, set the matching value in `plugin_data/XAuth/config.yml`:

```yaml
xauthd:
  rpc_address: "127.0.0.1:50052"
  server_id: "pmmp-1"
  rpc_secret: "your-shared-secret"
```

### Custom Authentication Steps (`xauthd` Chains)

When `xauthd.toml` defines a custom step in `register_chain` or `login_chain` (for example `captcha`), `xauthd` returns `next_action = "require_captcha"`. `xauth-pmmp` looks up a registered `AuthenticationStep` with `getId() === 'captcha'`.

```php
use Newlandpe\XAuth\Application\Auth\Pipeline\Steps\AuthenticationStep;
use Newlandpe\XAuth\Main as XAuthMain;
use pocketmine\player\Player;

class CaptchaStep implements AuthenticationStep {

    public function __construct(private XAuthMain $xauth) {}

    public function getId(): string {
        return 'captcha';
    }

    public function start(Player $player): void {
        $player->sendMessage("§eComplete the captcha to continue!");
        // After the player passes the check, call $this->complete($player).
    }

    public function complete(Player $player): void {
        // Sends step_type="captcha_complete" to xauthd ProcessAuthStep
        $this->xauth->getContainer()?->getAuthenticationFlowManager()->completeStep($player, $this->getId());
    }

    public function skip(Player $player): void {
        $this->xauth->getContainer()?->getAuthenticationFlowManager()->skipStep($player, $this->getId());
    }
}
```

Register the step in your plugin's `onEnable()`:

```php
$xauth = $this->getServer()->getPluginManager()->getPlugin("XAuth");
if ($xauth instanceof \Newlandpe\XAuth\Main) {
    $xauth->getContainer()?->getAuthenticationFlowManager()->registerAuthenticationStep(new CaptchaStep($xauth));
}
```

### Protocol Schema

`xauth-pmmp` speaks NDJSON-RPC over TCP/TLS using the same message schema defined in `xauthd`'s `proto/xauth.proto`. Protocol enum constants live under `src/Newlandpe/XAuth/Infrastructure/Daemon/Protocol/`.

## Events

XAuth dispatches custom PocketMine-MP events under the `Newlandpe\XAuth\Domain\Event` namespace so other plugins can react to authentication lifecycle changes, player state protection, and `xauthd` dynamic OAuth2 scope requests.

### PlayerPreAuthenticateEvent

Dispatched after `xauthd` completes the authentication chain (or validates an auto-login session), immediately before the player is marked authenticated and their state is restored. This event is **cancellable**. Calling `$event->disallow(?string $kickMessage = null)` cancels authentication, restores the player's saved state, and kicks them with the provided message.

> [!WARNING]
> While this event can be used for final pre-login checks, it is **not recommended** for adding new authentication steps (such as 2FA or captchas). For multi-step flows, configure the step in `xauthd.toml` (`[auth_flow]`) and register a custom `AuthenticationStep` instead.

**Methods & constants:**
- `$event->getPlayer(): Player`
- `$event->getLoginType(): string` — one of `PlayerPreAuthenticateEvent::LOGIN_TYPE_MANUAL` (`'manual'`), `LOGIN_TYPE_AUTO` (`'auto'`), or `LOGIN_TYPE_REGISTRATION` (`'registration'`)
- `$event->disallow(?string $kickMessage = null): void`
- `$event->getKickMessage(): ?string`

```php
use Newlandpe\XAuth\Domain\Event\PlayerPreAuthenticateEvent;
use pocketmine\event\Listener;

class MyPreAuthenticateListener implements Listener {

    /**
     * @param PlayerPreAuthenticateEvent $event
     * @priority NORMAL
     */
    public function onPlayerPreAuthenticate(PlayerPreAuthenticateEvent $event): void {
        $player = $event->getPlayer();
        $loginType = $event->getLoginType(); // 'manual', 'auto', or 'registration'

        if ($player->getName() === "BlockedUser") {
            $event->disallow("§cYou are not allowed to enter this server.");
            return;
        }

        $player->sendMessage("§aAuthentication successful ({$loginType}). Finalizing your login...");
    }
}
```

### PlayerAuthenticateEvent

Dispatched after a player has been fully authenticated, their session token has been cached, their state has been restored, and visibility has been updated. This event is **not cancellable**.

**Methods:**
- `$event->getPlayer(): Player`
- `$event->getLoginType(): string` — `'manual'`, `'auto'`, or `'registration'`

```php
use Newlandpe\XAuth\Domain\Event\PlayerAuthenticateEvent;
use pocketmine\event\Listener;

class MyAuthenticateListener implements Listener {

    /**
     * @param PlayerAuthenticateEvent $event
     * @priority NORMAL
     */
    public function onAuthenticate(PlayerAuthenticateEvent $event): void {
        $player = $event->getPlayer();
        $player->sendMessage("You have been authenticated via " . $event->getLoginType() . "!");
    }
}
```

### PlayerRegisterEvent

Dispatched when a player completes a registration flow on `xauthd` (right before `PlayerAuthenticateEvent`). This event is **not cancellable**.

**Methods:**
- `$event->getPlayer(): Player`

```php
use Newlandpe\XAuth\Domain\Event\PlayerRegisterEvent;
use pocketmine\event\Listener;
use pocketmine\item\VanillaItems;

class MyRegisterListener implements Listener {

    /**
     * @param PlayerRegisterEvent $event
     * @priority NORMAL
     */
    public function onPlayerRegister(PlayerRegisterEvent $event): void {
        $player = $event->getPlayer();
        $player->sendMessage("Thanks for registering, " . $player->getName() . "!");

        $diamonds = VanillaItems::DIAMOND()->setCount(10);
        $player->getInventory()->addItem($diamonds);
        $player->sendMessage("§aYou received 10 diamonds as a welcome gift!");
    }
}
```

### PlayerAuthenticationFailedEvent

Dispatched when a player fails an authentication step on `xauthd` (for example, submitting an incorrect password, invalid TOTP code, or hitting an `xauthd` error status). This event is **cancellable** for non-fatal failures — cancelling suppresses the error message and automatic form reopen (fatal errors such as account lockouts and rate limits still kick the player).

**Methods:**
- `$event->getPlayer(): Player`
- `$event->getFailedAttempts(): int` — total failed attempts in the player's current authentication flow

```php
use Newlandpe\XAuth\Domain\Event\PlayerAuthenticationFailedEvent;
use pocketmine\event\Listener;

class MyAuthFailedListener implements Listener {

    /**
     * @param PlayerAuthenticationFailedEvent $event
     * @priority NORMAL
     */
    public function onPlayerAuthFailed(PlayerAuthenticationFailedEvent $event): void {
        $player = $event->getPlayer();
        $attempts = $event->getFailedAttempts();
        $player->getServer()->getLogger()->info(
            "Player {$player->getName()} failed an auth step (attempts: {$attempts})."
        );
    }
}
```

### PlayerAuthActionEvent

Dispatched when an unauthenticated player attempts to perform an action. This event is **cancellable**:
- For `ACTION_COMMAND`: dispatched when the command is not in `restrictions.allowed_commands`. **Cancelling** this event allows the command to proceed (useful for plugins implementing custom verification commands).
- For all other actions (`ACTION_MOVE`, `ACTION_CHAT`, etc.): dispatched when the corresponding `restrictions.*` option in `config.yml` is `true`. **Cancelling** this event blocks the underlying PocketMine-MP action.

**Methods:**
- `$event->getPlayer(): Player`
- `$event->getActionType(): string`

```php
use Newlandpe\XAuth\Domain\Event\PlayerAuthActionEvent;
use pocketmine\event\Listener;

class MyAuthActionListener implements Listener {

    /**
     * @param PlayerAuthActionEvent $event
     * @priority NORMAL
     */
    public function onPlayerAuthAction(PlayerAuthActionEvent $event): void {
        $player = $event->getPlayer();
        $actionType = $event->getActionType();

        // Example: Allow a custom command while unauthenticated
        if ($actionType === PlayerAuthActionEvent::ACTION_COMMAND) {
            $event->cancel();
            return;
        }

        // Example: Block chat even if restrictions.allow_chat is enabled
        if ($actionType === PlayerAuthActionEvent::ACTION_CHAT) {
            $event->cancel();
            $player->sendMessage("§cYou must be authenticated to chat!");
        }
    }
}
```

**Available `PlayerAuthActionEvent` action types:**
- `PlayerAuthActionEvent::ACTION_MOVE`
- `PlayerAuthActionEvent::ACTION_COMMAND`
- `PlayerAuthActionEvent::ACTION_CHAT`
- `PlayerAuthActionEvent::ACTION_BLOCK_BREAK`
- `PlayerAuthActionEvent::ACTION_BLOCK_PLACE`
- `PlayerAuthActionEvent::ACTION_INTERACT`
- `PlayerAuthActionEvent::ACTION_ITEM_USE`
- `PlayerAuthActionEvent::ACTION_DROP_ITEM`
- `PlayerAuthActionEvent::ACTION_PICKUP_ITEM`
- `PlayerAuthActionEvent::ACTION_INVENTORY_CHANGE`
- `PlayerAuthActionEvent::ACTION_INVENTORY_TRANSACTION`
- `PlayerAuthActionEvent::ACTION_CRAFT`
- `PlayerAuthActionEvent::ACTION_DAMAGE_RECEIVE`
- `PlayerAuthActionEvent::ACTION_DAMAGE_DEAL`

### PlayerDeauthenticateEvent

Dispatched when a player is deauthenticated — either via `/logout`, `/xauth status end <player>`, or when disconnecting from the server. This event is **not cancellable**.

**Methods:**
- `$event->getPlayer(): Player`
- `$event->isQuit(): bool` — `true` if triggered by player disconnect, `false` if logged out while online

```php
use Newlandpe\XAuth\Domain\Event\PlayerDeauthenticateEvent;
use pocketmine\event\Listener;

class MyDeauthenticateListener implements Listener {

    /**
     * @param PlayerDeauthenticateEvent $event
     * @priority NORMAL
     */
    public function onDeauthenticate(PlayerDeauthenticateEvent $event): void {
        $player = $event->getPlayer();
        if (!$event->isQuit()) {
            $player->sendMessage("You have been deauthenticated.");
        }
    }
}
```

### PlayerStateSaveEvent

Dispatched when a player's state (inventory, armor, off-hand, effects, health, hunger, XP, gamemode, position) is captured before entering the unauthenticated protection state. This event is **not cancellable**.

**Methods:**
- `$event->getPlayer(): Player`
- `$event->getState(): Newlandpe\XAuth\Domain\Player\PlayerState` (read-only clone)

```php
use Newlandpe\XAuth\Domain\Event\PlayerStateSaveEvent;
use pocketmine\event\Listener;

class MyStateSaveListener implements Listener {

    /**
     * @param PlayerStateSaveEvent $event
     * @priority NORMAL
     */
    public function onStateSave(PlayerStateSaveEvent $event): void {
        $player = $event->getPlayer();
        $player->getServer()->getLogger()->debug("Saved state for {$player->getName()}.");
    }
}
```

### PlayerStateRestoreEvent

Dispatched before a player's saved state is restored after authentication (or on quit). This event is **cancellable** — calling `$event->cancel()` skips restoring the saved state.

**Methods:**
- `$event->getPlayer(): Player`
- `$event->getState(): Newlandpe\XAuth\Domain\Player\PlayerState`

```php
use Newlandpe\XAuth\Domain\Event\PlayerStateRestoreEvent;
use pocketmine\event\Listener;

class MyStateRestoreListener implements Listener {

    /**
     * @param PlayerStateRestoreEvent $event
     * @priority NORMAL
     */
    public function onStateRestore(PlayerStateRestoreEvent $event): void {
        $player = $event->getPlayer();
        $player->sendMessage("Your inventory and state have been restored.");
    }
}
```

### FetchScopesEvent

Dispatched when `xauthd` receives an HTTP `GET /user` OAuth2 request containing custom scopes (such as `economy:balance` or `guilds:name`) and sends a `FETCH_SCOPES` command over the NDJSON-RPC connection. It fires for both **online and offline** players: `getUsername()` is always available, while `getPlayer()` returns `null` when the player is offline. Listeners can populate values synchronously via `setScopeValue()`, asynchronously for a single scope via `resolveScopeAsync()`, or asynchronously for multiple scopes in a single query via `defer()` (all bounded by a 2.5-second timeout, fitting inside `xauthd`'s 3-second window).

**Methods:**
- `$event->getUsername(): string`
- `$event->getPlayer(): ?Player`
- `$event->getRequestId(): string`
- `$event->getRequestedScopes(): string[]`
- `$event->hasRequestedScope(string $scope): bool`
- `$event->setScopeValue(string $scope, mixed $value): void`
- `$event->resolveScopeAsync(string $scope, Closure $resolver): void`
- `$event->defer(Closure $task): void`
- `$event->getResolvedData(): array<string, mixed>`
- `$event->getAsyncResolvers(): array<string, Closure>`
- `$event->getDeferredTasks(): list<Closure>`

#### Using `ScopePlugin` and `ScopeMap`

For dedicated scope bridge plugins, extend `Newlandpe\XAuth\Presentation\Scope\ScopePlugin`. It loads `config.yml`, constructs a `ScopeMap` (`$this->scopes`) from `<scopes.<key>.enabled>` / `<scopes.<key>.name>`, registers the event listener automatically, and invokes `resolveScopes()` only when at least one mapped scope is requested.

```php
use Newlandpe\XAuth\Presentation\Scope\ScopePlugin;
use Newlandpe\XAuth\Domain\Event\FetchScopesEvent;
use Closure;

final class Main extends ScopePlugin {

    protected function getDefaultScopes(): array {
        return [
            'economy' => 'economy',
            'balance' => 'economy:balance',
        ];
    }

    protected function resolveScopes(FetchScopesEvent $event): void {
        $username = $event->getUsername();

        $event->defer(function (Closure $finish) use ($event, $username): void {
            $this->db->getBalance($username, function (float $balance) use ($event, $finish): void {
                $this->scopes->set($event, 'balance', $balance);
                $this->scopes->set($event, 'economy', ['balance' => $balance]);
                $finish();
            });
        });
    }
}
```

#### Low-level `Listener` example

```php
use Newlandpe\XAuth\Domain\Event\FetchScopesEvent;
use pocketmine\event\Listener;

class EconomyScopeListener implements Listener {

    /**
     * @param FetchScopesEvent $event
     * @priority NORMAL
     */
    public function onFetchScopes(FetchScopesEvent $event): void {
        $username = $event->getUsername();

        if ($event->hasRequestedScope('economy:balance')) {
            // Asynchronous example (e.g. database query via libasynql)
            $event->resolveScopeAsync('economy:balance', function (Closure $resolve) use ($username): void {
                $this->db->getBalance($username, static fn (float $balance) => $resolve($balance));
            });
        }
        if ($event->hasRequestedScope('guilds:name')) {
            $event->setScopeValue('guilds:name', 'Warriors');
        }
    }
}
```

### Registering Event Listeners

Register your listener classes in your plugin's `onEnable()` method:

```php
$pluginManager = $this->getServer()->getPluginManager();
$pluginManager->registerEvents(new MyPreAuthenticateListener(), $this);
$pluginManager->registerEvents(new MyAuthenticateListener(), $this);
$pluginManager->registerEvents(new MyRegisterListener(), $this);
$pluginManager->registerEvents(new MyAuthFailedListener(), $this);
$pluginManager->registerEvents(new MyAuthActionListener(), $this);
$pluginManager->registerEvents(new MyDeauthenticateListener(), $this);
$pluginManager->registerEvents(new MyStateSaveListener(), $this);
$pluginManager->registerEvents(new MyStateRestoreListener(), $this);
$pluginManager->registerEvents(new EconomyScopeListener(), $this);
```

## Supported ScoreHud Tags

XAuth provides a set of tags for integration with ScoreHud, enabling the display of player authentication status and other relevant information.

The values for `is_authenticated`, `is_registered`, and `is_locked` can be customized in the language files (e.g., `plugin_data/XAuth/languages/en_US.yml`). By default, these return `Yes` or `No`.

The following tags are available:

| Tag | Description |
| --- | --- |
| `{xauth.is_authenticated}` | Returns "Yes" if the player is authenticated, otherwise "No". |
| `{xauth.is_registered}` | Returns "Yes" if the player is registered in `xauthd`, otherwise "No". |
| `{xauth.is_locked}` | Returns "Yes" if the player's account is banned/locked in `xauthd`, otherwise "No". |
| `{xauth.authenticated_players}` | Returns the number of authenticated players online. |
| `{xauth.unauthenticated_players}` | Returns the number of unauthenticated players online. |

**Example Usage in ScoreHud Configuration:**

```yaml
# Example ScoreHud configuration snippet
scoreboard:
  title: "§l§bMy Server"
  lines:
    - "§f"
    - "§eAuthenticated: §a{xauth.is_authenticated}"
    - "§eRegistered: §a{xauth.is_registered}"
    - "§eOnline Players: §b{online_players}/{max_players}"
    - "§eAuth Players: §b{xauth.authenticated_players}"
    - "§eUnauth Players: §b{xauth.unauthenticated_players}"
    - "§f"
```

## PlaceholderAPI Placeholders

XAuth provides a set of placeholders for integration with PlaceholderAPI, enabling the display of player authentication status and other relevant information. The following placeholders are available:

| Placeholder | Description |
| --- | --- |
| `%xauth_is_authenticated%` | Returns "Yes" if the player is authenticated, otherwise "No". |
| `%xauth_is_registered%` | Returns "Yes" if the player is registered, otherwise "No". |
| `%xauth_is_locked%` | Returns "Yes" if the player's account is locked, otherwise "No". |
| `%xauth_authenticated_players%` | Returns the number of authenticated players online. |
| `%xauth_unauthenticated_players%` | Returns the number of unauthenticated players online. |

## Translations

XAuth translations are coordinated in the [NewLand Translations project](https://weblate.fyennyi.pp.ua/engage/xauth/). Both plugin implementations are available there as separate components:

- **PocketMine-MP** contains the messages used by `xauth-pmmp`.
- **Java** contains the messages used by `xauth-java`.

Choose a language and the **PocketMine-MP** component to translate this plugin. In Weblate, you can fill in missing messages or improve existing translations without cloning the repository. The project also includes a shared glossary to keep XAuth terminology consistent across both implementations.

## Contributing

Contributions are welcome and appreciated! Here's how you can contribute:

1. Fork the project
2. Create your feature branch (`git checkout -b feature/AmazingFeature`)
3. Commit your changes (`git commit -m 'Add some AmazingFeature'`)
4. Push to the branch (`git push origin feature/AmazingFeature`)
5. Open a Pull Request

Please make sure to update tests as appropriate and adhere to the existing coding style.

## License

This project is licensed under the CSSM Unlimited License v2.0 (CSSM-ULv2). Please note that this is a custom license. See the [LICENSE](LICENSE) file for details.
