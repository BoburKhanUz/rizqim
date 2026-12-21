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
///   body: (PosErrorCapture capture) async { ...; capture.attach(client); runApp(...); });
/// ```
///
/// Errors raised before [attach] wait in memory. Nothing here is awaited by UI code; capture failures are swallowed.
class PosErrorCapture {
  PosErrorCapture._(this.reporter);

  final ClientErrorReporter reporter;

  /// Installs the hooks and runs [body] inside a guarded zone (same zone for binding init and `runApp`).
  static Future<void> run({
    required String app,
    required String release,
    required Future<void> Function(PosErrorCapture capture) body,
  }) async {
    final PosErrorCapture capture = PosErrorCapture._(
      ClientErrorReporter(
        app: app,
        release: release,
        platform: _platform(),
        queue: ClientErrorQueue(),
        enabled: _captureEnabled,
      ),
    );
    await runZonedGuarded<Future<void>>(
      () async {
        final FlutterExceptionHandler? previous = FlutterError.onError;
        FlutterError.onError = (FlutterErrorDetails details) {
          capture.reporter.report(details.exception, details.stack);
          if (previous != null) {
            previous(details);
          } else {
            FlutterError.presentError(details);
          }
        };
        final bool Function(Object, StackTrace)? previousPlatform = PlatformDispatcher.instance.onError;
        PlatformDispatcher.instance.onError = (Object error, StackTrace stack) {
          capture.reporter.report(error, stack);
          return previousPlatform?.call(error, stack) ?? true;
        };
        await body(capture);
      },
      (Object error, StackTrace stack) => capture.reporter.report(error, stack),
    );
  }

  /// Gives the reporter the device client and the app folder, then starts the background flusher. Never throws.
  void attach(RizqimClient client, {bool Function()? isOnline}) {
    try {
      reporter
        ..transport = dioClientErrorTransport(client.dio)
        ..canSend = (() => client.auth.isPaired && (isOnline?.call() ?? true));
      unawaited(_open());
    } on Object {
      // capture is optional
    }
  }

  Future<void> _open() async {
    try {
      final Directory support = await getApplicationSupportDirectory();
      reporter.queue.file = File('${support.path}/client_errors.json');
      await reporter.queue.load();
      reporter.start();
    } on Object {
      // no folder: errors stay in memory only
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
