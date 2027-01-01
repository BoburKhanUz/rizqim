import 'dart:async';
import 'dart:convert';
import 'dart:typed_data';

import '../api/partner_api.dart';
import '../api/partner_exception.dart';
import '../models/json.dart';
import '../models/stock_import.dart';
import '../repository/stock_photo_repository.dart';
import 'stock_check.dart';

/// Where the work on a paper stands.
enum StockStep {
  /// The server was not asked yet, or did not answer ([StockDesk.problem]).
  loading,

  /// Nothing is open: photos can be taken.
  none,
  reading,

  /// A photo gave nothing.
  failed,
  check,

  /// It is in the stock already, and not by this phone ([StockDesk.differs]: it was asked to, with other numbers).
  closed,

  /// Somebody threw it away, or started a new one.
  gone,
}

enum StockTroubleKind {
  /// No answer came: the same request may be sent again.
  lost,

  /// The server failed: the same.
  broken,

  /// Prices far from the usual: seen now, the next press sends them.
  jump,

  /// This paper is in the stock by another receipt ([StockTrouble.same]): the next press sends it all the same.
  samePaper,

  /// The photos were read again meanwhile.
  changed,

  /// What the store room knows of [StockTrouble.name] changed.
  otherQuantity,
  tooMany,

  /// Another refusal: [StockTrouble.error].
  refused,
}

/// What became of a press that got no answer, while nobody has been told.
enum StockNews {
  /// It is in the stock with other numbers than those of the phone.
  differs,

  /// It is in the stock; with which numbers was not to be read.
  unread,
}

/// Why the last press took nothing into the stock.
class StockTrouble {
  const StockTrouble(
    this.kind, {
    this.error,
    this.rest = const <String>[],
    this.same,
    this.name = '',
  });

  final StockTroubleKind kind;
  final PartnerException? error;

  /// Messages of the server that belong to no line.
  final List<String> rest;
  final SameReceipt? same;
  final String name;
}

/// The server's word at a line whose quantity came to something else than the row showed (it has no code of its own).
const String _otherQuantity =
    'Miqdor ekrandagidan boshqacha chiqdi. Sahifani yangilang.';

/// The photos of one paper, sent to be read. While nobody knows whether they arrived they go again with the same key:
/// the server then opens what it has under it, and does not compare the photos. Other photos are another attempt.
class PaperAttempt {
  PaperAttempt(this.photos, {this._sent});

  final List<Uint8List> photos;
  ({String key, DateTime at})? _sent;

  /// `null`: the server surely has nothing of them.
  ({String key, DateTime at})? get sent => _sent;

  /// Whether [open] is what these very photos became: the person has one open import in a branch, and this one came while
  /// the request could still arrive. The server's clock has whole seconds.
  bool isIn(StockImport open) {
    final DateTime? made = open.createdAt;
    return _sent != null &&
        made != null &&
        !made.isBefore(_sent!.at.subtract(const Duration(seconds: 2))) &&
        !made.isAfter(_sent!.at.add(const Duration(minutes: 15))) &&
        open.photos.length == photos.length;
  }
}

/// The photos of one branch on their way into its stock: what is open, the corrections, and taking it in once, whatever
/// gets lost on the way. The step follows from what the server says, so another phone, an hour later or a restart go on
/// where the work is. The panel's `PhotoFlow.tsx` and `useApply.ts` in Dart.
class StockDesk {
  StockDesk(this._repo, this._api, this.branchId);

  final StockPhotoRepository _repo;
  final PartnerApi _api;
  final int branchId;

  static const Duration pollEvery = Duration(milliseconds: 2500);

  /// The longest wait after failures, unless the server asks for a longer one.
  static const Duration pollAtMost = Duration(seconds: 30);

  /// Ingredients are made and changed in the panel meanwhile.
  static const Duration ingredientsKept = Duration(minutes: 3);

  /// How many photos one import may have.
  static const int photosMax = 4;

