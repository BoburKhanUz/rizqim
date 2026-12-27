/// The courier app's data layer (docs/PHASE7_PLAN.md, stage 7A). No Flutter here: `dart test` runs it.
///
/// Wave K0-A is the skeleton: the package, its place in the workspace and the error reporter (a copy of the POS
/// one). The layout the later waves fill in, each agent in its own folder:
///
/// * `src/models`, `src/repositories`, `src/store` (`CourierStore`), `src/queue` (`CourierActionQueue`, the journal
///   bound to the courier's id, built on the `pos_sync` file journal), `src/sender`, `src/refresh`, `src/live`,
///   `src/testing` (`FakeCourierServer`, answering from `packages/api-spec/fixtures/courier/*.json`): K1-A1;
/// * `src/cash`, `src/earnings`: K2-A5.
///
/// The public surface is exported from this file only; a new folder adds its exports below, in its own block.
library;

// --- K0-A: error reports --------------------------------------------------------------------------------------------
export 'src/errors/client_error_dio_transport.dart';
export 'src/errors/client_error_queue.dart';
export 'src/errors/client_error_reporter.dart';
export 'src/errors/client_error_scrub.dart';
