import 'dart:async';
import 'dart:math';

import 'package:dio/dio.dart';

import 'package:pos_sync/pos_sync.dart' show newUuid;
import 'package:rizqim_api/rizqim_api.dart' show ApiException;

import 'client_error_queue.dart';
import 'client_error_scrub.dart';

/// Sends one batch; returns the HTTP status. A network failure is thrown (or any exception): both mean "back off".
typedef ClientErrorTransport = Future<int> Function(
  List<Map<String, Object?>> reports,
  String idempotencyKey,
);

/// The app identifier the courier app reports under (`ClientErrorApp::COURIER` on the server, wave K0-S).
abstract final class CourierErrorApp {
  static const String courier = 'courier';
}

/// A copy of the POS reporter (pos_data `ClientErrorReporter`, docs/PHASE7_PLAN.md K0-A: "xato yig'gich nusxasi"),
/// kept apart so that the courier app does not link the POS data layer. Differences: the sender uses the courier's
/// own session ([dioClientErrorTransport]), server refusals are [ApiException], and the scrubber also removes
/// coordinates.
///
/// Captures app errors into a small queue and sends them in the background. Rules:
///
/// * [report] is synchronous, cheap and never throws; nothing here is awaited by UI or sale code.
/// * The flusher runs on its own timer, only when [canSend] says a courier is signed in and online.
/// * 429 / 5xx / network failure: the same batch is retried later with a doubling delay (same `Idempotency-Key`);
///   any other 4xx drops the batch; 2xx removes it.
/// * Failures of the reporter itself are swallowed, never queued and never reported.
class ClientErrorReporter {
  ClientErrorReporter({
    required this.app,
    required this.queue,
    this.release,
    this.platform,
    this.transport,
    this.canSend,
    this.enabled = true,
    DateTime Function()? clock,
    this.flushInterval = const Duration(seconds: 30),
    this.baseDelay = const Duration(seconds: 30),
    this.maxDelay = const Duration(minutes: 15),
    this.dedupeWindow = const Duration(seconds: 60),
    this.batchSize = 10,
    Random? random,
  }) : _clock = clock ?? DateTime.now,
       _random = random; // ignore: prefer_initializing_formals

  final String app;
  final ClientErrorQueue queue;
  final String? release;
  final String? platform;

  /// Set once the device client exists (errors before that wait in the queue).
  ClientErrorTransport? transport;

  /// Signed in and online. `null` means never send.
  bool Function()? canSend;

  /// Kill switch: when false nothing is queued or sent.
  bool enabled;

  final DateTime Function() _clock;
  final Random? _random;
  final Duration flushInterval;
  final Duration baseDelay;
  final Duration maxDelay;
  final Duration dedupeWindow;
  final int batchSize;

  /// Small facts only; keys that look personal are dropped by the scrubber.
  final Map<String, Object?> context = <String, Object?>{};

  final Map<String, DateTime> _seen = <String, DateTime>{};
  Timer? _timer;
  bool _busy = false;
  bool _inside = false;
  DateTime? _notBefore;
  Duration _delay = Duration.zero;

  Duration get currentDelay => _delay;

  /// Current screen/route name (no ids, no query).
  void setScreen(String name) {
    context['screen'] = clip(scrubText(stripQuery(name)), 80);
  }

  /// Queues [error]; returns true when it was accepted (not a duplicate, not disabled). Never throws.
  bool report(Object error, StackTrace? stack, {String? path}) {
    if (_inside || !enabled) return false;
    _inside = true;
    try {
      final String type = _typeOf(error);
      final String message = clip(
        scrubText(_messageOf(error)),
        maxMessageChars,
      );
      final String scrubbedStack = stack == null
          ? ''
          : scrubStack(stack.toString());
      final String fp = _fingerprint(type, message, scrubbedStack);
      final DateTime now = _clock();
      _seen.removeWhere(
        (String _, DateTime t) => now.difference(t) > dedupeWindow,
      );
      final DateTime? last = _seen[fp];
      if (last != null && now.difference(last) <= dedupeWindow) return false;
      if (_seen.length >= 200) _seen.remove(_seen.keys.first);
      _seen[fp] = now;
      final Map<String, Object?> ctx = scrubContext(<String, Object?>{
        ...context,
      });
      queue.add(
        ClientErrorEntry(
          at: now.millisecondsSinceEpoch,
          type: type,
          message: message,
          fingerprint: fp,
          stack: scrubbedStack.isEmpty ? null : scrubbedStack,
          path: path == null ? null : clip(stripQuery(path), 200),
          context: ctx,
        ),
      );
      return true;
    } on Object {
      return false;
    } finally {
      _inside = false;
    }
  }