  final StreamController<void> _changes = StreamController<void>.broadcast();
  Stream<void> get changes => _changes.stream;

  StockImport? _current;
  StockImport? get current => _current;
  bool _asked = false;
  bool _gone = false;
  bool _disposed = false;

  /// Why the last reading of it failed; `null`: it did not.
  PartnerException? problem;

  /// It is in the stock, but with other numbers than ours.
  bool differs = false;

  /// Applied, and whether by us is being found out.
  bool settling = false;

  /// What our import made, until somebody was told ([told]).
  StockResult? done;

  /// Kept on the phone until somebody has read it ([newsRead]).
  StockNews? news;

  /// The paper [news] is about.
  StockPaper newsPaper = const StockPaper();

  /// Goes up whenever the stock may have changed.
  int stockVersion = 0;

  StockEdits _edits = StockEdits.none;
  StockEdits get edits => _edits;
  StockTally? _tally;
  StockTally get tally =>
      _tally ??= StockTally(_current?.lines ?? const <StockLine>[], _edits);

  bool sending = false;
  StockTrouble? trouble;

  /// What the server refused, by line and field; one that is being corrected is no longer refused.
  Map<String, Map<String, String>> byLine =
      const <String, Map<String, String>>{};

  /// The line a refusal is about first: gone to once ([takeFirst]).
  String? _first;

  /// Something is being done with the photos.
  bool busy = false;

  /// What was refused of a photo (0: of none of them).
  ({int n, PartnerException error})? photoTrouble;
  bool _leaving = false;

  /// The questions so far, and the one whose answer or the action that came last: what was asked before it is old news.
  int _asks = 0;
  int _last = 0;

  /// The request whose answer never came, `null`: every one was answered. Kept on the phone before it is sent: Android
  /// may close the app before the answer.
  ({String body, String key})? _sent;

  /// The list as it stood on the screen last; `null` after a restart.
  Json? _list;

  /// It was corrected after [_sent] had left.
  bool _touched = false;
  SameReceipt? _told;

  final StockPictures _pictures = <int, Uint8List>{};
  bool _replaced = false;
  Future<List<StockTarget>>? _ingredients;
  DateTime? _ingredientsAt;
  List<StockTarget> _known = const <StockTarget>[];

  StockStep get step {
    final StockImport? c = _current;
    if (_gone) return StockStep.gone;
    if (c == null) return _asked ? StockStep.none : StockStep.loading;
    if (c.isClosed) return StockStep.closed;
    if (c.status == StockImportStatus.reading) return StockStep.reading;
    return c.status == StockImportStatus.failed ||
            c.photos.any((StockPhoto p) => p.isFailed)
        ? StockStep.failed
        : StockStep.check;
  }

  // --- looking at it ------------------------------------------------------------------------------------------------

  Timer? _timer;
  Duration _wait = pollEvery;
  bool _refusedToSay = false;
  int _watchers = 0;
  int _pages = 0;

  /// Somebody looks at it; [page]: at the import itself, not at the line that leads to it. The result ends it.
  void Function() watch({bool page = false}) {
    _watchers++;
    if (page) _pages++;
    arm();
    bool over = false;
    return () {
      if (over) return;
      over = true;
      _watchers--;
      if (page) {
        _pages--;
        // The page has said it
        if (differs && !_isBusy) newsRead();
      }
      if (_pages == 0) _leave();
      arm();
    };
  }

  /// Asked again every few seconds while photos are read, somebody looks and the app is on the screen; after failures
  /// less and less often, after a refusal not before somebody comes back or may again ([anew]).
  void arm({bool anew = false}) {
    if (anew) {
      _wait = pollEvery;
      _refusedToSay = false;
    }
    _timer?.cancel();
    _timer = null;
    if (_disposed ||
        !_repo.timers ||
        !_repo.isForeground ||
        !_repo.on ||
        _refusedToSay ||
        _watchers == 0 ||
        _isBusy ||
        _current?.status != StockImportStatus.reading) {
      return;
    }
    _timer = Timer(_wait, () => unawaited(read()));
  }

