# Changelog

All notable changes to this package are documented in this file. The format follows
[Keep a Changelog 1.1.0](https://keepachangelog.com/en/1.1.0/), and the package follows
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added
- `ShellAddonInterface`: a product adds markup at the end of every back office page, whichever product draws
  it, such as Telltale's help button. Autoconfigured with the tag `switchyard.shell_addon`.

## [1.10.0] - 2026-12-09

### Added
- A side menu section can hold sections of its own, as deep as needed: `NavSection` takes `sections` (its inner
  sections, shown after its entries) and `collapsible` (whether a top-level section folds under its label). Inner
  sections always fold. A folded section opens when it holds the current page; otherwise the browser remembers
  whether the user left it open. A section left with no visible entry, at any depth, is not shown.
- A menu of more than 15 entries, inner sections included, gets a field above it that filters the entries by their
  text and the labels of the sections they are in, and opens those sections while it is filled.
- An MCP server for coding agents (`switchyard.mcp.enabled`, off by default): `/switchyard/mcp` over streamable HTTP
  with a personal access token, and `switchyard:mcp --user=…` over stdio on a developer's machine. Every tool reads,
  none changes anything, and no answer carries business data. An agent sees the suite's tools and those of the
  products its user can open. Seven tools come with the kit: `switchyard_overview`, `switchyard_get_health`,
  `switchyard_list_activity`, `switchyard_search`, `switchyard_get_object`, `switchyard_get_partner` and
  `switchyard_list_links`. See the README's *MCP server for agents*.
- `Mcp\AgentToolInterface` (tag `switchyard.agent_tool`): a product adds its own tools, named after it
  (`fluxx_list_runs`), without depending on the MCP SDK. `InputSchema`, `AgentToolArguments` (periods, limits,
  references, cursors), `AgentToolResult`, `AgentToolFailure` and `Markdown` keep the products' tools alike.
- Personal access tokens in My account: each user creates up to 10, sees each once, and revokes them. A suite admin
  sees and revokes a user's tokens on that user's screen; deleting a user revokes theirs. They live in
  `switchyard_access_token`, created by `switchyard:setup`.
- `switchyard.mcp.products` offers only some products' tools, `calls_per_minute` (60 by default) limits each user's
  calls, `budget_ms` (2000) bounds a call, and each call is logged on the `switchyard_mcp` channel.
- A display time zone. `switchyard.timezone` (an IANA identifier, such as `Europe/Paris`) is the application's;
  each user can choose theirs in My account. Twig's `date` filter follows it, so every product's dates show in
  the reader's zone without a change to its templates. The suite still stores and computes in UTC.
- `UserManager::updateTimezone(user, timezone)` and `User::$timezone`, null for the application's zone.
- An easter egg on the yard page: the Konami code, or "tchou" typed outside a field, sends a little train along the
  plan's tracks from station to station; it stops at the signal of a failing track and backs away. It runs in the
  browser only, honours reduced motion and stops with Escape. Set `switchyard.easter_eggs: false` to leave it out.

### Upgrade notes
- The kit now requires switchyard-ui 1.9.
- The folding and the filter need switchyard-ui 1.9, which styles and drives them. The menu's sections are now each
  wrapped in a `.sy-side-section` element (`display: contents`): a stylesheet that targeted `.sy-side > .sy-nav`
  directly should drop the `>`.
- Nothing to do while the MCP server stays off. To turn it on: `composer require mcp/sdk:^0.10
  symfony/psr-http-message-bridge nyholm/psr7`, set `switchyard.mcp.enabled: true`, add the stateless
  `switchyard_mcp` firewall from the README before the suite's, and run `switchyard:setup`.
- `mcp/sdk` is still experimental: the kit accepts 0.10 only, and follows it in its minor versions.
- Run `switchyard:setup`: it adds the `timezone` column to `switchyard_user`. Until then, users are still
  read and written, without a time zone.
- A host whose server runs in UTC and whose readers do not can set `switchyard.timezone`. Dates formatted in
  PHP (`->format()`) are not converted: format them in Twig with `date`.

## [1.9.1] - 2026-12-06

### Fixed
- The "Database tables" health check reads the schema once per set of installed packages, a day at most, instead of
  every five minutes: every five minutes, the request that read the suite's health paid a dozen queries and a few
  hundred milliseconds for it, and Doctrine's repeated `SELECT CURRENT_DATABASE()` showed as duplicates in Hotbox. A
  product's tables only change with its version; `switchyard:setup` still forgets the answer at once. In debug mode,
  where a product's code may change with no install, it is still kept five minutes.

## [1.9.0] - 2026-12-06

### Added
- `sy_objects_preload(references)`: a page that shows many other products' objects with `sy_object()` gives their
  references first, and each product that can read its objects at once (`ReferencePreloaderInterface`) does so,
  instead of one query per object. It prints nothing.
- The suite's own pages carry `_zone: Switchyard` in their route defaults, the route zone every Switchyard product
  declares: a tool that groups the application's routes, such as Hotbox, files them under Switchyard.

### Fixed
- Once the users or partners table is found, it is not looked for again: a page asked more than once (the shell, then
  the page), and each time listed the database's tables.
- Looking for the users or partners table takes one query on that table's name (`to_regclass` on PostgreSQL,
  `information_schema` on MySQL, `sqlite_master` on SQLite) instead of listing every table in four queries. A host
  that boots the kernel for each request (php-fpm, `php -S`) looked for them on every page.
