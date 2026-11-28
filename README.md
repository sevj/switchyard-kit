# Switchyard kit

The shared back office of the [Switchyard](https://github.com/sevj/switchyard) suite: the layout every
product page extends, the products and their navigation. With one product installed it is that
product's back office; with several, one back office with a suite bar and a product launcher.

Version 0.1 is the shell only. Users, permissions, search, health and the suite pages come later
(design: `docs/design/suite.md` in sevj/switchyard, sections 2 and 3).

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
    public function summary(): ?string { return null; }               // one line for the launcher
}
```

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
| `icon` | a name from switchyard-ui's icon set, or inline SVG markup |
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

The current product is the one whose id prefixes the current route's name (`tollbooth_…`). A page can
also name it: render the template with a `shell_product` variable.

From two products on, the suite bar appears above the page with the product launcher, which lists only
the products the current user can open (the host's `access_control` rules, applied to each product's
home URL), and, when a
user is logged in, a user menu where the theme switch moves. The bar's suite search and health come
with the suite features (later versions).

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
pages).

With several products, the user screens are the suite's own app, with its menu and the products
below it; with one product, they show inside it.

## Development

PHP is not needed on the host: everything runs in Docker. `vendor/` and the caches live in Docker
volumes.

```
docker compose run --rm php composer install
docker compose run --rm php composer qa        # php-cs-fixer, PHPStan (level max), PHPUnit
```