  bool get _isBusy => sending || busy || _leaving || settling;

  Future<void>? _looking;

  /// What is open in the branch, and what became of what was. Never throws: [problem].
  Future<void> look() => _pages > 0 && _current != null
      ? read()
      : _looking ??= _ask(_look).whenComplete(() => _looking = null);

  /// The import on the screen, asked again. Never throws: [problem].
  Future<void> read() => _current == null ? look() : _ask(_read);

  Future<void> _ask(Future<void> Function(int ask) question) async {
    if (_isBusy || _disposed) return;
    final int ask = ++_asks;
    try {
      await question(ask);
      if (_old(ask)) return;
      problem = null;
      _asked = true;
      _wait = pollEvery;
      _refusedToSay = false;
      if (_pages == 0) _leave();
    } on PartnerException catch (e) {
      if (_old(ask)) return;
      _wait = e.retryAfter ?? (_wait * 2 > pollAtMost ? pollAtMost : _wait * 2);
      if (_wait < pollEvery) _wait = pollEvery;
      _refusedToSay = e.isForbidden;
      _repo.heard(e);
      problem = e;
    }
    _tell();
  }

  bool _old(int ask) => _disposed || ask < _last;

  /// Whatever was asked before this is old.
  void _act() => _last = ++_asks;

  Future<void> _look(int ask) async {
    // Waits to be told
    if (_current?.isClosed ?? false) return;
    final Json? draft = _current == null ? await _repo.draft(branchId) : null;
    if (_old(ask)) return;
    _restoreNews(draft);
    final StockImport? open = await _api.openStockImport(branchId);
    if (_old(ask)) return;
    final int? mine = _current?.id ?? intOf(draft?['import']);
    if (mine != null && open?.id != mine) {
      final StockImport? was = await _one(mine);
      if (_old(ask)) return;
      _last = ask;
      if (was?.status == StockImportStatus.applied) {
        if (_current == null) _restore(draft);
        return _take(was!);
      }
      _forget();
    }
    _last = ask;
    _gone = false;
    if (open == null) {
      _current = null;
    } else {
      if (_current == null) _restore(draft, of: open.id);
      await _take(open);
    }
  }

  Future<void> _read(int ask) async {
    final StockImport? now = await _one(_current!.id);
    if (_old(ask)) return;
    _last = ask;
    if (now == null || now.status == StockImportStatus.discarded) {
      // Nobody is told of it who only sees the line that leads there
      _forget(gone: _pages > 0);
    } else {
      await _take(now);
    }
  }

  Future<StockImport?> _one(int id) async {
    try {
      return await _api.stockImport(id);
    } on PartnerException catch (e) {
      if (e.statusCode == 404) return null;
      rethrow;
    }
  }

  Future<void> _take(StockImport next) async {
    final StockImport? before = _current;
    if (next.branchId != branchId) {
      throw const PartnerException(failure: ApiFailure.unexpected);
    }
    final bool same = before?.id == next.id;
    if (same && before!.status == StockImportStatus.ready) {
      _list = applyBody(before, tally);
      if (next.status == StockImportStatus.ready &&
          next.asRead != before.asRead) {
        _pictures.clear();
        trouble = const StockTrouble(StockTroubleKind.changed);
      }
    }
    if (next.status != StockImportStatus.reading) {
      _replaced = false;
    } else if (same && before!.status != next.status && !_replaced) {
      // Taken again on another phone
      _pictures.clear();
    }
    _current = next;
    _tally = null;
    if (next.status == StockImportStatus.applied) await _settle(next);
  }

