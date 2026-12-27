import 'dart:async';
import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:courier_data/courier_data.dart';
import 'package:rizqim_courier/src/errors/error_capture.dart';

ClientErrorReporter _reporter() => ClientErrorReporter(
  app: CourierErrorApp.courier,
  release: '1.0.0+1',
  platform: 'android',
  queue: ClientErrorQueue(),
);

Future<void> _pump() => Future<void>.delayed(const Duration(milliseconds: 20));

void main() {
  late FlutterExceptionHandler? savedFlutter;
  late bool Function(Object, StackTrace)? savedPlatform;
  late DebugPrintCallback savedDebugPrint;
  late List<String> printed;

  setUp(() {
    savedFlutter = FlutterError.onError;
    savedPlatform = PlatformDispatcher.instance.onError;
    savedDebugPrint = debugPrint;
    printed = <String>[];
    debugPrint = (String? m, {int? wrapWidth}) => printed.add(m ?? '');
  });
  tearDown(() {
    FlutterError.onError = savedFlutter;
    PlatformDispatcher.instance.onError = savedPlatform;
    debugPrint = savedDebugPrint;
  });

  test('hooks are installed: Flutter and platform errors reach the queue and the console', () {
    final CourierErrorCapture c = CourierErrorCapture.forTest(_reporter());
    c.installHooks();
    FlutterError.onError!(
      FlutterErrorDetails(
        exception: StateError('widget boom'),
        stack: StackTrace.current,
      ),
    );
    final bool handled = PlatformDispatcher.instance.onError!(
      StateError('platform boom'),
      StackTrace.current,
    );
    expect(handled, isTrue);
    final List<String> messages = c.reporter.queue.entries
        .map((ClientErrorEntry e) => e.message)
        .toList();
    expect(messages.any((String m) => m.contains('widget boom')), isTrue);
    expect(messages.any((String m) => m.contains('platform boom')), isTrue);
    expect(
      printed.join('\n'),
      contains('platform boom'),
      reason: 'swallowed errors are still logged',
    );
  });

  test('run: zone errors reach the queue and are logged; the queue opens before any client', () async {
    final Directory dir = Directory.systemTemp.createTempSync('cap');
    addTearDown(() => dir.deleteSync(recursive: true));
    late CourierErrorCapture captured;
    await CourierErrorCapture.run(
      app: CourierErrorApp.courier,
      release: '1.0.0+1',
      supportDirectory: () async => dir,
      body: (CourierErrorCapture capture) async {
        captured = capture;
        unawaited(Future<void>(() => throw StateError('zone boom')));
        await _pump();
        await _pump();
      },
    );
    expect(
      captured.reporter.queue.entries.single.message,
      contains('zone boom'),
    );
    expect(printed.join('\n'), contains('zone boom'));
    expect(
      captured.reporter.queue.file?.path,
      '${dir.path}/client_errors.json',
    );
    await captured.reporter.queue.settled();
    expect(File('${dir.path}/client_errors.json').existsSync(), isTrue);
    captured.reporter.stop();
  });

  test('persist:false never touches the disk and does not throw', () async {
    var asked = false;
    late CourierErrorCapture captured;
    await CourierErrorCapture.run(
      app: CourierErrorApp.courier,
      release: '1.0.0+1',
      persist: false,
      supportDirectory: () async {
        asked = true;
        throw StateError('must not be asked');
      },
      body: (CourierErrorCapture capture) async {
        captured = capture;
        capture.reporter.report(StateError('second screen'), null);
      },
    );
    expect(asked, isFalse);
    expect(captured.reporter.queue.file, isNull);
    expect(captured.reporter.queue.length, 1);
    captured.reporter.stop();
  });

  test('a failing app folder still starts the reporter (memory only), and it sends once attached', () async {
    final List<List<Map<String, Object?>>> sent =
        <List<Map<String, Object?>>>[];
    final ClientErrorReporter r = ClientErrorReporter(
      app: CourierErrorApp.courier,
      queue: ClientErrorQueue(),
      flushInterval: const Duration(milliseconds: 10),
    );
    final CourierErrorCapture c = CourierErrorCapture.forTest(
      r,
      supportDirectory: () => throw const FileSystemException('no folder'),
    );
    r.report(StateError('early'), null);
    await c.open();
    expect(r.queue.file, isNull);
    c.attachTransport(
      () => (List<Map<String, Object?>> reports, String key) async {
        sent.add(reports);
        return 202;
      },
      () => true,
    );
    await Future<void>.delayed(const Duration(milliseconds: 60));
    r.stop();
    expect(sent, hasLength(1));
    expect(sent.single.single['message'], contains('early'));
    expect(r.queue.isEmpty, isTrue);
  });

  test('attach failure is swallowed and the reporter still starts', () async {
    final ClientErrorReporter r = _reporter();
    final CourierErrorCapture c = CourierErrorCapture.forTest(
      r,
      supportDirectory: () => throw StateError('x'),
    );
    expect(
      () => c.attachTransport(() => throw StateError('no dio'), () => true),
      returnsNormally,
    );
    await c.open();
    expect(r.report(StateError('after'), null), isTrue);
    await r.flush(); // no transport: nothing sent, nothing thrown
    expect(r.queue.length, 1);
    r.stop();
  });
}
