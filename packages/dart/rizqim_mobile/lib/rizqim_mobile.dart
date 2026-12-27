/// Code shared by the Rizqim phone apps (courier, partner, customer). Empty for now.
///
/// After wave K1 merges, step U moves it here from the courier app, without copies (docs/PHASE8_PLAN.md section 7):
/// `config/` (AppConfig base), `session/` (token store, device uuid, sign-out on 401), `login/` (phone and code),
/// `push/`, `update/` (the forced update gate), `errors/` (the error reporter), `l10n/` (the text registry),
/// `links/` (tel:, maps, https) and, later, `vendor_guides/`.
///
/// Never here: an app's data package, money types, the courier's shift and location, the partner's alert module;
/// the sign-in API and the theme stay in `rizqim_api` and `rizqim_ui`.
library;