  /// It is in the stock. By our request, if one got no answer and the receipt is what it asked for.
  Future<void> _settle(StockImport applied) async {
    stockVersion++;
    final StockResult? result = applied.result;
    if (_sent == null) return;
    void tell(StockNews what) {
      news = what;
      newsPaper = applied.paper;
    }

    final Json? list =
        _list ?? (_touched ? null : jsonOf(jsonDecode(_sent!.body)));
    settling = true;
    _tell();
    try {
      final bool ours =
          result != null &&
          list != null &&
          isKept(list, (await _api.stockReceipt(result.receiptUuid)).lines);
      if (_disposed) return;
      if (ours) return _finish(result);
      _sent = null;
      differs = true;
      tell(StockNews.differs);
      unawaited(_keep());
    } on PartnerException {
      // Not to be found out: nothing is called done, the receipts show what there is
      if (_disposed) return;
      tell(StockNews.unread);
      _finish(null);
    } finally {
      settling = false;
    }
  }

  void _finish(StockResult? result) {
    done = result;
    stockVersion++;
    _ingredients = null;
    _forget();
  }

  /// The green line was seen.
  void told() {
    if (done == null) return;
    done = null;
    _tell();
  }

  void newsRead() {
    if (news == null) return;
    news = null;
    unawaited(_keep());
    _tell();
  }

  /// What is over is said on the page of the import only, [news] in the section.
  void _leave() {
    if (!_gone && !(_current?.isClosed ?? false) || _isBusy || _disposed) {
      return;
    }
    _act();
    _forget();
    _tell();
  }

  void _forget({bool gone = false}) {
    _current = null;
    _gone = gone;
    _edits = StockEdits.none;
    _tally = null;
    _list = null;
    _sent = null;
    _told = null;
    _touched = false;
    _replaced = false;
    differs = false;
    trouble = null;
    photoTrouble = null;
    byLine = const <String, Map<String, String>>{};
    _first = null;
    _pictures.clear();
    unawaited(_keep());
  }

  // --- what the phone keeps -----------------------------------------------------------------------------------------

  void _restore(Json? draft, {int? of}) {
    if (draft == null || of != null && intOf(draft['import']) != of) return;
    _edits = StockEdits.fromJson(draft['edits']);
    final Json? sent = jsonOf(draft['sent']);
    final String? body = stringOf(sent?['body']);
    final String? key = stringOf(sent?['key']);
    _touched = boolOf(sent?['touched']);
    if (body == null || key == null) return;
    try {
      jsonDecode(body);
      _sent = (body: body, key: key);
    } on FormatException {
      // Damaged: nobody knows what was sent
    }
  }

  void _restoreNews(Json? draft) {
    if (news != null) return;
    news = StockNews.values.asNameMap()[draft?['news']];
    newsPaper = StockPaper.fromJson(jsonOf(draft?['news_paper']));
  }

  Future<void> _keep() {
    final StockImport? c = _current;
    final Json draft = <String, Object?>{
      if (news != null) ...<String, Object?>{
        'news': news!.name,
        'news_paper': <String, Object?>{
          'number': newsPaper.number,
          'date': newsPaper.date,
          'supplier': newsPaper.supplier,
        },
      },
      if (c != null && (!c.isClosed || _sent != null)) ...<String, Object?>{
        'import': c.id,
        'edits': _edits.toJson(),
        if (_sent != null)
          'sent': <String, Object?>{
            'body': _sent!.body,
            'key': _sent!.key,
            'touched': _touched,
          },
      },
    };
    return _repo.keepDraft(branchId, draft.isEmpty ? null : draft);
  }

  // --- the photos ---------------------------------------------------------------------------------------------------