- The "Database tables" health check reads each database once for every product, then compares each product's
  tables with that read. It used to read the database table by table and product by product: on PostgreSQL, the
  page that met an expired answer ran some 170 queries for it.
- The users screen counts the users once when no search is typed, instead of twice.
- The "Database tables" health check reads a database once even when products reach it through different connections
  (the host's, and one a product keeps for its own writes, such as Hotbox's): the suite's home read the demo's
  database three times whenever the check's answer expired, `SELECT CURRENT_DATABASE()` sixteen times.

## [1.8.1] - 2026-12-05

### Fixed
- On SQLite, the general page shows what each product takes in the database with every Doctrine DBAL 4 release; before
  DBAL 4.3 it showed nothing.
- Yard plan: a product that declares its links as a whole, with no objects of its own, read "no link" on its station
  although its tracks were drawn. Its station now counts them ("1 link").
- Yard plan: an internal system's kind sits above its name, which gets the whole width instead of being cut.

## [1.8.0] - 2026-12-04

### Added
- `Product\DevelopmentProductInterface`: a product that only exists in development has a "devmode" badge next to its
  name, in the launcher and in its menu.

### Changed
- The general page shows the latest version of each package live, and no longer waits for it: the page shows first, then
  asks for the versions (new route `switchyard_versions`, under `/switchyard/versions`). Nothing is cached any more, and
  the versions come from the repositories' Git address instead of api.github.com, which answers 60 requests an hour.
- *Upgrade notes*: a server behind a firewall now calls `github.com` instead of `api.github.com`.

### Deprecated
- `switchyard.updates.cache_ttl` has no effect any more and can be removed.

## [1.7.2] - 2026-12-04

### Fixed
- The language can be changed from the user menu, under the theme and the colours, where it was only in My account:
  the browser's, English or French, for every product's pages. A host that signs its own users in, and so has no My
  account, gets it too: the choice is then kept in a cookie of the browser (`switchyard_locale`).

## [1.7.1] - 2026-12-04

### Changed
- Far fewer queries on the suite's pages. What went through the links is read once per request instead of once for
  each of the health checks, the alert signals, the general page and an object's links; the tables of every product
  are measured together, once per connection. The causes counted on the links, the "Started" block of a page and the
  facts of the activity page are asked of the products together instead of one by one, once the products are up to
  date too.

## [1.7.0] - 2026-12-01

### Changed
- Two products that report the same link's activity are counted once: the registry adds up what one product
  reports for a link, and takes the widest of the products' counts (and their latest times) across them, since
  they watch the same traffic (Tollbooth its receptions, Fluxx the runs they started). A product's entries for one
  link still add up.

## [1.6.1] - 2026-12-01

### Fixed
- The yard plan's chosen pair names its two ends as the plan draws them, a product with its mark ("Fluxx —
  Tollbooth" was plain text).
- `SwitchyardKitBundle::VERSION` says the version installed: 1.6.0 still said 1.5.1.

## [1.6.0] - 2026-12-01

