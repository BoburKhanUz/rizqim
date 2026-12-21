import 'dart:async';
import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:path_provider/path_provider.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_api/rizqim_api.dart';

/// Kill switch: `--dart-define=CLIENT_ERRORS=off` turns capture off at build time (the server has its own one).
const bool _captureEnabled = String.fromEnvironment('CLIENT_ERRORS') != 'off';

/// Glue between Flutter's error hooks and [ClientErrorReporter] (pos_data). Used from each app's `main()`:
///
/// ```dart
/// Future<void> main() => PosErrorCapture.run(
///   app: PosErrorApp.cashier, release: AppConfig.fullVersion,
///   body: (PosErrorCapture capture) async {
///     final client = RizqimClient(...);
///     capture.attach(client); // as early as possible: startup failures are then sent too
///     ...; runApp(...); });
/// ```
///
/// The disk queue opens right away in [run] (before any client exists); [attach] only adds the sender later. Errors
/// that happen before the folder is known wait in memory and are written once it opens. Every error is also passed
/// to Flutter's own console report. Nothing here is awaited by UI code; capture failures are swallowed.
class PosErrorCapture {
  PosErrorCapture._(this.reporter, this._supportDirectory);

  /// For tests: a capture around [reporter] that opens its queue folder with [supportDirectory].
  @visibleForTesting
  PosErrorCapture.forTest(
    this.reporter, {
    Future<Directory> Function()? supportDirectory,
  }) : _supportDirectory = supportDirectory ?? getApplicationSupportDirectory;

  final ClientErrorReporter reporter;
  final Future<Directory> Function() _supportDirectory;

  /// Installs the hooks and runs [body] inside a guarded zone (same zone for binding init and `runApp`).
  ///
  /// [persist] false keeps the queue in memory only: for a second Flutter engine of the same app (it has no client
  /// and must not share the first engine's queue file).
  static Future<void> run({
    required String app,
    required String release,
    required Future<void> Function(PosErrorCapture capture) body,
    bool persist = true,
    @visibleForTesting Future<Directory> Function()? supportDirectory,
    @visibleForTesting bool? enabled,
  }) async {
    final PosErrorCapture capture = PosErrorCapture._(
      ClientErrorReporter(
        app: app,
        release: release,
        platform: _platform(),
        queue: ClientErrorQueue(),
        enabled: enabled ?? _captureEnabled,
      ),
      supportDirectory ?? getApplicationSupportDirectory,
    );
    await runZonedGuarded<Future<void>>(
      () async {
        capture.installHooks();
        if (persist) {
          unawaited(capture.open());
        } else {
          capture.reporter.start();
        }
        await body(capture);
      },
      (Object error, StackTrace stack) => capture._record(error, stack),
    );
  }

  /// Chains onto `FlutterError.onError` and `PlatformDispatcher.onError`.
  @visibleForTesting
  void installHooks() {
    final FlutterExceptionHandler? previous = FlutterError.onError;
    FlutterError.onError = (FlutterErrorDetails details) {
      reporter.report(details.exception, details.stack);
      if (previous != null) {
        previous(details);
      } else {
        FlutterError.presentError(details);
      }
    };
    final bool Function(Object, StackTrace)? previousPlatform =
        PlatformDispatcher.instance.onError;
    PlatformDispatcher.instance.onError = (Object error, StackTrace stack) {
      _record(error, stack);
      return previousPlatform?.call(error, stack) ?? true;
    };
  }

  /// Queues the error and still shows it on the console (debug and release logs), as Flutter would.
  void _record(Object error, StackTrace stack) {
    reporter.report(error, stack);
    try {
      FlutterError.presentError(
        FlutterErrorDetails(exception: error, stack: stack, library: 'rizqim'),
      );
    } on Object {
      // logging is best effort
    }
  }

  /// Gives the reporter the device client; sending starts once the client says it is paired and online. Never throws.
  void attach(RizqimClient client, {bool Function()? isOnline}) {
    attachTransport(
      () => dioClientErrorTransport(client.dio),
      () => client.auth.isPaired && (isOnline?.call() ?? true),
    );
  }

  /// [attach] with the pieces built lazily, so a failure while building them is swallowed too.
  @visibleForTesting
  void attachTransport(
    ClientErrorTransport Function() makeTransport,
    bool Function() canSend,
  ) {
    try {
      reporter
        ..transport = makeTransport()
        ..canSend = canSend;
    } on Object {
      // capture is optional: errors stay queued, the flusher simply has nothing to send with
    }
    // idempotent; also covers an `open()` that has not finished yet
    reporter.start();
  }

  /// Opens the on-disk queue and starts the flusher. When the app folder is unknown the reporter still starts, with
  /// the queue in memory only.
  @visibleForTesting
  Future<void> open() async {
    try {
      final Directory support = await _supportDirectory();
      reporter.queue.file = File('${support.path}/client_errors.json');
      await reporter.queue.load();
    } on Object {
      // no folder: errors stay in memory only
    } finally {
      reporter.start();
    }
  }

  static String _platform() {
    try {
      return normalizePlatform(Platform.operatingSystem);
    } on Object {
      return 'unknown';
    }
  }
}