  /// Starts the reading, or goes on with it when the photos had arrived. Completes with another import that is open and
  /// would be thrown away by this: it is asked first, unless [anyway]. [onSend] is called before anything leaves, with
  /// [PaperAttempt.sent] set. Throws `PartnerException`.
  Future<StockImport?> start(
    PaperAttempt paper, {
    bool anyway = false,
    Future<void> Function()? onSend,
  }) async {
    bool posting = false;
    try {
      StockImport? mine;
      if (!anyway) {
        mine = await _api.openStockImport(branchId);
        if (mine != null && !paper.isIn(mine)) return mine;
      }
      if (mine == null) {
        final bool again = paper._sent != null;
        final String key = (paper._sent ??= (
          key: _repo.newKey(),
          at: _repo.now(),
        )).key;
        await onSend?.call();
        // Somebody else is signed in by now
        if (_disposed) return null;
        posting = true;
        mine = await _api.startStockImport(branchId, paper.photos, key);
        posting = false;
        // To a repeated key the server says what it said then
        if (again) mine = await _one(mine.id);
        if (mine == null || mine.status == StockImportStatus.discarded) {
          // Thrown away meanwhile, the photos were not: another request
          paper._sent = null;
          return await start(paper, anyway: anyway, onSend: onSend);
        }
      }
      await openWith(mine);
      _pictures.addAll(<int, Uint8List>{
        for (final (int i, Uint8List p) in paper.photos.indexed) i + 1: p,
      });
      return null;
    } on PartnerException catch (e) {
      // An answer that says no is an end: the next press is a new request
      if (posting && !e.leavesUnsure) paper._sent = null;
      _repo.heard(e);
      rethrow;
    }
  }

  /// Goes on with this one.
  Future<void> openWith(StockImport open) async {
    _act();
    if (_current?.id != open.id) {
      final Json? draft = await _repo.draft(branchId);
      _restoreNews(draft);
      _ingredients = null;
      _forget();
      _restore(draft, of: open.id);
    }
    done = null;
    _asked = true;
    await _take(open);
    // What was kept of it is kept on
    unawaited(_keep());
    _tell();
  }

  /// The photo itself: our own without asking the server.
  Future<Uint8List> picture(int n) async {
    final Uint8List? kept = _pictures[n];
    if (kept != null) return kept;
    final int id = _current!.id;
    final Uint8List bytes = await _api.stockPhoto(id, n);
    if (_current?.id == id) _pictures[n] = bytes;
    return bytes;
  }

  Uint8List? pictureHere(int n) => _pictures[n];

  /// Takes photo [n] again.
  Future<void> replacePhoto(int n, Uint8List photo) =>
      _work(<int>[n], (int id, int n) async {
        _replaced = true;
        await _api.replaceStockPhoto(id, n, photo);
        _pictures[n] = photo;
      });

  /// The reading did not work, the photos may be fine: the same ones are sent again.
  Future<void> readAgain(List<int> numbers) =>
      _work(numbers, (int id, int n) async {
        final Uint8List photo = await picture(n);
        _replaced = true;
        await _api.replaceStockPhoto(id, n, photo);
      });

  Future<void> removePhotos(List<int> numbers) =>
      _work(numbers, (int id, int n) => _api.removeStockPhoto(id, n));

  Future<void> _work(
    List<int> numbers,
    Future<void> Function(int id, int n) one,
  ) async {
    final int? id = _current?.id;
    if (_isBusy || id == null) return;
    _act();
    busy = true;
    photoTrouble = null;
    _tell();
    for (final int n in numbers) {
      try {
        await one(id, n);
      } on PartnerException catch (e) {
        _repo.heard(e);
        photoTrouble = (n: n, error: e);
        break;
      }
    }
    busy = false;
    // Also after a refusal: somebody else may have been quicker
    await read();
  }

  /// Throws the import away; `false`: it is in the stock already, and the step says so. Throws `PartnerException`.
  Future<bool> discard() async {
    final int? id = _current?.id;
    if (id == null || _isBusy) return false;
    _act();
    _leaving = true;
    try {
      await _api.discardStockImport(id);
    } on PartnerException catch (e) {
      if (e.statusCode == 409) {
        _leaving = false;
        await read();
        return false;
      }
      _repo.heard(e);
      if (e.statusCode != 404) rethrow;
    } finally {
      _leaving = false;
      arm();
    }
    if (_disposed) return false;
    _forget();
    _tell();
    return true;
  }