### Added
- **Activity** page (`/switchyard/activity`, route `switchyard_activity`, in the suite's menu): every product's
  activity merged by date and refreshed live, filtered by product or to what needs attention, older entries by
  pages. A unit of work is one line with what the other products know it caused as chips (switchyard-contracts'
  `CausedFactsProviderInterface`, tag `switchyard.caused_facts_provider`, each product within the search's time
  budget), and an entry that belongs to a line of the page is folded into it as a chip.
- `ActivityEntry` takes an optional `subject` (what the line is about) and `causedBy` (what it belongs to), last
  in its constructor. `PagedActivityProviderInterface` lets a provider give its older entries; a provider that only
  implements `recent()` shows on the first page only.
- `sy_object(reference)` shows another product's object as "started by" or "caused by" do: its product's mark,
  its label without the product's name in front, linked to its page, and its state when its product gives one
  (switchyard-contracts 1.6).
- `text|sy_products` puts its mark before each product a sentence names ("the caller or Fluxx decides"), for
  translated messages, health check details and alert messages. A product this application does not install
  keeps its name alone.

### Changed
- The "Started" block, the search's late and failed products and the health checks' details show the products
  they name with their marks; a resolver's label loses the product's name in front, since the mark says it.

### Upgrade notes
- Products: give your activity entries a `subject` (and a `causedBy` when they belong to another product's
  object), implement `PagedActivityProviderInterface`, and print other products' objects with `sy_object()` and
  sentences that name a product with `|sy_products`.

## [1.5.1] - 2026-12-01

### Fixed
- The "Started" block (`sy_caused()`) showed each object one word per line: its rows lacked the first cell of the
  feed row grid. The count of identical objects now sits in that cell ("× 36", "× 50+").

## [1.5.0] - 2026-12-01

### Added
- `sy_caused()` draws, on an object's page, what the other products started because of it: the Signalbox calls a
  Fluxx step made, the Fluxx runs an API call launched, the Flagman alerts about a run. It asks every product
  implementing switchyard-contracts' `CausedObjectsProviderInterface`, shows each object once, grouped by product
  with its mark and linked to its page through the products' reference resolvers. Several causes can be given at
  once (a run and its steps). A product that fails is logged and leaves out only its own objects. `sy_caused_objects()`
  and the `CausedObjects` service give the same objects to a page that draws them its own way.
- `CausedObjectsProviderInterface` is tagged `switchyard.caused_objects_provider` automatically.
- In that block, objects of one product that read the same and come from the same cause are one line with their
  count ("× 36", "× 50 or more" past what the kit reads), instead of one identical line each. A product that lists
  everything a cause started on one of its pages implements the new `CausedListProviderInterface`, and the line
  links to that list ("See them all").

## [1.4.0] - 2026-11-30

### Changed
- `/switchyard` is the suite's general page: one sentence on how the suite is doing (with the tracks blocked on
  the yard plan), what needs attention (three lines, then "+ N more"), and one folding block per product with its
  checks (problems first, durations, the ok ones folded), its facts and its probes, open when it has a problem
  and reachable as `/switchyard#<product>`; a line for monitoring tools points at `/switchyard/health.json`. The
  products' cards with the day's figures and the activity feed are gone.
- The yard plan has its own page, `/switchyard/yard`, with "Yard plan" in the suite's menu under the overview.
- `/switchyard/health` redirects (301) to `/switchyard#produits`, and "Health" leaves the suite's menu.

### Added
- Skills for coding agents: `bin/console switchyard:skills:install` copies the skills each installed Switchyard
  package ships (`skills/<name>/` in the package) into the application's `.claude/skills`, `--check` tells
  whether they match the installed versions. The kit ships `switchyard`: installing the products, securing them,
  their tables, their workers and how they work together. Add the command to Composer's `post-install-cmd` and
  `post-update-cmd` scripts.
- `switchyard:setup` and the "Database tables" check see the products' tables through the application's
  `doctrine.dbal.schema_filter`: a filter that keeps them out of `doctrine:migrations:diff` no longer hides them
  from the command, which created them again.
- Yard plan: maintaining or watching a product no longer draws a track. Every product would otherwise have one from
  the scheduler and one from the alerting product, crossing the plan. Its station shows them as two badges instead
  (a clock: its maintenance is scheduled; a pulse: alert rules watch it), red when one of their links has a
  problem; the links stay in the list below the plan. Scheduling one of a product's objects (a workflow) is part of
  the flow and stays a track. A legend under the plan explains the tracks and the badges.
- The general page opens with a block for Switchyard and the application, in place of the headline sentence and the list of what needs
  attention (the problems stay in their products' blocks): the suite's own checks, PHP, Symfony, the environment, the
  disk, the cache and the logs, the database the products are installed on (engine, version, size), and every
  package of the suite (products, kit, ui, contracts) with the version installed and whether a newer one is
  published. The latest versions are read from each package's GitHub tags and kept 12 hours (`switchyard.updates`;
  needs `symfony/http-client`; `enabled: false` for a server that may not call api.github.com). Each product's
  block shows what it takes in the database: its tables (declared by its schema provider, else named after it),
  their size, their rows and the largest, and the tables declared but missing.
