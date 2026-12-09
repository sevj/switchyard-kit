# Switchyard kit

The shared back office of the [Switchyard](https://github.com/sevj/switchyard) suite: the layout every
product page extends, the products and their navigation. With one product installed it is that
product's back office; with several, one back office with a suite bar and a product launcher.

It brings the shell, the suite pages (overview, health, search), the suite's users and the extension
points products implement to appear in them (design: `docs/design/suite.md` in sevj/switchyard,
sections 2, 3 and 5). See *Versioning* for what the 1.x versions promise.

Requires PHP 8.4, Symfony 7.4 or 8, Twig and the Translation component, and
[sevj/switchyard-ui](https://github.com/sevj/switchyard-ui) for the stylesheet, script, icons and
asset route. MIT licence.

## Installation

The kit is not on Packagist yet: declare its repository, then require it.

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/sevj/switchyard-ui" },
    { "type": "vcs", "url": "https://github.com/sevj/switchyard-kit" }
]
```

```
composer require sevj/switchyard-kit
```

Enable the bundle (after `Switchyard\Ui\SwitchyardUiBundle`) if Flex did not:

```php
Switchyard\Kit\SwitchyardKitBundle::class => ['all' => true],
```

## Declaring a product

A product is a service implementing `Switchyard\Kit\Product\ProductInterface`; it is tagged
`switchyard.product` automatically.

```php
final class TollboothProduct implements ProductInterface
{
    public function id(): string { return 'tollbooth'; }              // also the prefix of its route names
    public function name(): string { return 'Tollbooth'; }
    public function version(): string { return '0.27.0'; }
    public function homeRoute(): string { return 'tollbooth_dashboard'; }
    public function mark(): string { return '@TollboothDashboard/_mark.svg.twig'; } // or inline <svg>
    public function tagline(): ?string { return null; }               // one line for the launcher
}
```

A product that only exists in development implements `DevelopmentProductInterface` instead: a "devmode" badge
follows its name in the launcher and in its menu.

Its menu comes from a `Switchyard\Kit\Navigation\NavigationProviderInterface` (tagged
`switchyard.navigation`): sections of entries, separated by a line, each with an optional label.

```php
final class TollboothNavigation implements NavigationProviderInterface
{
    public function product(): string { return 'tollbooth'; }

    public function sections(): array
    {
        return [
            new NavSection([
                new NavItem('dashboard.nav.map', 'tollbooth_dashboard_map', ['group' => 'shop'], icon: 'map', domain: 'tollbooth'),
                new NavItem(
                    'dashboard.nav.endpoints',
                    'tollbooth_dashboard_endpoints',
                    ['group' => 'shop'],
                    icon: 'table',
                    domain: 'tollbooth',
                    active: static fn (string $route): bool => str_starts_with($route, 'tollbooth_dashboard_endpoint'),
                    counter: 42,
                ),
                new NavItem('dashboard.nav.changes', 'tollbooth_dashboard_changes', ['group' => 'shop'], icon: 'swap', domain: 'tollbooth', counter: 2, counterTone: Tone::Bad),
            ]),
            new NavSection([/* health, configuration… */]),
        ];
    }
}
```

`NavItem`:

| Argument | Meaning |
| --- | --- |
| `label` | a translation key in `domain`, or the text itself when `domain` is null |
| `route`, `routeParameters` | where the entry links |
| `icon` | a name from switchyard-ui's icon set, inline SVG markup, or a Twig template name ending in `.twig` (another product's mark) |
| `active` | null (default): active on its own route; a bool; or a closure receiving the current route and its parameters |
| `counter`, `counterTone` | a number after the label, coloured by a `Tone` (ok, running, waiting, warning, bad, neutral, info, off) |
| `visible` | false hides the entry |

## The shell

Product pages extend `@SwitchyardKit/shell.html.twig`:

```twig
{% extends '@SwitchyardKit/shell.html.twig' %}
{% block title %}Endpoints{% endblock %}
{% block crumbs %}<a href="…">shop</a> <span class="slash">/</span> <span class="here">endpoints</span>{% endblock %}
{% block body %}…{% endblock %}
```

| Block | Where |
| --- | --- |
| `title` | the page title, followed by ` · <product name>` |
| `head` | extra tags in `<head>`, before the UI's (a favicon) |
| `stylesheets` | product stylesheets and scripts, after the UI's: a product's CSS appends to `@layer switchyard`, so it must load after `switchyard.css` |
| `side_header` | below the brand in the side menu (Tollbooth's API switcher) |
| `side_foot` | the product's state line at the bottom of the side menu |
| `crumbs`, `toolbar` | the top bar, before and after the search field |
| `search_placeholder` | the text of the page filter |
| `body` | the page |
| `scripts` | before `</body>` |

A product that adds something to every back office page, whichever product draws it (Telltale's help
button), implements `Switchyard\Kit\Shell\ShellAddonInterface`: its `render()` markup, trusted HTML, is
printed before the `scripts` block. Autoconfiguration tags it `switchyard.shell_addon`.

The current product is the one whose id prefixes the current route's name (`tollbooth_…`). A page can
also name it: render the template with a `shell_product` variable.

From two products on, the suite bar appears above the page with the product launcher, which lists only
the products the current user can open (the host's `access_control` rules, applied to each product's
home URL), the suite search, what needs attention (see *Suite pages*) and, when a user is logged in, a
user menu where the theme switch moves.

The suite's own pages and the login carry Switchyard's favicon; a product's pages declare theirs in the
`head` block.

## Users

The suite can manage its own users: one login and one user screen for every installed product
(suite.md, section 5). It is off by default and needs SecurityBundle and Doctrine DBAL.

```yaml
# config/packages/switchyard.yaml
switchyard:
    security:
        enabled: true
        connection: default        # a DoctrineBundle connection name, or a DBAL service id
        table: switchyard_user
```

```
bin/console switchyard:user:setup                 # creates the table; --dump-sql for a migration
bin/console switchyard:user:create ops@example.com --suite-admin
bin/console switchyard:user:create anna@example.com --access fluxx=operator --access tollbooth=viewer
```

Import the kit's routes (the login, the user screens and My account, under `/switchyard`):

```yaml
# config/routes/switchyard.yaml
switchyard:
    resource: .
    type: switchyard
```

The kit registers the `switchyard_users` provider and a password hasher. The firewall and the access
rules stay the host's:

```yaml
# config/packages/security.yaml
security:
    firewalls:
        switchyard:
            pattern: ^/switchyard
            lazy: true
            provider: switchyard_users
            form_login:
                login_path: switchyard_login
                check_path: switchyard_login
                enable_csrf: true
            logout:
                path: switchyard_logout
    access_control:
        - { path: ^/switchyard/login, roles: PUBLIC_ACCESS }
        - { path: ^/switchyard/users, roles: ROLE_SWITCHYARD_ADMIN }
        - { path: ^/switchyard/fluxx, roles: ROLE_FLUXX_VIEWER }
        - { path: ^/switchyard/tollbooth, roles: ROLE_TOLLBOOTH_VIEWER }
        - { path: ^/switchyard, roles: ROLE_USER }
```

Each user has, product by product, no access, viewer or operator, or is a suite admin. The roles
follow:

| | Roles |
| --- | --- |
| viewer of fluxx | `ROLE_FLUXX_VIEWER` |
| operator of fluxx | `ROLE_FLUXX_VIEWER`, `ROLE_FLUXX_OPERATOR` |
| suite admin | `ROLE_SWITCHYARD_ADMIN`, plus viewer and operator of every installed product |

Every user gets `ROLE_USER`. A disabled user can't log in. The last active suite admin can't be
disabled, demoted or deleted, and nobody can disable or delete their own account. My account lets
every user change their name, password and language (applied by switchyard-ui to every product's
pages). The user menu changes the language too, also in a host that signs its own users in: the
choice is then kept in a cookie, `switchyard_locale`.

Dates are shown in a time zone each user can choose in My account, else the application's:
`switchyard.timezone` (`Europe/Paris`), else `twig.date.timezone`, else PHP's. Only the display changes,
through Twig's `date` filter, so every product's pages follow without a change: the suite stores and
computes in UTC. `switchyard.timezone` also sets Twig's zone outside requests (mails sent by a worker),
unless the host sets `twig.date.timezone` itself.

With several products, the user screens are the suite's own app, with its menu and the products
below it; with one product, they show inside it.

### For a product or a host

Code that handles users goes through `Switchyard\Kit\User\UserManager` (service
`switchyard_kit.user_manager`, autowirable), which applies the same rules as the screens:

| Method | Does |
| --- | --- |
| `setup()`, `isSetUp()` | creates the table when it is missing (true when it did); whether it exists |
| `all()` | every user by email, enabled or not, none while the table is missing: for a product that picks users itself (recipients by role) |
| `find(id)`, `findByEmail(email)` | a user, or null |
| `create(email, plainPassword, displayName, suiteAdmin, access, enabled)` | a new user; throws `UserRuleException` |
| `import(email, passwordHash, displayName, suiteAdmin, access, enabled, createdAt)` | a user brought over from another user base with the hash it has (Symfony rehashes it at the next login), or null when the email is taken |
| `update(…)`, `updateProfile(…)`, `changePassword(…)`, `delete(user)` | as the screens do |

A `User` is read through its properties (`email`, `displayName`, `enabled`, `suiteAdmin`, `access`,
`locale`, `createdAt`, `lastLoginAt`) and `accessTo(product)`. A `UserRuleException`'s message is a
translation key of the `switchyard` domain (`user.error.*`), stable across 1.x.

A product that turns the users on for its host (as Fluxx does when its own security is on) prepends
`switchyard.security.enabled: true` and, when the host has not, the provider
`switchyard_users: { id: switchyard_kit.user_provider }` and a password hasher for
`Switchyard\Kit\User\User`. A product with its own login route renders `@SwitchyardKit/login.html.twig`
with `brand` (`id`, `name`, `mark`, optionally `favicon`), `last_username`, `error` (the
`AuthenticationException` or null) and `action` (where the form posts).

## MCP server for agents

The kit can serve the suite to coding agents (Claude Code, Cursor…) over the
[Model Context Protocol](https://modelcontextprotocol.io): what the products are doing, what failed, and how one
product's object led to another's. Every tool reads, none changes anything, and no answer carries business data
(no request body, no table row, no SQL value). An agent sees what the user it acts for sees on the screens:
the suite's tools, and the tools of the products that user can open.

It needs the users (`switchyard.security`) and the MCP SDK:

```
composer require mcp/sdk:^0.10 symfony/psr-http-message-bridge nyholm/psr7
```

```yaml
# config/packages/switchyard.yaml
switchyard:
    mcp:
        enabled: true
        # products: [fluxx, headway]   # only these products' tools; the suite's own tools stay
        # calls_per_minute: 60         # per user; 0 turns the limit off
        # budget_ms: 2000              # a tool that runs longer is told to cut its answer
```

Then `switchyard:setup` creates `switchyard_access_token`. The endpoint is `/switchyard/mcp` (route
`switchyard_mcp`, streamable HTTP, without sessions). It takes a personal access token, which each user creates in
My account and sees once. A token lasts 90 days by default and 365 at most, and a user holds 10 at most. A suite
admin sees a user's tokens on that user's screen and can revoke them. Deleting a user revokes theirs. The endpoint
answers over HTTPS only, except on `localhost` (behind a proxy that ends TLS, set the trusted proxies), and refuses
a browser's call from another origin. It needs its own stateless firewall, before the suite's:

```yaml
# config/packages/security.yaml
security:
    firewalls:
        switchyard_mcp:
            pattern: ^/switchyard/mcp
            stateless: true
            provider: switchyard_users
            access_token:
                token_handler: Switchyard\Kit\Mcp\Token\TokenHandler
        switchyard:
            # …
```

The agent's side, in the project's `.mcp.json`:

```json
{
    "mcpServers": {
        "switchyard": {
            "type": "http",
            "url": "https://app.example/switchyard/mcp",
            "headers": { "Authorization": "Bearer ${SWITCHYARD_TOKEN}" }
        }
    }
}
```

On a developer's machine, the console command serves the same tools over stdio, as a user, with no token:

```json
{ "mcpServers": { "switchyard": { "command": "bin/console", "args": ["switchyard:mcp", "--user=me@example.com"] } } }
```

Each call is logged on the `switchyard_mcp` channel (user, tool, duration, outcome; never the arguments' values).

| Tool | Answers |
| --- | --- |
| `switchyard_overview` | the products the user can open: version, health, state, what needs attention. Where an agent starts |
| `switchyard_get_health` | the health checks, by product or status |
| `switchyard_list_activity` | the activity, newest first, by product, period, problems only, with a cursor |
| `switchyard_search` | the suite search (Ctrl K) |
| `switchyard_get_object` | an object by reference (`product:type:id`): its sections, and what it started in the other products |
| `switchyard_get_partner` | the partners, or one partner with its contacts and the products' sections about it |
| `switchyard_list_links` | the links between products and partners, problems first |

### A product's tools

A product adds its own tools as services implementing `Switchyard\Kit\Mcp\AgentToolInterface` (tagged
`switchyard.agent_tool` automatically). The product never depends on the MCP SDK:

```php
final readonly class FailedRunsTool implements AgentToolInterface
{
    public function definition(): AgentTool
    {
        return new AgentTool('fluxx_list_runs', 'Runs', 'Lists the runs of a workflow…',
            (new InputSchema())->string('workflow', 'The workflow\'s code.')->period()->limit(), product: 'fluxx');
    }

    public function call(AgentToolArguments $arguments, AgentToolContext $context): AgentToolResult
    {
        // $arguments->period(), ->limit(), ->reference(); $context->absolute($url) for the screen's URL
        return new AgentToolResult($markdown, ['runs' => $rows]);
    }
}
```

The name starts with the product's id (`fluxx_…`); a tool of a product the user cannot open is neither listed nor
run. `AgentToolFailure`'s message reaches the agent as is: say what to give instead. Any other exception reaches it
as a generic error and is logged. The text is Markdown (`Markdown::table()`, `cell()`, `link()`, `reference()`
escape what a partner wrote) and is cut at 24,000 characters.

## Suite pages

The kit's routes (`type: switchyard`, see Users) also bring the suite's own pages, under `/switchyard`:

| Page | Route | What it shows |
| --- | --- | --- |
| Overview | `switchyard_home` | what needs attention (warning and critical checks, worst first), one card per product, the products' activity |
| Latest versions | `switchyard_versions` | the packages' table of the overview with the latest version each one published, read live from GitHub; the overview asks for it once it is shown (`switchyard.updates.enabled: false` for a server that may not call github.com) |
| Health | `switchyard_health` | every product's checks, by product, worst first |
| Search | `switchyard_search` | one search across the products; `?format=json` (or `Accept: application/json`) for the Ctrl K dialog |
| Health for monitoring | `switchyard_health_json` | every product's checks as JSON, 503 when one is critical, behind a token |

With several products, the suite bar's brand links to the overview and its field searches the suite, and
logging in lands on the overview: set `default_target_path: switchyard_home` on the firewall. Each page
only shows the products the user can open (by the host's `access_control` on each product's home).

A product feeds them by implementing these interfaces; they are tagged automatically. Labels are final
text, translated by the product.

| Interface | Tag | Gives |
| --- | --- | --- |
| `Health\HealthCheckProviderInterface` | `switchyard.health` | its checks: id, label, status (ok, info, warning, critical), detail, link |
| `Summary\ProductSummaryProviderInterface` | `switchyard.summary` | its card: up to three figures and three lines |
| `Activity\ActivityProviderInterface` | `switchyard.activity` | what happened lately, newest first |
| `Search\SearchProviderInterface` | `switchyard.search` | its search results, within a time budget |
| `Attention\AttentionProviderInterface` | `switchyard.attention` | what needs attention now, shown in the suite bar ("2 critical"), for the products the user can open; a count of 0 hides an item |
| `Account\AccountSectionProviderInterface` | `switchyard.account_section` | pages of the user's own area ("My notifications"), linked from My account and the suite bar's user menu; the product serves each page on its own route under `/switchyard/me/<id>` |

```php
final class AcmeHealth implements HealthCheckProviderInterface
{
    public function product(): string
    {
        return 'acme';
    }

    public function checks(): iterable
    {
        yield new HealthCheck('workers', 'workers', HealthStatus::Ok, '2 alive');
    }
}
```

A search provider returns only what the user may open. The kit stops reading a provider once its
budget is spent and lists the product as too slow, so run one bounded query per result type and check
`$query->expired()` between them. Labels are cut to 80 characters and the secondary line to one line.

```yaml
switchyard:
    health:
        token: '%env(SWITCHYARD_HEALTH_TOKEN)%'   # without a token, health.json answers 404
    search:
        budget_ms: 250                            # per product
        limit: 5                                  # results per type, three types' worth per product
```

`/switchyard/health.json` is for monitoring tools, which rarely log in: make it public in the host's
`access_control` (`- { path: ^/switchyard/health\.json, roles: PUBLIC_ACCESS }`) and send the token as
`Authorization: Bearer <token>` or `?token=`.

### What an object started

On an object's page, `sy_caused()` draws what the other products started because of it: the Signalbox calls a Fluxx
step made, the Fluxx runs an API call launched, the Flagman alerts about a run. Grouped by product, each object to its
page; nothing when nothing was started, or without switchyard-contracts.

```twig
{{ sy_caused('fluxx:run:' ~ run.runId) }}
{# several causes at once, each started object shown once: a run and each of its steps #}
{{ sy_caused(['fluxx:run:' ~ run.runId]|merge(stepReferences)) }}
```

Each product answers for its own objects by implementing switchyard-contracts'
`Correlation\CausedObjectsProviderInterface` (tagged `switchyard.caused_objects_provider` automatically), and makes
them links with `Reference\ObjectReferenceResolverInterface` (tagged `switchyard.reference_resolver`). A provider
matches the cause it is given exactly; a product that fails is logged and leaves out only its own objects.

Objects of one product that read the same and come from the same cause (a step's 36 calls to one endpoint) are one
line with their count: the kit reads up to 50 per product and cause, and says "or more" beyond. A product with a page
listing everything a cause started implements `Correlation\CausedListProviderInterface` (tagged
`switchyard.caused_list_provider` automatically), and the line links to it. A page
that draws the objects its own way reads them with `sy_caused_objects()`, or from the `CausedObjects` service
(`switchyard_kit.caused_objects`).

A page that shows many other products' objects with `sy_object()` (causes, samples, alerts) first gives their
references to `sy_objects_preload()`. It prints nothing; each product that can read its objects at once does so, instead
of one query per object:

```twig
{{ sy_objects_preload(route.causes|map(c => c.reference)) }}
{% for cause in route.causes %}{{ sy_object(cause.reference) }}{% endfor %}
```

### The products' order

Every list of the suite (launcher, menu, overview, health, search, partners) shows the products in the
same order, the way the work flows: what comes in, what handles it, what goes out, what keeps time, what
warns. It does not depend on the order the application registers its bundles. A product the order does not
name comes after, in the order it is registered.

```yaml
switchyard:
    products_order: [tollbooth, fluxx, signalbox, headway, flagman]   # the default
```

### Easter eggs

The suite pages hide a joke or two: on the yard page, the Konami code (or `tchou` typed outside a field) sends a
little train along the tracks. It runs in the browser only and changes nothing. To leave them out:

```yaml
switchyard:
    easter_eggs: false
```

## Database tables

One command creates and updates the tables of every installed product, the kit's own included:

```
bin/console switchyard:setup               # every installed product, then a summary
bin/console switchyard:setup --dump-sql    # the SQL only, to paste into a migration
bin/console switchyard:setup --check       # exit code 1 when a product is behind (CI, deploy)
bin/console switchyard:setup --product=flagman
```

A product declares its tables by extending `Schema\DbalSchemaProvider` (autoconfigured with the
`switchyard.schema` tag through `Schema\SchemaProviderInterface`):

```php
final class FlagmanSchema extends DbalSchemaProvider
{
    public function product(): string { return 'flagman'; }

    protected function define(Schema $schema): void
    {
        $rule = $schema->createTable('flagman_rule');
        $rule->addColumn('created_at', UtcDateTimeImmutableType::NAME);
        // ...
    }

    protected function upgradeSteps(): array
    {
        return [new UpgradeStep('0.3-utc-dates', [], static fn (Connection $connection): array => [
            // the conversion the comparison cannot write, for $connection's platform
        ])];
    }
}
```

- Missing tables are created, existing ones altered to match the definition; a table the product no
  longer defines is never dropped.
- An upgrade step runs once per database, before the comparison, and is recorded in
  `switchyard_schema_version` under the product and its name: a product with several providers gives each
  step a name of its own. On a fresh install the steps are only recorded. With `--dump-sql`, the
  comparison is worked out before the steps run and may repeat their type changes, which are then no-ops;
  a step names a table in `$tables` only when the comparison would be wrong after it (a table it rebuilds).
- The suite's health shows a "Database tables" warning while a product is behind.

Dates: the `utc_datetime_immutable` type is the same column as `datetime_immutable`, always written and read
in UTC whatever PHP's time zone.

## Skills for coding agents

Each Switchyard package ships the skills that teach a coding agent (Claude Code, and the tools that read
`.claude/skills`) to use it in an application: `skills/<name>/SKILL.md` in the package. The kit ships
`switchyard`, for installing the products, securing them, creating their tables, running their workers and
wiring them together; each product ships its own.

```
bin/console switchyard:skills:install            # copies them into .claude/skills
bin/console switchyard:skills:install --check    # exit code 1 when one is missing or outdated
```

Run it after each install or update, or let Composer do it:

```json
"scripts": {
    "post-install-cmd": ["@php bin/console switchyard:skills:install"],
    "post-update-cmd": ["@php bin/console switchyard:skills:install"]
}
```

A skill the command installed is replaced at each run (it leaves a `.switchyard-skill.json` beside it); a
skill of the same name written by hand is left alone unless `--force`. `--target` installs elsewhere.
Commit the skills with the application.

## Versioning

Semantic Versioning, from 1.0. The public API is:

- the interfaces products implement, with their tags: `ProductInterface` (`switchyard.product`),
  `DevelopmentProductInterface`,
  `NavigationProviderInterface`, `HealthCheckProviderInterface`, `ProductSummaryProviderInterface`,
  `ActivityProviderInterface`, `SearchProviderInterface`, `AttentionProviderInterface`,
  `AccountSectionProviderInterface`, `Shell\ShellAddonInterface` (`switchyard.shell_addon`);
- the value objects they return, including their constructor argument names, and the enums `Tone`,
  `HealthStatus` and `AccessLevel`;
- `UserManager`, `UserRuleException` with its message keys, and what `User` exposes besides its
  constructor;
- `@SwitchyardKit/shell.html.twig` with its blocks and the `shell_product` variable, and
  `@SwitchyardKit/login.html.twig` with the context above;
- the Twig functions `sy_caused()`, `sy_caused_objects()` and `sy_objects_preload()`, `Correlation\CausedObjects::of()` with the
  `CausedObject` it returns, and `Correlation\CausedListProviderInterface` (`switchyard.caused_list_provider`);
- for the MCP server: `Mcp\AgentToolInterface` (`switchyard.agent_tool`), `AgentTool`, `InputSchema`,
  `AgentToolArguments`, `AgentToolResult`, `AgentToolFailure`, `Markdown`, `Period`, what `AgentToolContext`
  exposes besides its constructor, the names of the suite's tools and their arguments, and
  `Mcp\Token\TokenHandler` for the host's firewall;
- the route type `switchyard`, the route names and the `/switchyard` paths, the configuration, the roles
  and the `switchyard_users` provider, the service ids `switchyard_kit.user_manager` and
  `switchyard_kit.user_provider`, the commands, and the `switchyard` translation domain.

Not part of it: what is marked `@internal` (among them `UserStore`, `UserProvider`, the `Shell` that
`sy_shell()` returns, and `SearchQuery`'s constructor), the other templates, the markup of the kit's own
pages, and the `switchyard_user` table, which only the commands and `UserManager` touch.

- A new interface, value object argument (last, optional), enum case, route or configuration key comes
  in a minor version. Code that matches on `Tone`, `HealthStatus` or `AccessLevel` keeps a default arm.
- An interface never gains a method in 1.x: a new capability comes as a new, optional interface.

Upgrading from 0.x: see [UPGRADE-1.0.md](UPGRADE-1.0.md).

## Development

PHP is not needed on the host: everything runs in Docker. `vendor/` and the caches live in Docker
volumes.

```
docker compose run --rm php composer install
docker compose run --rm php composer qa        # php-cs-fixer, PHPStan (level max), PHPUnit
```