  /// Starts the background flusher (idempotent).
  void start() {
    _timer ??= Timer.periodic(flushInterval, (_) => unawaited(flush()));
  }

  void stop() {
    _timer?.cancel();
    _timer = null;
  }

  /// One flush attempt. Safe to call any time; never throws.
  Future<void> flush() async {
    if (_busy || !enabled) return;
    _busy = true;
    try {
      final ClientErrorTransport? send = transport;
      final bool Function()? gate = canSend;
      if (send == null || gate == null || !gate()) return;
      final DateTime now = _clock();
      final DateTime? wait = _notBefore;
      if (wait != null && now.isBefore(wait)) return;
      await queue.load();
      final List<ClientErrorEntry> batch = _nextBatch();
      if (batch.isEmpty) return;
      final int status;
      try {
        status = await send(<Map<String, Object?>>[
          for (final ClientErrorEntry e in batch)
            e.toReport(
              app: app,
              release: validRelease(release),
              platform: normalizePlatform(platform),
            ),
        ], batch.first.batchKey!);
      } on Object {
        _backOff();
        return;
      }
      if (status >= 200 && status < 300) {
        _clearBackoff();
        _remove(batch);
      } else if (status == 429 || status >= 500) {
        _backOff();
      } else {
        // 4xx other than 429: the server will not accept this batch, ever
        _clearBackoff();
        _remove(batch);
      }
    } on Object {
      // never reported
    } finally {
      _busy = false;
    }
  }

  List<ClientErrorEntry> _nextBatch() {
    final List<ClientErrorEntry> all = queue.entries;
    if (all.isEmpty) return const <ClientErrorEntry>[];
    final String? stamped = all.first.batchKey;
    if (stamped != null) {
      // a batch that was already tried: the same entries, the same key
      return <ClientErrorEntry>[
        for (final ClientErrorEntry e in all)
          if (e.batchKey == stamped) e,
      ].take(batchSize).toList();
    }
    final List<ClientErrorEntry> fresh = all
        .where((e) => e.batchKey == null)
        .take(batchSize)
        .toList();
    queue.stamp(fresh, newUuid(_random));
    return fresh;
  }

  void _remove(List<ClientErrorEntry> batch) {
    final Set<ClientErrorEntry> gone = batch.toSet();
    queue.removeWhere(gone.contains);
  }

  void _backOff() {
    _delay = _delay == Duration.zero
        ? baseDelay
        : Duration(
            milliseconds: min(
              _delay.inMilliseconds * 2,
              maxDelay.inMilliseconds,
            ),
          );
    _notBefore = _clock().add(_delay);
  }

  void _clearBackoff() {
    _delay = Duration.zero;
    _notBefore = null;
  }

  static String _typeOf(Object e) {
    if (e is DioException) return 'DioException';
    if (e is ApiException) return 'ApiException';
    return clip(
      e.runtimeType.toString().replaceAll(RegExp(r'[^\w$.<>]'), ''),
      120,
    );
  }

  /// Network and server exceptions carry URLs, bodies and server texts: only their shape is reported.
  static String _messageOf(Object e) {
    if (e is DioException) {
      return 'DioException ${e.type.name} status=${e.response?.statusCode ?? 0}';
    }
    if (e is ApiException) {
      // the server's text may name a customer or an address: only the shape
      return 'ApiException status=${e.statusCode ?? 0} reason=${e.reason ?? '-'}';
    }
    if (e is FormatException) {
      // its message usually holds the parsed input (names, numbers, receipt text)
      return 'FormatException (details not reported)';
    }
    // unknown type: the type plus a short scrubbed start of its text
    String text;
    try {
      text = e.toString();
    } on Object {
      text = '(no text)';
    }
    return '${_typeOf(e)}: ${clip(scrubText(text), 120)}';
  }

  static String _fingerprint(String type, String message, String stack) {
    final String firstLines = stack
        .split('\n')
        .take(3)
        .map((String l) => l.replaceAll(RegExp(r':\d+(:\d+)?'), ''))
        .join('|');
    return '$type|${message.replaceAll(RegExp(r'\d+'), '#')}|$firstLines';
  }
}
