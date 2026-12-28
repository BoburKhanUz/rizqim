/// The courier app's data layer (docs/PHASE7_PLAN.md, stage 7A). No Flutter here: `dart test` runs it.
///
/// The screens use `CourierStore` (state, actions, session); the app opens it once and wraps it in a `Listenable`.
///
/// * `src/models`: the contract's shapes, `src/api`: the routes and refusals, `src/queue`: the action journal on the
///   disk, `src/sender`: the journal to `POST /courier/sync`, `src/refresh`: when the lists are read, `src/live`: the
///   Reverb channel, `src/store`: `CourierStore`;
/// * `src/testing` (`package:courier_data/testing.dart`, tests only): `FakeCourierServer`, answering from
///   `packages/api-spec/fixtures/courier/*.json`;
/// * `src/errors`: the error reporter (a copy of the POS one);
/// * `src/cash`, `src/earnings`: the courier's account with the store and what they earned.
///
/// The public surface is exported from this file only; a new folder adds its exports below, in its own block.
library;

// --- K0-A: error reports --------------------------------------------------------------------------------------------
export 'src/errors/client_error_dio_transport.dart';
export 'src/errors/client_error_queue.dart';
export 'src/errors/client_error_reporter.dart';
export 'src/errors/client_error_scrub.dart';

// --- K1-A1: models, API, journal, sender, store, refresh, live ------------------------------------------------------
export 'src/api/courier_api.dart';
export 'src/live/courier_live.dart';
export 'src/models/delivery.dart';
export 'src/models/enums.dart';
export 'src/models/events.dart';
export 'src/models/json.dart' show Json, isoUtc;
export 'src/models/me.dart';
export 'src/models/sync.dart';
export 'src/queue/courier_action_queue.dart';
export 'src/queue/journal_codec.dart' show uuidV7;
export 'src/queue/journal_lock.dart' show JournalInUseException;
export 'src/refresh/courier_refresher.dart';
export 'src/sender/courier_sender.dart';
export 'src/sender/server_clock.dart';
export 'src/store/courier_store.dart';
export 'src/store/optimistic.dart';

// --- K2-A5: cash and earnings ---------------------------------------------------------------------------------------
export 'src/cash/amount.dart';
export 'src/cash/cash_account.dart';
export 'src/cash/cash_due.dart';
export 'src/earnings/earnings.dart';
