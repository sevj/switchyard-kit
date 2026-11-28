# Changelog

All notable changes to this package are documented in this file. The format follows
[Keep a Changelog 1.1.0](https://keepachangelog.com/en/1.1.0/), and the package follows
[Semantic Versioning](https://semver.org/).

## [Unreleased]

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

[Unreleased]: https://github.com/sevj/switchyard-kit/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/sevj/switchyard-kit/releases/tag/v0.1.0
