# Switchyard kit

The shared back office of the Switchyard products: the shell every product page extends, the suite pages (general page, health, search, yard plan, partners), the suite's users, the links between products, one install for every product's tables, and the extension points products implement to appear in all of it. Part of the [Switchyard](https://github.com/sevj/switchyard) suite.

This file guides an agent that develops switchyard-kit itself. To use the kit in an application or a product, read `README.md` (and `UPGRADE-1.0.md` from 0.x).

Design: `docs/design/suite.md` in the switchyard repository (`../switchyard`), sections 2, 3 and 5, with `docs/design/links.md` for the links and the yard plan, and `docs/storage.md` for storage. Read the relevant section before starting a feature.

## Workflow

- Default branch: `main`. One feature or fix per branch, cut from it: `feature/<name>`, `fix/<name>`. Never commit on the default branch.
- A branch is merged with `git merge --no-ff` once the feature is complete and `composer qa` is green.
- Merging into the default branch, pushing it, tagging and releasing are asked to the user first. Feature branches can be pushed.
- Git over SSH only (`git@github.com:sevj/switchyard-kit.git`).
- `CHANGELOG.md` follows Keep a Changelog 1.1.0. The branch fills `[Unreleased]` as it goes, with *Upgrade notes* whenever the host application has something to do; entries are written for the host developer, in full sentences. The release commit turns `[Unreleased]` into the version with its date, then the version is tagged `vX.Y.Z`.
- Commit messages in English, imperative mood, one concern per commit.
- A change another Switchyard package needs (switchyard-kit, switchyard-ui, switchyard-contracts, another product) goes on a branch of that package, never on its default branch.
- A branch that needs an unreleased version of another Switchyard package declares it in `composer.json`, with that package's `vcs` repository (`"no-api": true`): `"sevj/switchyard-kit": "dev-feature/storage as 1.4.0"`, the version being the one it will be released as. `composer install` then works from a fresh clone; the release replaces it with the released constraint.

## Running things

PHP is not installed on the host: everything runs in Docker. `vendor/` and the caches (test kernel, PHPStan, php-cs-fixer) live in Docker volumes, never on the Windows bind mount: it is slow, and it makes Symfony's glob discovery skip classes in kernel tests (false "Cannot autowire" failures). Containers are capped at 2 CPUs.

```
docker compose run --rm php composer install
docker compose run --rm php composer qa        # cs, stan, test
docker compose run --rm php composer test      # PHPUnit only
docker compose run --rm php composer cs-fix
```

- Read the exit code of the command itself (`composer qa; echo $?`), never through a pipe.
- To see a page, drive headless Edge over CDP as `../tollbooth/scripts/browse.ts` does, on this repository's own port (9483). Never open a visible browser window.

## Architecture

- `Switchyard\Kit\SwitchyardKitBundle` extends `AbstractBundle`, with its configuration under `switchyard:` (`extensionAlias`) and every service defined in the bundle class (no services file). Templates in `templates/` (`@SwitchyardKit`), translations in `translations/` (domain `switchyard`), the favicon in `public/`.
- Modules under `src/`, one namespace each:

  | Module | Role |
  | --- | --- |
  | `Product`, `Navigation`, `Shell` | What a product declares (`ProductInterface`, `NavigationProviderInterface`) and the shell built from it: suite bar, launcher, side menu, marks (`ShellBuilder`, `MarkRenderer`, `ProductAccess`) |
  | `Suite` | The suite's products in the suite's order (`SuiteProducts`, `OrderedProviders`, `switchyard.products_order`), the general page and the overview |
  | `Health`, `Summary`, `Activity`, `Attention`, `Account`, `Search` | The providers products implement for the suite pages, their value objects, `HealthReport` and `SuiteSearch` |
  | `User` | The suite's users through DBAL (`UserStore`, `UserManager`, `UserProvider`), access levels per product, login listener, language preference |
  | `Partner` | Partners from the configuration and edited on the screens (`PartnerDirectory`, `PartnerStore`), and the products' sections about a partner |
  | `Link` | The links between products and partners declared in code (`CollectLinkAttributesPass`, `LinkRegistry`), their check, health and signals, and the yard plan (`YardPlan`, `YardView`) |
  | `Correlation` | What an object started in the other products (`CausedObjects`, `sy_caused()`), from switchyard-contracts' `CausedObjectsProviderInterface` |
  | `Schema`, `Doctrine` | `switchyard:setup`: `SchemaProviderInterface`, `DbalSchemaProvider`, `UpgradeStep`, the kit's own tables (`KitSchema`), the "Database tables" health check; the `utc_datetime_immutable` type |
  | `Controller`, `Routing`, `Twig` | The suite pages, login, users and partners screens; the `switchyard` route type (`RouteLoader`); `sy_shell()`, `sy_product()`, `sy_mark()` and the link helpers |
  | `Command`, `Test` | `switchyard:*` commands; `AssertsLinks` for the products' tests |
- Decisions that shape the code:
  - Every extension point is an interface tagged automatically (`switchyard.product`, `switchyard.navigation`, `switchyard.health`, `switchyard.health_details`, `switchyard.summary`, `switchyard.activity`, `switchyard.attention`, `switchyard.account_section`, `switchyard.search`, `switchyard.schema`, `switchyard.link_provider`…). Every list of the suite reads its products through `OrderedProviders`, so the order is the same everywhere.
  - A health provider that throws shows as one critical check of its product, never as a broken page.
  - What needs switchyard-contracts (links, partner sections, signals), Doctrine DBAL (users, edited partners, tables) or SecurityBundle (signed-in user, access per product) is registered only when that package is installed and the feature is on.

## Storage

The kit's tables follow the suite's conventions (`docs/storage.md` in switchyard): dates in `utc_datetime_immutable` (written and read in UTC), structured data in `json`, flags in `boolean`. `switchyard_user` and `switchyard_partner` are declared through `Schema\KitSchema` (from `UserStore::define()` and `PartnerStore::define()`), each on the connection its feature is configured with, for `switchyard:setup`, `switchyard:user:setup` and `switchyard:partner:setup`; a change that converts existing rows is an `UpgradeStep`, named after the version (unique within the kit). `switchyard_schema_version` records the steps of every product.

The schema machinery is used by every product: `DbalSchemaProvider` must keep working on PostgreSQL, MySQL and SQLite (steps run in a transaction only where DDL is transactional), and never drops a table.

## For the products

- The products build on the kit's public API (README, *Versioning*): the provider interfaces with their tags, their value objects (constructor argument names included), the enums `Tone`, `HealthStatus` and `AccessLevel`, the shell template and its blocks, the routes, the configuration, the roles, the commands and the `switchyard` translation domain. Everything else is `@internal`.
- What lets a product appear in the back office lives here; what lets two products work together lives in switchyard-contracts (interfaces and value objects only); how a page looks lives in switchyard-ui. The kit knows no product by name, except in the default products order and the yard plan's layout.
- A new capability comes as a new, optional interface; a value object gains an argument only last and optional.
- The kit's own pages follow the products' rules: drawn only with switchyard-ui components, states as tones, confirmations with `sy-dialog`, every visible string in English and French, shortcuts `Ctrl K` and `/`, never `⌘`.

## Public API and versioning

Semantic Versioning, from 1.0. The public API is listed in the README's *Versioning* section; everything else is `@internal` and may change in any release.

- Removing or renaming a public class, interface method, configuration key, route, command or option is major.
- An interface never gains a method in 1.x: a new capability comes as a new, optional interface.
- New interfaces, value object arguments (last, optional), enum cases, routes, configuration keys and commands are minor. Code that matches on `Tone`, `HealthStatus` or `AccessLevel` keeps a default arm. Fixes and refactors that keep the public API are patches.

## Code style

- PHP 8.4. `declare(strict_types=1)`, constructor promotion, enums, `final` classes, `readonly` wherever possible.
- Everything in English: code, configuration keys, translation keys, commits.
- Comments say why, never what. PHPDoc only for what PHP types cannot express: generics, array shapes, `@internal`.
- php-cs-fixer with the `@Symfony` rule set, PHPStan at level max.
- Listeners, controllers and handlers stay thin. Logic lives in small services named after their intent, with constructor injection.

## Tests

- Unit tests for code that carries logic. No tests for getters or trivial wiring.
- Functional tests through a test kernel for the wiring, the HTTP contract and the screens: `tests/Fixtures` holds the kernels (`TestKernel`, `UsersKernel` on SQLite, `LinksKernel`) and two fake products, alpha and beta.
- Layout: `tests/Unit`, `tests/Functional`, `tests/Fixtures`.