  // --- the lines ----------------------------------------------------------------------------------------------------

  void edit(StockLine line, LineEdit change) {
    if (sending || _disposed || _current == null) return;
    _edits = _edits.withEdit(line, change);
    _tally = null;
    if (byLine.containsKey(line.key)) {
      byLine = <String, Map<String, String>>{...byLine}..remove(line.key);
    }
    if (_sent != null) {
      _touched = jsonEncode(applyBody(_current!, tally)) != _sent!.body;
    }
    unawaited(_keep());
    _tell();
  }

  /// The line to show after a refusal, once.
  String? takeFirst() {
    final String? first = _first;
    _first = null;
    return first;
  }

  /// The store's ingredients, as they were last when they cannot be read; none before the first time: then a name is a
  /// new one.
  Future<List<StockTarget>> ingredients() {
    final DateTime now = _repo.now();
    final DateTime? at = _ingredientsAt;
    if (at == null || now.difference(at).abs() > ingredientsKept) {
      _ingredients = null;
    }
    if (_ingredients == null) _ingredientsAt = now;
    return _ingredients ??= _readIngredients();
  }

  Future<List<StockTarget>> _readIngredients() async {
    try {
      _known = await _api.stockIngredients(branchId);
    } on PartnerException {
      _ingredientsAt = null;
    }
    return _known;
  }

  // --- into the stock -----------------------------------------------------------------------------------------------

  /// Takes the lines into the stock: once, however often it is pressed. Never throws: [trouble], [step], [done].
  Future<void> apply() async {
    final StockImport? list = _current;
    if (_isBusy || step != StockStep.check || list == null || tally.open > 0) {
      return;
    }
    trouble = null;
    byLine = const <String, Map<String, String>>{};
    _first = null;
    if (tally.rows.length > list.linesMax) {
      _refuse(const StockTrouble(StockTroubleKind.tooMany));
      return _tell();
    }
    _act();
    sending = true;
    _tell();
    await _apply(list);
    sending = false;
    if (_disposed) return;
    if (_pages == 0) _leave();
    _tell();
  }

  Future<void> _apply(StockImport list) async {
    final Json body = applyBody(list, tally, told: _told?.uuid);
    // Somebody else may have been quicker, on another phone, or our own request before this one arrived after all:
    // then the step says so and nothing is sent
    if (!await _again(list)) return;
    final bool lost = _sent != null;
    final String json = jsonEncode(body);
    if (_sent?.body != json) _sent = (body: json, key: _repo.newKey());
    _touched = false;
    await _keep();
    final ({StockResult result, bool already}) answer;
    try {
      answer = await _api.applyStockImport(list.id, body, _sent!.key);
    } on PartnerException catch (e) {
      if (!_disposed) await _failed(e, list, body);
      return;
    }
    if (_disposed) return;
    if (!answer.already) return _finish(answer.result);
    // Written before this request came: by somebody else, or by one of ours that got no answer
    if (!lost) _sent = null;
    await _again(list);
  }

  /// Whether it is still the list on the screen; otherwise the step or [trouble] says what it is.
  Future<bool> _again(StockImport list) async {
    try {
      final StockImport? now = await _one(list.id);
      if (_disposed) return false;
      if (now == null || now.status == StockImportStatus.discarded) {
        _forget(gone: true);
        return false;
      }
      await _take(now);
      if (now.status != StockImportStatus.ready) return false;
      if (now.asRead == list.asRead) return true;
      _refuse(const StockTrouble(StockTroubleKind.changed));
    } on PartnerException catch (e) {
      if (_disposed) return false;
      _repo.heard(e);
      _refuse(StockTrouble(StockTroubleKind.refused, error: e));
    }
    return false;
  }

  void _refuse(StockTrouble why, {String? first}) {
    trouble = why;
    _first = first;
  }

