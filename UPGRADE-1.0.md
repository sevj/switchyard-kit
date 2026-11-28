# Upgrading to switchyard-kit 1.0

From 0.3 or 0.4. Each change is small; a product needs a release that requires `^1.0`.

## Products

- `ProductInterface::summary(): ?string`, the launcher's line, is now `tagline(): ?string`. It was easy to
  mix up with `ProductSummaryProviderInterface::summary()`, the overview card.

  ```diff
  -    public function summary(): ?string
  +    public function tagline(): ?string
  ```

- `AccountSectionProviderInterface` gains `product(): string`, like every other provider: a product's
  account sections show only to users who can open it.

- switchyard-ui 1.0: declare the asset route by importing the route type `switchyard_ui` (or with
  `AssetRoutes::add()`), not by naming `Switchyard\Ui\Asset\AssetController`, which is internal. The kit
  now also serves the assets under `/switchyard/assets/…`.

## Code that handles users

`UserStore` and `User`'s constructor are internal, and the `UserStore` and `UserProvider` class aliases
are gone. Use `UserManager`:

| 0.x | 1.0 |
| --- | --- |
| `UserStore::setup()` / `exists()` | `UserManager::setup()` / `isSetUp()` |
| `UserStore::search('', …)` to read every user | `UserManager::all()` |
| `UserStore::find()` / `findByEmail()` | `UserManager::find()` / `findByEmail()` |
| `UserStore::insert(new User(…))` with a hash | `UserManager::import(email, passwordHash, …)` |
| autowiring `UserProvider` | the service id `switchyard_kit.user_provider` |

## Hosts

Nothing to change. Composer now refuses `doctrine/dbal` below 4 and `symfony/security-bundle` below 7.4,
which the kit never supported.