- One install for every product's tables: `bin/console switchyard:setup` creates and updates the tables of
  every installed product (`--dump-sql` for a migration, `--check` exits 1 when one is behind, `--product=`
  for some only). A product declares its tables with `Schema\SchemaProviderInterface` (tag `switchyard.schema`,
  autoconfigured), most simply by extending `Schema\DbalSchemaProvider`: the tables as they should be, plus
  `Schema\UpgradeStep`s for the conversions a comparison cannot make, run once and recorded in
  `switchyard_schema_version`. The kit's own user and partner tables are declared the same way.
- The suite's health has a "Database tables" check: a warning naming the products whose tables are behind
  their version (kept five minutes, forgotten by `switchyard:setup`).
- The `utc_datetime_immutable` Doctrine type: the same column as `datetime_immutable`, always written and
  read in UTC whatever PHP's time zone. Registered with DoctrineBundle's types and at boot.
- `HealthCheck` takes an optional `durationMs`, shown next to the check, and a product may implement the new
  `Health\ProductHealthDetailsProviderInterface` (tag `switchyard.health_details`, autoconfigured): `headline()`
  (two short facts at most for its block's head), `facts()` (`HealthFact` label and value) and `probes()`
  (`HealthProbe` method, URL from the product's router, meaning). The suite's general page shows them in the
  product's block.
- `sy_mark(id, size = 16)`: a product's mark alone, at any size, drawn with the theme's colors like in the
  menu. A product's home page uses it rather than its favicon file, whose colors are fixed.
- The links of the application (`docs/design/links.md` in the suite, with switchyard-contracts' `Link`, experimental):
  - a registry of the links the products declare (`LinkProviderInterface`, tag `switchyard.link_provider`), of
    the `#[Link]` attributes on the host's classes, read by a compiler pass, whose start comes from the product
    that runs the class (`LinkOriginProviderInterface`), and of what the products saw (`LinkActivityProviderInterface`);
  - `switchyard.systems`: the host's own systems (`name`, `kind`), named `system:<key>` in links;
  - `bin/console switchyard:links:check [--strict] [--since=1 hour] [--no-traffic]`: lists the links, fails on an
    end that does not resolve, an undeclared system, a dead end (a client, channel or source nothing reaches),
    and with `--strict` on undeclared traffic; the trait `Switchyard\Kit\Test\AssertsLinks` runs the same in CI;
  - the signal `switchyard.link.undeclared` (a state, for Flagman) and two checks of the suite itself on the
    health page (undeclared links, blocked links), reported under `switchyard`;
  - the yard plan on the overview: products as stations at fixed places, partners and systems on their side,
    one track per pair with its links, worst state and moving trains, a sentence above ("Everything flows.",
    "One track blocked."). A station unfolds into its objects through a link; 15 links or fewer open unfolded.
    A partner's page shows its own links at the object level.
- `sy_alert_rule_url(type, attributes = {})`: the address of a new alert rule on a type, pre-filled, from the
  alerting product's `Switchyard\Contracts\Signal\AlertRuleLinkInterface` (switchyard-contracts ^1.4), or null
  without one. A product shows its "Create an alert" link only when it is not null.
- `switchyard.products_order`: the order of the products in every list of the suite (launcher, menu,
  overview, health, search, partners), by product id. It defaults to the way the work flows, `tollbooth,
  fluxx, signalbox, headway, flagman`, instead of the order the application registers its bundles; a
  product the order does not name comes after, in its registration order.

### Changed
- On a phone, the shell's sidebar becomes a menu: a toggle at the start of the page header opens it
  (switchyard-ui 1.4 `data-nav-toggle` and the `menu` icon: raise the constraint at release), the top bar keeps
  one row, and the environment pill (now `.sy-env`, no longer a button look-alike) leaves the page header.
- `sy_product()` no longer writes inline styles: switchyard-ui 1.4 styles `.sy-product` and `.sy-product-mark`, and a
  size other than 16 px is passed as `--mark`.
- The suite pages use switchyard-ui's building blocks instead of inline styles (UI audit): the overview's
  product cards in a `.sy-grid` (no hole with five products, the version moved to the card's foot, figures
  aligned when a label wraps), a long check detail kept to two lines with the whole text in a tooltip, the
  partner page's issues with their message in the wide column, `.sy-split` for the account and user forms
  (no more empty band under a panel header, no 48 px gap), `.sy-pad`, `.more`, the partner trend as
  `.sy-spark-line`.

## [1.3.1] - 2026-11-29

### Fixed
- The partner pages show each product by its mark and name ("Signalbox"), not its lower-case id:
  in the list's products column, in each section's title and in its "Open in …" link.
  `sy_product(id, size, named: true)` renders the name; without it, the id as before.

## [1.3.0] - 2026-11-29

### Added
- The suite's partner pages: `/switchyard/partners` lists every partner, worst first, and
  `/switchyard/partners/{key}` shows who it is (name, owner on our side, contacts, links, notes) and one
  section per product that works with it, through `switchyard-contracts`'
  `Partner\PartnerSectionProviderInterface` (autoconfigured; tag `switchyard.partner_section_provider`).
  Partners come from `switchyard.partners`, from the screens, and from the products' own partner keys.
- `switchyard.partner_storage` (off by default, needs Doctrine DBAL): what is edited from the screens is kept
  in `switchyard_partner` and wins over the configuration field by field, with "back to the configured
  value"; `switchyard:partner:setup` creates the table (`--dump-sql` for a migration). Suite admins create
  partners; editing needs the suite admin or the operator level on a product that knows the partner.
- Partners in the suite search (Ctrl K) and in the suite's menu.

## [1.2.0] - 2026-11-28

### Added
- Three more colours (lagoon, iris, slate) and a contrast switch (soft, normal, high) next to them, in
  the user menu, the side menu with one product and My account (switchyard-ui 1.3).

### Changed
- Requires switchyard-ui 1.3. "High contrast" is no longer a colour: it is the high level of the new
  contrast switch, with any colour.

## [1.1.0] - 2026-11-28

### Added
- A colour picker next to the theme switch, in the user menu, in the side menu with one product and on My
  account: amber, cobalt, raspberry or high contrast (switchyard-ui 1.2 palettes), kept in the browser.

### Changed
- Requires switchyard-ui 1.2.

## [1.0.0] - 2026-11-28

The README's *Versioning* section says what 1.x promises; [UPGRADE-1.0.md](UPGRADE-1.0.md) lists the
changes to make from 0.x.

### Added
- `UserManager::setup()`, `isSetUp()`, `all()`, `find()`, `findByEmail()` and `import()`, which brings over a user from another
  user base with the password hash it has: what products and hosts used `UserStore` for.
- Composer conflicts with `doctrine/dbal` below 4 and `symfony/security-bundle` below 7.4.

### Changed
- `ProductInterface::summary()` is renamed `tagline()`: the launcher's line, not the overview card.
- `AccountSectionProviderInterface` gains `product()`; a product's account sections show only to users
  who can open it.
- Requires switchyard-ui 1.0.

### Removed
- `UserStore`, `UserProvider` and `User`'s constructor are `@internal`, and the `UserStore` and
  `UserProvider` class aliases are gone: use `UserManager` and the `switchyard_kit.user_provider` id.
  `SearchQuery`'s constructor is `@internal` too.

## [0.4.1] - 2026-11-28

### Fixed
- The suite's own pages (overview, health, search, users, my account) and the login have a favicon:
  Switchyard's mark. A product rendering the login itself may pass its own as `brand.favicon`.

## [0.4.0] - 2026-11-28

### Added

- `Attention\AttentionProviderInterface` and `AttentionItem` (tag `switchyard.attention`): what needs
  attention in a product now, shown in the suite bar next to the search as a dot in its tone and a label,
  linking to where it is handled. Asked once per page, only for the products the user can open; an item
  with a count of 0 is hidden.
- `Account\AccountSectionProviderInterface` and `AccountSection` (tag `switchyard.account_section`): pages a
  product adds to the user's own area, listed on My account and in the suite bar's user menu. The product
  serves each page on its own route under `/switchyard/me/<id>`.

## [0.3.3] - 2026-11-28

### Fixed

- The shell's Log out link uses the current firewall's logout path (Symfony's logout URL generator), so it
  signs the user out on hosts whose firewall logs out through a product's route, such as Fluxx's
  `fluxx_logout`, and shows even when the kit's own routes are not imported. Without a logout path on the
  firewall it falls back to `switchyard_logout` as before.

## [0.3.2] - 2026-11-28

### Fixed

- Signing in no longer ends the session when Symfony upgrades the user's password hash at login (a
  higher cost or another algorithm, as with users copied from another product): a suite user now tells
  Symfony a rehash is the same user, while a new password, another access or a disabled account still
  ends the session.

## [0.3.1] - 2026-11-28

### Fixed

- A product card whose lines have no time no longer keeps an empty time column: its lines start at the
  left edge.

## [0.3.0] - 2026-11-28

### Added

- The suite pages (suite.md 2.8), with the kit's routes:
  - the overview at `/switchyard`: needs attention (warning and critical checks, worst first), one card
    per product, the products' activity. With several products, the login lands there;
  - the suite's health at `/switchyard/health`, by product, worst first, with a "problems only" view;
  - `/switchyard/health.json` for monitoring tools, behind `switchyard.health.token`, 503 when a check is
    critical;
  - the suite search at `/switchyard/search`: an HTML page, and JSON for the Ctrl K dialog. Each product
    has a time budget (`switchyard.search.budget_ms`) and a limit; suite admins also find users.
- The interfaces products implement for them, tagged automatically: `HealthCheckProviderInterface`,
  `ProductSummaryProviderInterface`, `ActivityProviderInterface`, `SearchProviderInterface`.
- With several products, the suite bar's brand links to the overview and its field searches the suite. With
  switchyard-ui 0.1.5, the field also opens the Ctrl K search dialog, with each product's mark from
  0.1.6 (switchyard-ui 0.1.7 or later is
  required).
- `sy_product(id, size)`: a product's mark before its id. The suite pages use it wherever they name a
  product (needs attention, health, activity, search, users, My account).

## [0.2.0] - 2026-11-28

### Added

- The suite's users, behind `switchyard.security.enabled` (off by default): a `switchyard_user` table
  through Doctrine DBAL, the `switchyard_users` provider and its password hasher, one login page
  (`/switchyard/login`), the user screens for suite admins (list, create, edit, enable or disable,
  delete with the email typed in), and My account for every user (name, password, language). Each user
  has no access, viewer or operator per product, or is a suite admin; the roles follow
  (`ROLE_<PRODUCT>_VIEWER`, `ROLE_<PRODUCT>_OPERATOR`, `ROLE_SWITCHYARD_ADMIN`). The commands
  `switchyard:user:setup` and `switchyard:user:create`. Routes are imported with `type: switchyard`.
- The user menu of the suite bar, or the menu foot of a product alone, links My account and Log out.
- The user's language from My account applies to every product's pages, through switchyard-ui's
  `LocalePreferenceInterface` (switchyard-ui 0.1.4 or later is required).
- The kit's menu lists the installed products under its own pages, with their marks.

### Changed

- The configuration root is `switchyard` (it was `switchyard_kit`). A product that detects the kit
  with `hasExtension('switchyard_kit')` should also accept `switchyard`.
- Requires sevj/switchyard-ui ^0.1.4.

## [0.1.0] - 2026-11-28

### Added

- `Switchyard\Kit\Product\ProductInterface`: a product declares its id, name, version, home route,
  mark and launcher summary; services implementing it are tagged `switchyard.product`.
- `Switchyard\Kit\Navigation\NavigationProviderInterface` with `NavSection`, `NavItem` and `Tone`: a
  product's side menu, with labels translated in the product's domain, icons from switchyard-ui or
  inline SVG, an active rule per entry, counters with a tone, and hidden entries.
- `@SwitchyardKit/shell.html.twig`, the layout of every product page: Tollbooth's dashboard layout
  with `sy-*` classes, the blocks `title`, `head`, `stylesheets`, `side_header`, `side_foot`, `crumbs`, `toolbar`,
  `search_placeholder`, `body` and `scripts`, and the suite bar with the product launcher and the user
  menu from two installed products.
- The `sy_shell()` Twig function behind it, and the `switchyard` translation domain in English and
  French.
- The launcher lists only the products the current user can open, decided by the host's own
  `access_control` rules for each product's home URL, as the firewall would. Without the security
  component, every product is listed. The suite bar still shows from two installed products.
- Requires sevj/switchyard-ui ^0.1 for the stylesheet, script, icons and asset route.

[Unreleased]: https://github.com/sevj/switchyard-kit/compare/v0.3.1...HEAD
[0.3.1]: https://github.com/sevj/switchyard-kit/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/sevj/switchyard-kit/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/sevj/switchyard-kit/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/sevj/switchyard-kit/releases/tag/v0.1.0