  Future<void> _failed(PartnerException e, StockImport list, Json body) async {
    if (e.failure == ApiFailure.sessionEnded ||
        e.failure == ApiFailure.unauthorized) {
      return;
    }
    if (e.leavesUnsure) {
      // What became of it is the server's to say, and the step follows from it
      if (await _again(list)) {
        _refuse(
          StockTrouble(
            e.failure == ApiFailure.network
                ? StockTroubleKind.lost
                : StockTroubleKind.broken,
          ),
        );
      } else if (trouble?.kind == StockTroubleKind.refused) {
        // No answer to that either: the press is what matters
        _refuse(const StockTrouble(StockTroubleKind.lost));
      }
      return;
    }
    _sent = null;
    _repo.heard(e);
    await _refused(e, list, body);
    if (_current != null && !_current!.isClosed) await _keep();
  }

  Future<void> _refused(PartnerException e, StockImport list, Json body) async {
    if (e.reasonCode == 'price_jump') {
      final List<Json> sent = jsonListOf(body['lines']);
      final Map<String, PriceJump> jumps = <String, PriceJump>{
        for (final Json l in jsonListOf(e.data['lines']))
          if (stringOf(l['key']) ??
                  stringOf(
                    sent.elementAtOrNull(intOf(l['index']) ?? -1)?['key'],
                  )
              case final String key)
            key: PriceJump.fromJson(l),
      };
      if (jumps.isNotEmpty) {
        _edits = _edits.withJumps(tally.rows, jumps);
        _tally = null;
        return _refuse(
          const StockTrouble(StockTroubleKind.jump),
          first: jumps.keys.first,
        );
      }
    }
    final SameReceipt? same = e.reasonCode == 'same_paper'
        ? SameReceipt.tryParse(e.data['same_as'])
        : null;
    if (same != null) {
      _told = same;
      return _refuse(StockTrouble(StockTroubleKind.samePaper, same: same));
    }
    final ({Map<String, Map<String, String>> byKey, List<String> rest}) at =
        placeErrors(<String, String>{
          for (final MapEntry<String, List<String>> f in e.errors.entries)
            if (f.value.isNotEmpty) f.key: f.value.first,
        }, body);
    // A photo was taken again while this was on its way: its lines have other names now
    if (at.byKey.values.any((Map<String, String> f) => f.containsKey('key'))) {
      if (await _again(list)) {
        _refuse(const StockTrouble(StockTroubleKind.changed));
      }
      return;
    }
    // What the store room knows of it changed since the list came: the row shows the new number, and is looked at again
    for (final MapEntry<String, Map<String, String>> f in at.byKey.entries) {
      if (f.value['quantity'] != _otherQuantity) continue;
      final String name = tally.rows
          .firstWhere((StockRow r) => r.line.key == f.key)
          .target
          .name;
      _ingredients = null;
      final List<StockTarget> now = await ingredients();
      if (_disposed) return;
      _edits = _edits.withTargets(now);
      _tally = null;
      if (await _again(list)) {
        _refuse(
          StockTrouble(StockTroubleKind.otherQuantity, name: name),
          first: f.key,
        );
      }
      return;
    }
    final StockTrouble why = StockTrouble(
      StockTroubleKind.refused,
      error: e,
      rest: <String>[
        for (final String one in at.rest)
          if (!e.message.startsWith(one)) one,
      ],
    );
    byLine = at.byKey;
    _refuse(why, first: at.byKey.keys.firstOrNull);
    // Somebody else closed it, or takes a photo of it again
    if ((e.statusCode == 409 || e.statusCode == 404) && await _again(list)) {
      _refuse(why);
    }
  }

  void _tell() {
    if (_disposed) return;
    arm();
    _changes.add(null);
  }

  void dispose() {
    _disposed = true;
    _act();
    _timer?.cancel();
    _pictures.clear();
    unawaited(_changes.close());
  }
}
