import 'dart:async';
import 'dart:typed_data';

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_hardware/pos_hardware.dart';
import 'package:pos_hardware/testing.dart';

const PrinterConfig kitchen = PrinterConfig(
  id: 'kitchen',
  name: 'Oshxona',
  target: LanPrinterTarget('10.0.0.10'),
);

Uint8List doc(String text) =>
    (EscPosBuilder()
          ..init()
          ..textLine(text))
        .build();

const PrinterException offline = PrinterException(
  PrinterErrorKind.offline,
  "Printerga ulanib bo'lmadi",
);

/// Audit F8: the print queue.
void main() {
  test('a drawer kick does not wait out the retries of a document: it opens during the first wait', () async {
    final MemoryPrinterTransport printer = MemoryPrinterTransport();
    final List<Completer<void>> waits = <Completer<void>>[];
    final PrintQueue queue = PrintQueue(
      transportFor: (_) => printer,
      sleep: (Duration d) {
        final Completer<void> c = Completer<void>();
        waits.add(c);
        return c.future;
      },
    );
    // The printer is unreachable: the receipt waits 1 s, 3 s, 10 s between its tries
    printer.failNext(4, offline);
    final PrintJob receipt = queue.submit(kitchen, doc('R'), title: 'Chek');
    await pumpEventQueue();
    expect(receipt.attempts, 1);
    expect(waits, hasLength(1));

    final PrintJob drawer = queue.openDrawer(
      kitchen,
      Uint8List.fromList(<int>[27, 112, 0]),
    );
    await pumpEventQueue();
    // Still in the receipt's first wait: the drawer was tried already (the fake printer fails it too, once)
    expect(waits, hasLength(1));
    expect(drawer.attempts, 1);
    expect(drawer.status, PrintJobStatus.failed);
    expect(queue.jobsOf('kitchen'), <PrintJob>[receipt]);

    for (final Completer<void> c in waits.toList()) {
      if (!c.isCompleted) c.complete();
    }
    await pumpEventQueue();
    await queue.dispose();
  });

  test('a drawer kick asked during a document wait opens the drawer at once when the printer answers', () async {
    final MemoryPrinterTransport printer = MemoryPrinterTransport();
    final List<Completer<void>> waits = <Completer<void>>[];
    final PrintQueue queue = PrintQueue(
      transportFor: (_) => printer,
      sleep: (Duration d) {
        final Completer<void> c = Completer<void>();
        waits.add(c);
        return c.future;
      },
    );
    printer.failNext(1, offline);
    final PrintJob receipt = queue.submit(kitchen, doc('R'), title: 'Chek');
    await pumpEventQueue();
    expect(waits, hasLength(1));
    final PrintJob drawer = queue.openDrawer(
      kitchen,
      Uint8List.fromList(<int>[27, 112, 0]),
    );
    await pumpEventQueue();
    expect(drawer.status, PrintJobStatus.done);
    expect(printer.drawerOpens, 1);
    expect(receipt.status, PrintJobStatus.queued);
    waits.single.complete();
    await receipt.done;
    expect(receipt.attempts, 2);
    expect(printer.drawerOpens, 1);
    await queue.dispose();
  });

  test('the queue of a printer is bounded: past the limit the oldest waiting document is dropped and said '
      'so', () async {
    final MemoryPrinterTransport printer = MemoryPrinterTransport();
    final PrintQueue queue = PrintQueue(
      transportFor: (_) => printer,
      retryPolicy: RetryPolicy.none,
      maxWaitingPerPrinter: 3,
    );
    final List<PrintJob> dropped = <PrintJob>[];
    queue.jobUpdates.listen((PrintJob j) {
      if (j.dropped) dropped.add(j);
    });
    // Paper out: the lane stops, tickets pile up
    printer.failNext(
      2,
      const PrinterException(PrinterErrorKind.paperOut, "Qog'oz tugadi"),
    );
    final PrintJob first = queue.submit(
      kitchen,
      doc('1'),
      title: 'Oshxona cheki 1',
    );
    await pumpEventQueue();
    expect(first.status, PrintJobStatus.failed);
    final PrintJob second = queue.submit(
      kitchen,
      doc('2'),
      title: 'Oshxona cheki 2',
    );
    final PrintJob third = queue.submit(
      kitchen,
      doc('3'),
      title: 'Oshxona cheki 3',
    );
    expect(queue.jobsOf('kitchen'), hasLength(3));
    final PrintJob fourth = queue.submit(
      kitchen,
      doc('4'),
      title: 'Oshxona cheki 4',
    );
    await pumpEventQueue();

    // (the ticket that stopped the lane is gone: the next one is tried, and stops it again while the paper is out)
    expect(queue.jobsOf('kitchen'), <PrintJob>[second, third, fourth]);
    expect(second.status, PrintJobStatus.failed);
    expect(queue.stateOf('kitchen').paused, isTrue);
    expect(dropped, <PrintJob>[first]);
    expect(first.status, PrintJobStatus.canceled);
    expect(first.lastError, contains("navbati to'ldi"));
    // The drawer is never counted or dropped
    queue.openDrawer(kitchen, Uint8List.fromList(<int>[27, 112, 0]));
    await pumpEventQueue();
    expect(printer.drawerOpens, 1);
    expect(queue.jobsOf('kitchen'), hasLength(3));

    // Paper is back: the rest prints in order
    queue.resume('kitchen');
    await Future.wait(<Future<PrintJob>>[second.done, third.done, fourth.done]);
    expect(printer.received.skip(1).map((Uint8List b) => b[5]), <int>[
      50,
      51,
      52,
    ]);
    await queue.dispose();
  });
}
