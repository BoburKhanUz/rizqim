import 'dart:async';
import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart' show RequestOptions;
import 'package:fake_async/fake_async.dart';
import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_api/rizqim_api.dart' show MemoryKeyValueStore;
import 'package:test/test.dart';

import 'support/wait.dart';

/// A stock-in from photos, from the first photo into the stock: the states of an import, what gets lost on the way, and
/// that one paper never makes two receipts.
void main() {
  late FakePartnerServer server;
  late MemoryKeyValueStore disk;
  late PartnerData data;

  FakeStockPhotos photos() => server.stockPhotos;
  StockDesk desk([int branch = 12]) => data.stockPhotos.desk(branch);

  Future<void> signIn({int staffId = 31}) async {
    await server.signIn(data, staffId: staffId);
    await settled(server);
  }

  setUp(() async {
    server = FakePartnerServer();
    server.stores[7]!.stockPhoto = true;
    server.staff[31]!.permissions = <String>{
      ...FakePartnerServer.managerPermissions,
      'costs.view',
    };
    server.staff[32]!.permissions = server.staff[31]!.permissions;
    photos().stockUp();
    disk = MemoryKeyValueStore();
    data = server.data(store: disk);
    addTearDown(() => data.dispose());
    await signIn();
  });

  /// The app was closed by Android and opened again on the same phone.
  Future<void> restart() async {
    await settled(server);
    await data.dispose();
    data = server.data(store: disk);
    await data.start();
    await data.refresh();
    await settled(server);
  }

  Uint8List page(int n) => Uint8List.fromList(<int>[0xFF, 0xD8, n]);

  /// A page of the import is on the screen.
  void look([StockDesk? at]) => addTearDown((at ?? desk()).watch(page: true));

  Future<void> photographed({
    List<FakePaper> papers = const <FakePaper>[],
    int pages = 1,
  }) async {
    photos().next.addAll(papers);
    expect(
      await desk().start(
        PaperAttempt(<Uint8List>[
          for (int i = 0; i < pages; i++) page(server.requests.length + i),
        ]),
        anyway: true,
      ),
      isNull,
    );
    await desk().read();
  }

  StockLine line(String name) =>
      desk().current!.lines.firstWhere((StockLine l) => l.name == name);

  int receipts() => photos().receipts.length;

  group('whether the store has it', () {
    const Set<String> withoutStock = <String>{'orders.view', 'orders.manage'};

    test('the flag and the permission, both', () async {
      expect(data.stockPhotos.on, isTrue);
      server.stores[7]!.stockPhoto = false;
      await data.refresh();
      await settled(server);
      expect(data.stockPhotos.on, isFalse);
      server.stores[7]!.stockPhoto = true;
      server.staff[31]!.permissions = withoutStock;
      await data.refresh();
      await settled(server);
      expect(data.stockPhotos.on, isFalse);
    });

    test('is not asked for somebody who may not do it', () async {
      final PartnerData other = server.data();
      addTearDown(other.dispose);
      server.staff[32]!.permissions = withoutStock;
      final int before = server.requestsTo('/features').length;
      await server.signIn(other, staffId: 32);
      await settled(server);
      expect(server.requestsTo('/features'), hasLength(before));
      expect(other.stockPhotos.on, isFalse);
    });

    test('a question without an answer takes nothing away, and is no problem '
        'of the app; an older server has nothing', () async {
      server.faults.add(FakeFault(path: '/features', kind: FaultKind.noAnswer));
      await data.refresh();
      await settled(server);
      expect(data.stockPhotos.on, isTrue);
      expect(data.session.problem, isNull);
      server.faults.add(
        FakeFault(path: '/features', kind: FaultKind.status, status: 404),
      );
      await data.refresh();
      await settled(server);
      expect(data.stockPhotos.on, isFalse);
      expect(data.session.problem, isNull);
    });

    test('a refusal says it at once', () async {
      server.stores[7]!.stockPhoto = false;
      await desk().look();
      expect(data.stockPhotos.on, isFalse);
      expect(desk().problem!.reasonCode, 'stock_photo_off');
    });
  });

  group('the photos', () {
    test('whose answer was lost are known by the time and their number', () {
      final DateTime sent = DateTime.utc(2027, 1, 1, 9);
      bool isIn(Duration later, {int photos = 1}) =>
          PaperAttempt(<Uint8List>[page(1)], sent: (key: 'k', at: sent)).isIn(
            StockImport(
              id: 1,
              status: StockImportStatus.ready,
              branchId: 12,
              createdAt: sent.add(later),
              photos: <StockPhoto>[
                for (int i = 0; i < photos; i++)
                  StockPhoto(n: i + 1, status: StockPhotoStatus.done),
              ],
            ),
          );
      expect(isIn(Duration.zero), isTrue);
      expect(isIn(const Duration(minutes: 3)), isTrue);
      expect(isIn(Duration.zero, photos: 2), isFalse);
      // Older, or of an hour when the request could not arrive any more: another paper
      expect(isIn(const Duration(minutes: -1)), isFalse);
      expect(isIn(const Duration(hours: 2)), isFalse);
    });

    test('are sent as a form, read, and shown without asking for them '
        'again', () async {
      photos().readsAtOnce = false;
      expect(desk().step, StockStep.loading);
      await desk().look();
      expect(desk().step, StockStep.none);
      await photographed(pages: 2);
      expect(desk().step, StockStep.reading);
      expect(
        server.requestsTo('/imports', method: 'POST').single.headers,
        contains('Idempotency-Key'),
      );
      photos().finish();
      await desk().read();
      expect(desk().step, StockStep.check);
      expect(desk().current!.lines, hasLength(14));
      expect(await desk().picture(1), hasLength(3));
      expect(server.requestsTo('/photos/1'), isEmpty);
      await restart();
      await desk().look();
      expect(await desk().picture(1), hasLength(3));
      expect(server.requestsTo('/photos/1'), hasLength(1));
    });

    test('a lost answer: the next press is the same request and makes no '
        'second import', () async {
      server.faults.add(
        FakeFault(path: '/imports', method: 'POST', kind: FaultKind.lostAnswer),
      );
      final PaperAttempt paper = PaperAttempt(<Uint8List>[page(1)]);
      ({String key, DateTime at})? sent;
      await expectLater(
        desk().start(paper, onSend: () async => sent = paper.sent),
        throwsA(isA<PartnerException>()),
      );
      expect(paper.sent, isNotNull);
      final int? made = photos().openOf(31, 12);
      expect(made, isNotNull);
      // Android closed the app as well
      await restart();
      expect(
        await desk().start(PaperAttempt(paper.photos, sent: sent)),
        isNull,
      );
      expect(desk().current!.id, made);
      // It was there: nothing is sent twice
      expect(server.requestsTo('/imports', method: 'POST'), hasLength(1));
    });

    test('a lost answer, and the import is thrown away elsewhere: the same '
        'photos go again as another request', () async {
      server.faults.add(
        FakeFault(path: '/imports', method: 'POST', kind: FaultKind.lostAnswer),
      );
      final PaperAttempt paper = PaperAttempt(<Uint8List>[page(1)]);
      await expectLater(desk().start(paper), throwsA(isA<PartnerException>()));
      final int old = photos().openOf(31, 12)!;
      await data.api.discardStockImport(old);
      expect(await desk().start(paper), isNull);
      expect(desk().step, StockStep.reading);
      expect(desk().current!.id, isNot(old));
      await desk().read();
      expect(desk().step, StockStep.check);
      expect(photos().openOf(31, 12), desk().current!.id);
    });

    test('somebody else signs in while the phone asks what is open: the paper '
        'does not go as theirs', () async {
      final Completer<void> gate = Completer<void>();
      server.faults.add(
        FakeFault(path: '/imports/open', kind: FaultKind.slow, gate: gate),
      );
      final Future<StockImport?> first = desk().start(
        PaperAttempt(<Uint8List>[page(1)]),
      );
      await pumpEventQueue();
      await server.signIn(data, staffId: 32);
      gate.complete();
      await first.then<void>((StockImport? _) {}, onError: (Object _) {});
      await settled(server);
      expect(server.requestsTo('/imports', method: 'POST'), isEmpty);
    });

    test('a paper that goes while another one waits for its answer has a key '
        'of its own', () async {
      final Completer<void> gate = Completer<void>();
      server.faults.addAll(<FakeFault>[
        FakeFault(path: '/imports/open', kind: FaultKind.slow, gate: gate),
        FakeFault(
          path: RegExp(r'/imports$'),
          method: 'POST',
          kind: FaultKind.lostAnswer,
        ),
      ]);
      final Future<void> first = expectLater(
        desk().start(PaperAttempt(<Uint8List>[page(1)])),
        throwsA(isA<PartnerException>()),
      );
      await pumpEventQueue();
      gate.complete();
      await first;
      final int? old = photos().openOf(31, 12);
      final PaperAttempt second = PaperAttempt(<Uint8List>[page(2)]);
      expect((await desk().start(second))!.id, old);
      expect(await desk().start(second, anyway: true), isNull);
      expect(desk().current!.id, isNot(old));
    });

    test('a key ends with an answer that says no', () async {
      final PaperAttempt paper = PaperAttempt(<Uint8List>[page(1)]);
      for (final (FaultKind kind, bool unsure) in const <(FaultKind, bool)>[
        (FaultKind.noAnswer, true),
        (FaultKind.status, false),
      ]) {
        server.faults.add(
          FakeFault(
            path: RegExp(r'/imports$'),
            method: 'POST',
            kind: kind,
            status: 422,
          ),
        );
        await expectLater(
          desk().start(paper),
          throwsA(isA<PartnerException>()),
        );
        expect(paper.sent != null, unsure);
      }
    });

    test('an import that is open is asked about before it is thrown '
        'away', () async {
      await photographed();
      final int old = desk().current!.id;
      await restart();
      final StockImport? open = await desk().start(
        PaperAttempt(<Uint8List>[page(200)]),
      );
      expect(open!.id, old);
      await desk().openWith(open);
      expect(desk().step, StockStep.check);
      expect(
        await desk().start(PaperAttempt(<Uint8List>[page(200)]), anyway: true),
        isNull,
      );
      expect(desk().current!.id, isNot(old));
    });

    test('a failed one is taken again, left out, or read again as it '
        'is', () async {
      await photographed(
        papers: <FakePaper>[
          FakeStockPhotos.invoice,
          const FakePaper.failed('unreadable'),
        ],
        pages: 2,
      );
      expect(desk().step, StockStep.failed);
      photos().next.add(const FakePaper.failed('unavailable'));
      await desk().replacePhoto(2, page(99));
      expect(desk().current!.photos[1].unavailable, isTrue);
      await restart();
      await desk().look();
      await desk().readAgain(<int>[2]);
      expect(server.requestsTo('/photos/2', method: 'GET'), hasLength(1));
      expect(desk().step, StockStep.check);
      expect(desk().current!.lines, hasLength(14));
      photos().next.add(const FakePaper.failed('unreadable'));
      await desk().replacePhoto(2, page(98));
      await desk().removePhotos(<int>[2]);
      expect(desk().step, StockStep.check);
      await desk().removePhotos(<int>[1]);
      expect(desk().photoTrouble!.error.reasonCode, 'stock_import_last_photo');
    });

    test('thrown away: here, on another phone, or too late', () async {
      await photographed();
      look();
      expect(await desk().discard(), isTrue);
      expect(desk().step, StockStep.none);
      await photographed();
      photos().throwAway(desk().current!.id);
      await desk().read();
      expect(desk().step, StockStep.gone);
      await photographed();
      final int id = desk().current!.id;
      await desk().apply();
      expect(desk().done, isNotNull);
      await photographed();
      expect(desk().done, isNull);
      expect(desk().current!.id, isNot(id));
    });

    test('of one branch only', () async {
      server.addBranch(id: 13, name: 'Sergeli');
      server.staff[31]!.branchId = null;
      await data.refresh();
      await photographed();
      await desk(13).look();
      expect(desk(13).step, StockStep.none);
      expect(
        server.requestsTo('/open').last.uri.queryParameters['branch_id'],
        '13',
      );
      expect(desk().step, StockStep.check);
    });
  });

  group('the corrections', () {
    test('survive a restart, and belong to this person and this '
        'import', () async {
      await photographed();
      desk().edit(line('Sabzi'), const LineEdit(quantity: Typed('19')));
      await restart();
      await desk().look();
      expect(
        desk().tally.rows
            .firstWhere((StockRow r) => r.target.name == 'Sabzi')
            .quantity,
        '19',
      );
      await photographed();
      expect(desk().edits.isEmpty, isTrue);
      desk().edit(line('Sabzi'), const LineEdit(quantity: Typed('18')));
      await settled(server);
      expect(disk.values['partner.stock_drafts.v1'], isNotNull);
      await data.session.signOut();
      await settled(server);
      expect(disk.values['partner.stock_drafts.v1'], isNull);
      await signIn(staffId: 32);
      await desk().look();
      expect(desk().step, StockStep.none);
      expect(disk.values['partner.stock_drafts.v1'], isNull);
    });

    test('survive a second restart when the work is gone on with from the '
        'question about an open one', () async {
      await photographed();
      look();
      server.faults.add(FakeFault(path: '/apply', kind: FaultKind.noAnswer));
      desk().edit(line('Sabzi'), const LineEdit(quantity: Typed('19')));
      await desk().apply();
      await restart();
      await desk().openWith(
        (await desk().start(PaperAttempt(<Uint8List>[page(200)])))!,
      );
      expect(desk().tally.rows[4].quantity, '19');
      await restart();
      await desk().look();
      expect(desk().tally.rows[4].quantity, '19');
      // The request that got no answer, with its key
      await desk().apply();
      expect(<Object?>{
        for (final RequestOptions r in server.requestsTo('/apply'))
          r.headers['Idempotency-Key'],
      }, hasLength(1));
      expect(receipts(), 1);
    });

    test('of somebody else found on the disk are deleted', () async {
      await photographed();
      desk().edit(line('Sabzi'), const LineEdit(quantity: Typed('19')));
      await settled(server);
      final String draft = disk.values['partner.stock_drafts.v1']!;
      disk.values['partner.stock_drafts.v1'] = draft.replaceFirst(
        '"user":31',
        '"user":99',
      );
      await restart();
      await desk().look();
      expect(desk().edits.isEmpty, isTrue);
      await settled(server);
      expect(disk.values['partner.stock_drafts.v1'], isNull);
    });
  });

  group('into the stock', () {
    test('once; the result waits to be told, and is told once', () async {
      await photographed();
      look();
      final int before = desk().stockVersion;
      await desk().apply();
      expect(receipts(), 1);
      expect(desk().done!.lines, 7);
      expect(desk().done!.total, '3426000.00');
      expect(desk().step, StockStep.none);
      expect(desk().stockVersion, greaterThan(before));
      desk().told();
      expect(desk().done, isNull);
      await settled(server);
      expect(disk.values['partner.stock_drafts.v1'], isNull);
    });

    test('not while something is missing', () async {
      await photographed(papers: <FakePaper>[FakeStockPhotos.marketList]);
      expect(desk().tally.open, 1);
      await desk().apply();
      expect(server.requestsTo('/apply'), isEmpty);
      desk().edit(line("Ko'kat"), const LineEdit(quantity: Typed('3')));
      await desk().apply();
      expect(desk().done!.lines, 5);
    });

    test('a hundred lines at most, of a photo and of a stock-in', () async {
      FakePaper long(int lines) => FakePaper(<Map<String, Object?>>[
        for (int i = 0; i < lines; i++)
          FakeStockPhotos.line('Mahsulot $i', 'Mahsulot $i', '1', '1000'),
      ]);
      await photographed(papers: <FakePaper>[long(104)]);
      expect(desk().current!.lines, hasLength(100));
      expect(desk().current!.linesCut, 4);
      await photographed(papers: <FakePaper>[long(60), long(60)], pages: 2);
      await desk().apply();
      expect(desk().trouble!.kind, StockTroubleKind.tooMany);
      expect(server.requestsTo('/apply'), isEmpty);
      final StockImport all = desk().current!;
      await expectLater(
        data.api.applyStockImport(all.id, applyBody(all, desk().tally), 'k'),
        throwsA(
          isA<PartnerException>().having(
            (PartnerException e) => e.errors.keys,
            'errors',
            <String>['lines'],
          ),
        ),
      );
    });

    test('two presses are one request', () async {
      await photographed();
      await (desk().apply(), desk().apply()).wait;
      expect(server.requestsTo('/apply'), hasLength(1));
      expect(receipts(), 1);
    });

    test('the answer is lost: ours, by what the receipt has', () async {
      await photographed();
      look();
      server.faults.add(FakeFault(path: '/apply', kind: FaultKind.lostAnswer));
      await desk().apply();
      expect(desk().done!.lines, 7);
      expect(desk().trouble, isNull);
      expect(receipts(), 1);
    });

    test('the request never arrives: the same key again', () async {
      await photographed();
      look();
      server.faults.add(FakeFault(path: '/apply', kind: FaultKind.noAnswer));
      await desk().apply();
      expect(desk().trouble!.kind, StockTroubleKind.lost);
      expect(desk().step, StockStep.check);
      await desk().apply();
      final List<String> keys = <String>[
        for (final RequestOptions r in server.requestsTo('/apply'))
          '${r.headers['Idempotency-Key']}',
      ];
      expect(keys, hasLength(2));
      expect(keys.toSet(), hasLength(1));
      expect(desk().done, isNotNull);
      expect(receipts(), 1);
    });

    test('another list has another key', () async {
      await photographed();
      look();
      server.faults.add(
        FakeFault(path: '/apply', kind: FaultKind.status, status: 502),
      );
      await desk().apply();
      expect(desk().trouble!.kind, StockTroubleKind.broken);
      desk().edit(line('Sabzi'), const LineEdit(quantity: Typed('19')));
      await desk().apply();
      expect(<Object?>{
        for (final RequestOptions r in server.requestsTo('/apply'))
          r.headers['Idempotency-Key'],
      }, hasLength(2));
      expect(receipts(), 1);
    });

    test('the answer is lost and the app closed: the stock-in is told when it '
        'is opened again, and the paper makes one receipt', () async {
      await photographed();
      final void Function() over = desk().watch(page: true);
      final Completer<void> gate = Completer<void>();
      server.faults.add(
        FakeFault(path: '/apply', kind: FaultKind.stale, gate: gate),
      );
      unawaited(desk().apply());
      await settled(server);
      expect(receipts(), 1);
      over();
      await restart();
      gate.complete();
      await desk().look();
      expect(desk().done!.lines, 7);
      expect(desk().step, StockStep.none);
      expect(receipts(), 1);
    });

    test('corrected after the request had left: not called ours', () async {
      await photographed();
      look();
      server.faults.add(FakeFault(path: '/apply', kind: FaultKind.lostAnswer));
      // Nor is there an answer to what became of it
      server.override = (RequestOptions o) =>
          server.requestsTo('/apply').isNotEmpty && o.method == 'GET'
          ? const FakeResponse(503, null)
          : null;
      await desk().apply();
      expect(desk().trouble!.kind, StockTroubleKind.lost);
      expect(desk().step, StockStep.check);
      desk().edit(line('Sabzi'), const LineEdit(quantity: Typed('19')));
      server.override = null;
      await desk().apply();
      expect((desk().step, desk().differs), (StockStep.closed, true));
      expect(receipts(), 1);
    });

    test('a colleague was quicker: said, and no second receipt', () async {
      server.staff[32]!.permissions = server.staff[31]!.permissions;
      await photographed();
      look();
      final int id = desk().current!.id;
      final PartnerData other = server.data();
      addTearDown(other.dispose);
      await server.signIn(other, staffId: 32);
      final StockImport theirs = await other.api.stockImport(id);
      await other.api.applyStockImport(
        id,
        applyBody(theirs, StockTally(theirs.lines, StockEdits.none)),
        'k',
      );
      await desk().apply();
      expect(desk().step, StockStep.closed);
      expect(desk().differs, isFalse);
      expect(desk().done, isNull);
      expect(receipts(), 1);
    });

    test('a colleague was quicker with other numbers while our answer was '
        'lost: it differs', () async {
      await photographed();
      look();
      server.faults.add(FakeFault(path: '/apply', kind: FaultKind.noAnswer));
      await desk().apply();
      final int id = desk().current!.id;
      final PartnerData other = server.data();
      addTearDown(other.dispose);
      await server.signIn(other, staffId: 32);
      final StockImport theirs = await other.api.stockImport(id);
      await other.api.applyStockImport(
        id,
        applyBody(
          theirs,
          StockTally(
            theirs.lines,
            StockEdits.none.withEdit(
              theirs.lines.first,
              const LineEdit(quantity: Typed('14')),
            ),
          ),
        ),
        'k',
      );
      await desk().apply();
      expect((desk().step, desk().differs), (StockStep.closed, true));
      expect(receipts(), 1);
    });

    /// It went in with what the paper says, the answer was lost, and then a line was corrected.
    Future<void> correctedTooLate() async {
      await photographed();
      final void Function() over = desk().watch(page: true);
      server.faults.add(FakeFault(path: '/apply', kind: FaultKind.lostAnswer));
      server.override = (RequestOptions o) =>
          server.requestsTo('/apply').isNotEmpty && o.method == 'GET'
          ? const FakeResponse(503, null)
          : null;
      await desk().apply();
      desk().edit(line('Sabzi'), const LineEdit(quantity: Typed('19')));
      over();
      server.override = null;
    }

    for (final bool closed in const <bool>[true, false]) {
      test('other numbers than ours are in the stock, and nobody was told: '
          'kept until somebody was (the app closed: $closed)', () async {
        await correctedTooLate();
        if (closed) await restart();
        await desk().look();
        expect(desk().news, StockNews.differs);
        final String number = desk().newsPaper.number!;
        expect(desk().step, StockStep.none);
        // Android closes the app before anybody has looked; another paper does not wipe it out either
        await restart();
        await desk().look();
        expect(desk().news, StockNews.differs);
        await photographed();
        await restart();
        await desk().look();
        expect(desk().news, StockNews.differs);
        expect(desk().newsPaper.number, number);
        expect(await desk().discard(), isTrue);
        desk().newsRead();
        await restart();
        await desk().look();
        expect(desk().news, isNull);
        expect(disk.values['partner.stock_drafts.v1'], isNull);
      });
    }

    test('other numbers, said on the page of the import: not said '
        'again', () async {
      await correctedTooLate();
      final void Function() over = desk().watch(page: true);
      await desk().read();
      expect((desk().step, desk().differs), (StockStep.closed, true));
      over();
      expect(desk().news, isNull);
      expect(desk().step, StockStep.none);
    });

    test('the page is left while it is being found out', () async {
      await correctedTooLate();
      final void Function() over = desk().watch(page: true);
      final Completer<void> gate = Completer<void>();
      server.faults.add(
        FakeFault(path: '/receipts/', kind: FaultKind.stale, gate: gate),
      );
      final Future<void> read = desk().read();
      await settled(server);
      expect(desk().settling, isTrue);
      over();
      gate.complete();
      await read;
      expect(desk().news, StockNews.differs);
      expect(desk().step, StockStep.none);
      expect(desk().differs, isFalse);
    });

    test('the answer is lost and the receipt cannot be read: it is in the '
        'stock, and that is said', () async {
      await photographed();
      look();
      server.faults
        ..add(FakeFault(path: '/apply', kind: FaultKind.lostAnswer))
        ..add(FakeFault(path: '/receipts/', kind: FaultKind.noAnswer));
      await desk().apply();
      expect((desk().step, desk().done), (StockStep.none, null));
      expect(desk().news, StockNews.unread);
      expect(receipts(), 1);
    });

    test('what was kept of the request is damaged: as if there were '
        'none', () async {
      await photographed();
      server.faults.add(FakeFault(path: '/apply', kind: FaultKind.noAnswer));
      await desk().apply();
      await settled(server);
      final Map<String, Object?> kept = jsonDecode(
        disk.values['partner.stock_drafts.v1']!,
      ) as Map<String, Object?>;
      (((kept['branches']! as Map<String, Object?>)['12']!
                  as Map<String, Object?>)['sent']!
              as Map<String, Object?>)['body'] =
          '{"lines": [';
      await data.dispose();
      disk.values['partner.stock_drafts.v1'] = jsonEncode(kept);
      final int id = photos().openOf(31, 12)!;
      final PartnerData other = server.data();
      addTearDown(other.dispose);
      await server.signIn(other, staffId: 32);
      final StockImport theirs = await other.api.stockImport(id);
      await other.api.applyStockImport(
        id,
        applyBody(theirs, StockTally(theirs.lines, StockEdits.none)),
        'k',
      );
      data = server.data(store: disk);
      await data.start();
      await data.refresh();
      await desk().look();
      expect(desk().step, StockStep.none);
      expect(desk().news, isNull);
    });

    test('a paper that is in the stock already: told from the start, or by the '
        'refusal, and the next press goes through', () async {
      await photographed();
      look();
      // A colleague enters the same paper meanwhile
      photos().addReceipt(
        <(FakeIngredient, String, String?)>[
          (photos().ingredients.values.first, '1', '5'),
        ],
        by: 'Nodira',
        number: '418',
      );
      await desk().apply();
      expect(desk().trouble!.kind, StockTroubleKind.samePaper);
      expect(desk().trouble!.same!.createdBy, 'Nodira');
      await desk().apply();
      expect(desk().done, isNotNull);
      expect(receipts(), 2);

      await photographed();
      expect(desk().current!.sameAs!.createdBy, 'Ali');
      await desk().apply();
      expect(receipts(), 3);
    });

    test('a price far from the usual one: shown, and the next press goes '
        'through', () async {
      await photographed();
      look();
      desk().edit(
        line("Go'sht (mol, suyaksiz)"),
        const LineEdit(amount: Typed('15300000')),
      );
      await desk().apply();
      expect(desk().trouble!.kind, StockTroubleKind.jump);
      final StockRow row = desk().tally.rows.first;
      expect(row.jump!.now, '1020000.0000');
      expect(desk().takeFirst(), row.line.key);
      expect(desk().takeFirst(), isNull);
      await desk().apply();
      expect(desk().done, isNotNull);
    });

    test('a photo that was read again meanwhile: the new list is shown '
        'first', () async {
      await photographed();
      look();
      photos().retake(desk().current!.id, 1, FakeStockPhotos.marketList);
      await desk().apply();
      expect(server.requestsTo('/apply'), isEmpty);
      expect(desk().trouble!.kind, StockTroubleKind.changed);
      expect(desk().current!.lines, hasLength(5));
    });

    test('what the server refuses stands at its line until it is '
        'corrected', () async {
      await photographed();
      look();
      server.override = (RequestOptions o) => o.uri.path.endsWith('/apply')
          ? const FakeResponse(422, <String, Object?>{
              'success': false,
              'message': 'Xato',
              'errors': <String, Object?>{
                'lines.1.amount': <String>['Summa xato'],
                'lines': <String>['Umumiy xato'],
              },
              'data': <String, Object?>{'reason': 'validation'},
            })
          : null;
      await desk().apply();
      final StockRow row = desk().tally.rows[1];
      expect(desk().byLine[row.line.key], <String, String>{
        'amount': 'Summa xato',
      });
      expect(desk().trouble!.rest, <String>['Umumiy xato']);
      desk().edit(row.line, const LineEdit(amount: Typed('1')));
      expect(desk().byLine, isEmpty);
    });

    test('another quantity than the row showed: said with its name', () async {
      await photographed();
      look();
      server.override = (RequestOptions o) => o.uri.path.endsWith('/apply')
          ? const FakeResponse(422, <String, Object?>{
              'success': false,
              'message': '',
              'errors': <String, Object?>{
                'lines.4.quantity': <String>[
                  'Miqdor ekrandagidan boshqacha chiqdi. Sahifani yangilang.',
                ],
              },
              'data': <String, Object?>{'reason': 'validation'},
            })
          : null;
      await desk().apply();
      expect(desk().trouble!.kind, StockTroubleKind.otherQuantity);
      expect(desk().trouble!.name, 'Sabzi');
    });
  });

  group('the ingredients of the store', () {
    Future<Iterable<String>> names() async =>
        (await desk().ingredients()).map((StockTarget i) => i.name);

    test('are read once for a list, and again for the next one and after a '
        'while', () async {
      await photographed();
      look();
      expect(await names(), isNot(contains('Tomat pastasi')));
      final int before = server.requestsTo('/balances').length;
      await names();
      expect(server.requestsTo('/balances'), hasLength(before));
      await desk().apply();
      await photographed();
      expect(await names(), contains('Tomat pastasi'));
      // Made in the panel
      photos().addIngredient('Shakar', 'kg');
      expect(await names(), isNot(contains('Shakar')));
      server.advance(const Duration(minutes: 5));
      expect(await names(), contains('Shakar'));
      // No answer is no empty store room
      server.advance(const Duration(minutes: 5));
      server.faults.add(FakeFault(path: '/balances', kind: FaultKind.noAnswer));
      expect(await names(), contains('Shakar'));
    });

    test('one is kept in another unit now: the row has the new number, and the '
        'next press goes through', () async {
      final FakeIngredient eggs = photos().addIngredient('Tuxum', 'piece');
      await photographed();
      look();
      final StockLine carrots = line('Sabzi');
      desk().edit(
        carrots,
        LineEdit(
          target: (await desk().ingredients()).firstWhere(
            (StockTarget i) => i.id == eggs.id,
          ),
          unit: StockUnit.kg,
          quantity: const Typed('20'),
          each: const Typed('500'),
        ),
      );
      expect(desk().tally.rows[4].stock, '40');
      eggs.unit = 'kg';
      await desk().apply();
      expect(desk().trouble!.kind, StockTroubleKind.otherQuantity);
      expect(desk().tally.rows[4].stock, '20');
      await desk().apply();
      expect(desk().done, isNotNull);
    });
  });

  test('of two answers on their way the newer one counts', () async {
    photos().readsAtOnce = false;
    await photographed();
    look();
    final Completer<void> gate = Completer<void>();
    server.faults.add(
      FakeFault(path: '/imports/', kind: FaultKind.stale, gate: gate),
    );
    final Future<void> older = desk().read();
    await settled(server);
    photos().finish();
    await desk().read();
    expect(desk().step, StockStep.check);
    gate.complete();
    await older;
    expect(desk().step, StockStep.check);
  });

  group('asked again and again without success', () {
    int asked() => server.requestsTo('/imports', method: 'GET').length;

    /// Photos are being read and somebody looks at them, on a phone whose timers go.
    void reading(
      void Function(PartnerData timed, FakeAsync time, int before) then,
    ) => FakeAsync().run((FakeAsync time) {
      final PartnerData timed = server.data(timers: true);
      unawaited(server.signIn(timed));
      time.elapse(const Duration(seconds: 1));
      final StockDesk one = timed.stockPhotos.desk(12);
      photos().readsAtOnce = false;
      unawaited(one.start(PaperAttempt(<Uint8List>[page(1)]), anyway: true));
      time.elapse(const Duration(seconds: 1));
      final void Function() over = one.watch(page: true);
      then(timed, time, asked());
      over();
      unawaited(timed.dispose());
      time.elapse(const Duration(seconds: 1));
    });

    for (final (String name, FakeFault fault) in <(String, FakeFault)>[
      (
        'no connection',
        FakeFault(path: '/imports', kind: FaultKind.noAnswer, times: -1),
      ),
      (
        '503',
        FakeFault(
          path: '/imports',
          kind: FaultKind.status,
          status: 503,
          times: -1,
        ),
      ),
    ]) {
      test('$name: less and less often, and as before after an answer', () {
        reading((PartnerData timed, FakeAsync time, int before) {
          server.faults.add(fault);
          // After 2.5, 5, 10, 20 and then every 30 seconds
          time.elapse(const Duration(minutes: 1));
          expect(asked() - before, 4);
          time.elapse(const Duration(minutes: 2));
          expect(asked() - before, 8);
          server.faults.clear();
          time.elapse(const Duration(seconds: 30));
          final int now = asked();
          time.elapse(const Duration(seconds: 10));
          expect(asked() - now, 4);
        });
      });
    }

    test('a limit: when the server says', () {
      reading((PartnerData timed, FakeAsync time, int before) {
        server.faults.add(
          FakeFault(
            path: '/imports',
            kind: FaultKind.status,
            status: 429,
            times: -1,
            headers: const <String, String>{'Retry-After': '45'},
          ),
        );
        time.elapse(const Duration(minutes: 1));
        expect(asked() - before, 2);
      });
    });

    test('switched off: no more until it is on again', () {
      reading((PartnerData timed, FakeAsync time, int before) {
        server.stores[7]!.stockPhoto = false;
        time.elapse(const Duration(minutes: 1));
        expect(asked() - before, 1);
        server.stores[7]!.stockPhoto = true;
        unawaited(timed.refresh());
        time.elapse(const Duration(seconds: 6));
        expect(asked() - before, 3);
      });
    });

    test('the right is taken away: no more, and what the person may is read '
        'again once', () {
      int bootstraps() => server.requestsTo('/bootstrap').length;
      reading((PartnerData timed, FakeAsync time, int before) {
        final int known = bootstraps();
        server.staff[31]!.permissions.remove('stock.manage');
        time.elapse(const Duration(seconds: 30));
        expect(asked() - before, 1);
        expect(bootstraps() - known, 1);
        expect(timed.stockPhotos.on, isFalse);
      });
    });
  });

  test('is asked about every few seconds while photos are read, somebody looks '
      'and the app is on the screen', () {
    FakeAsync().run((FakeAsync time) {
      final PartnerData timed = server.data(timers: true);
      unawaited(server.signIn(timed));
      time.elapse(const Duration(seconds: 1));
      final StockDesk one = timed.stockPhotos.desk(12);
      photos().readsAtOnce = false;
      unawaited(one.start(PaperAttempt(<Uint8List>[page(1)]), anyway: true));
      time.elapse(const Duration(seconds: 1));
      int asked() => server.requestsTo('/imports', method: 'GET').length;
      int before = asked();
      time.elapse(const Duration(seconds: 30));
      expect(asked(), before);

      final void Function() over = one.watch(page: true);
      time.elapse(const Duration(seconds: 10));
      expect(asked(), before + 4);
      timed.setForeground(false);
      before = asked();
      time.elapse(const Duration(minutes: 5));
      expect(asked(), before);
      timed.setForeground(true);
      photos().finish();
      time.elapse(const Duration(seconds: 3));
      expect(one.step, StockStep.check);
      before = asked();
      time.elapse(const Duration(seconds: 30));
      expect(asked(), before);
      over();
      unawaited(timed.dispose());
      time.elapse(const Duration(seconds: 1));
    });
  });

  test('somebody without the right to costs gets no price, and applies as '
      'well', () async {
    server.staff[31]!.permissions = <String>{
      ...FakePartnerServer.managerPermissions,
      'stock.manage',
    };
    await photographed();
    look();
    expect(desk().current!.seesMoney, isFalse);
    expect(
      desk().current!.lines.map((StockLine l) => l.lastPrice).nonNulls,
      isEmpty,
    );
    // How much the sack holds is guessed from the price, which is not theirs to know
    desk().edit(line('Un (oliy nav)'), const LineEdit(each: Typed('50')));
    server.faults.add(FakeFault(path: '/apply', kind: FaultKind.lostAnswer));
    await desk().apply();
    expect(desk().done!.lines, 7);
    final ReceiptPage page = await data.stockPhotos.receipts(12);
    expect(page.receipts.single.total, isNull);
    expect(page.receipts.single.lines.first.hasAmount, isFalse);
  });

  test('the receipts come in pages, the newest first', () async {
    final FakeIngredient i = photos().ingredients.values.first;
    for (int n = 0; n < 25; n++) {
      photos().addReceipt(<(FakeIngredient, String, String?)>[
        (i, '${n + 1}', '1000'),
      ]);
    }
    final ReceiptPage first = await data.stockPhotos.receipts(12);
    expect(first.receipts, hasLength(20));
    expect(first.receipts.first.lines.single.quantity, '25.000000');
    final ReceiptPage rest = await data.stockPhotos.receipts(
      12,
      cursor: first.nextCursor,
    );
    expect(rest.receipts, hasLength(5));
    expect(rest.nextCursor, isNull);
  });
}
