import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:partner_data/partner_data.dart';

import 'photo_shrink.dart';
import 'photo_source.dart';
import 'photo_tray.dart';

/// Why there is no photo, or not all of them.
enum PickTrouble {
  /// What was chosen cannot be opened.
  unreadable,

  /// More than one import takes.
  tooMany,

  /// The phone opens neither the camera nor the gallery: the app has to be started again.
  stuck,
}

/// The place of a page; without a photo it is being made ready.
class PaperPlace {
  PaperPlace([this.photo]);
  PaperPhoto? photo;
}

/// The paper of a branch that is not an import yet: its photos are being chosen, are on their way, or did not go
/// through. [PaperPhotos] changes it.
class Paper {
  Paper._(
    this.branch,
    this.at, {
    List<PaperPhoto> pages = const <PaperPhoto>[],
    ({String key, DateTime at})? sent,
  }) : places = <PaperPlace>[for (final PaperPhoto p in pages) PaperPlace(p)],
       _attempt = PaperAttempt(_jpegs(pages), sent: sent);

  final int branch;
  final List<PaperPlace> places;

  /// Somebody did something with it last.
  DateTime at;
  PaperAttempt _attempt;

  /// It is an import now.
  bool arrived = false;
  bool sending = false;

  /// Photos are being made ready, also one that was removed meanwhile.
  bool opening = false;

  /// Its page is open.
  int _watchers = 0;
  Set<PickTrouble> troubles = <PickTrouble>{};

  /// Why it did not go through: a failure, or photos that wait to be checked and would be thrown away by it.
  PartnerException? error;
  StockImport? other;

  /// Somebody goes on with it: what was wrong before is over.
  void _touch(DateTime now) {
    at = now;
    troubles = <PickTrouble>{};
    error = null;
    other = null;
  }

  static List<Uint8List> _jpegs(List<PaperPhoto> pages) => <Uint8List>[
    for (final PaperPhoto p in pages) p.jpeg,
  ];

  List<PaperPhoto> get pages => <PaperPhoto>[
    for (final PaperPlace p in places) ?p.photo,
  ];

  /// Nothing was chosen, or none of it can be opened.
  bool get isEmpty => places.isEmpty && !opening;

  /// Nobody makes a photo ready, and there is one.
  bool get isReady => places.isNotEmpty && pages.length == places.length;

  /// Nobody knows whether the photos arrived.
  bool get isUnsure => attempt.sent != null;

  /// Other photos than those of the last try are another try.
  PaperAttempt get attempt {
    final List<Uint8List> now = _jpegs(pages);
    return listEquals(now, _attempt.photos)
        ? _attempt
        : _attempt = PaperAttempt(now);
  }
}

/// A photo of an open import that was taken again when Android closed the app.
typedef RetakenPhoto = ({int import, int n, PickedPhoto photo});

/// The photos of papers on this phone: where they come from, and what is kept of them until the server has them. A
/// branch has one [Paper] at most, as it has one open import of a person at most.
class PaperPhotos extends ChangeNotifier {
  PaperPhotos({PhotoSource? source, PhotoTray? tray})
    : _source = source ?? PhonePhotoSource(),
      _tray = tray ?? DiskPhotoTray();

  final PhotoSource _source;
  final PhotoTray _tray;

  /// Given by `PartnerServices`.
  late final StockPhotoRepository stock;

  /// The camera did not open the last time: photos come from the gallery.
  bool noCamera = false;
  bool _picking = false;
  bool _disposed = false;

  final Map<int, Paper> _papers = <int, Paper>{};
  final Map<Paper, Timer> _ends = <Paper, Timer>{};

  Paper? of(int branch) => _papers[branch];

  /// The same for the section: a paper without a photo does not wait there.
  Paper? waiting(int branch) => switch (of(branch)) {
    final Paper paper when !paper.isEmpty => paper,
    _ => null,
  };
  bool _has(Paper paper) => _papers[paper.branch] == paper;

  /// So long a paper waits for somebody to go on with it: a working day, as the line says nothing of an end. The server
  /// keeps its answer to the key for 24 hours.
  static const Duration _fresh = Duration(hours: 12);
  bool _isOld(DateTime at) => stock.now().difference(at).abs() >= _fresh;

  void _tell() {
    if (!_disposed) notifyListeners();
  }

  // --- taking photos ------------------------------------------------------------------------------------------------

  /// The camera or the gallery, one at a time; no photos: nothing was chosen, the camera did not open ([noCamera]), or
  /// the trouble says why. What was going on is kept first: a cheap phone closes the app while its camera is open.
  Future<({List<PickedPhoto> photos, PickTrouble? trouble})> _pick(
    int branch, {
    required bool camera,
    required int max,
    ({int import, int n})? retake,
  }) async {
    const List<PickedPhoto> none = <PickedPhoto>[];
    if (_picking) return (photos: none, trouble: null);
    _picking = true;
    final ({int user, int store})? owner = stock.owner;
    try {
      await _keep(branch, picking: true, retake: retake);
      final List<PickedPhoto> photos = camera
          ? await _source.take()
          : await _source.choose(max);
      if (camera) noCamera = false;
      if (stock.owner == owner) return (photos: photos, trouble: null);
      _dropAll(photos);
      return (photos: none, trouble: null);
    } on CameraMissing {
      noCamera = true;
      return (photos: none, trouble: null);
    } on UnreadablePhoto {
      return (photos: none, trouble: PickTrouble.unreadable);
    } on PickerStuck {
      return (photos: none, trouble: PickTrouble.stuck);
    } finally {
      _picking = false;
      unawaited(_keep(branch));
    }
  }

  /// Photo [n] of an open import once more.
  Future<({List<PickedPhoto> photos, PickTrouble? trouble})> retake(
    int branch, {
    required int import,
    required int n,
  }) =>
      _pick(branch, camera: !noCamera, max: 1, retake: (import: import, n: n));

  /// More photos for the paper of a branch, or its first ones. Completes with why there are none.
  Future<PickTrouble?> add(int branch, {required bool camera}) async {
    // One that was kept is not to be written over
    await recover();
    final Paper? before = of(branch);
    final (
      photos: List<PickedPhoto> picked,
      :PickTrouble? trouble,
    ) = await _pick(
      branch,
      camera: camera,
      max: StockDesk.photosMax - (before?.places.length ?? 0),
    );
    if (picked.isNotEmpty) {
      unawaited(
        _take(_papers[branch] ??= Paper._(branch, stock.now()), picked),
      );
    }
    if (trouble != null) before?.troubles = <PickTrouble>{trouble};
    _tell();
    return trouble;
  }

  Future<void> _take(Paper paper, List<PickedPhoto> picked) async {
    final int room = StockDesk.photosMax - paper.places.length;
    final List<(PaperPlace, PickedPhoto)> mine = <(PaperPlace, PickedPhoto)>[
      for (final PickedPhoto photo in picked.take(room)) (PaperPlace(), photo),
    ];
    _dropAll(picked.skip(room));
    paper
      .._touch(stock.now())
      ..opening = true
      ..places.addAll(mine.map(((PaperPlace, PickedPhoto) m) => m.$1));
    if (picked.length > room) paper.troubles.add(PickTrouble.tooMany);
    _tell();
    // One after another: a large photo takes all the memory a cheap phone has for it
    for (final (PaperPlace place, PickedPhoto photo) in mine) {
      if (!_has(paper) || !paper.places.contains(place)) {
        await photo.drop();
        continue;
      }
      try {
        place.photo = await photo.open();
      } on UnreadablePhoto {
        paper
          ..places.remove(place)
          ..troubles.add(PickTrouble.unreadable);
      }
      await _keep(paper.branch);
      _tell();
    }
    paper.opening = false;
    _rest(paper);
    _tell();
  }

  void remove(Paper paper, PaperPlace place) {
    paper
      .._touch(stock.now())
      ..places.remove(place);
    unawaited(_keep(paper.branch));
    _tell();
  }

  static void _dropAll(Iterable<PickedPhoto> photos) {
    for (final PickedPhoto photo in photos) {
      unawaited(photo.drop());
    }
  }

  // --- sending them -------------------------------------------------------------------------------------------------

  /// Goes on when nobody looks at the page any more. [Paper.arrived], or why not: [Paper.error], [Paper.other].
  Future<void> send(Paper paper, {bool anyway = false}) async {
    if (paper.sending || !paper.isReady || !_has(paper)) return;
    paper
      .._touch(stock.now())
      ..sending = true;
    _rest(paper);
    _tell();
    final StockDesk desk = stock.desk(paper.branch);
    try {
      paper.other = await desk.start(
        paper.attempt,
        anyway: anyway,
        onSend: () => _keep(paper.branch),
      );
      if (_has(paper) && paper.other == null) return _arrive(paper);
    } on PartnerException catch (e) {
      paper.error = e;
    }
    // Somebody signed out meanwhile
    if (!_has(paper)) return;
    paper
      ..sending = false
      ..at = stock.now();
    unawaited(_keep(paper.branch));
    _rest(paper);
    _tell();
    // It may be there all the same ([met])
    if (paper.isUnsure) unawaited(desk.look());
  }

  /// This import is open in its branch: what nobody was sure of has arrived.
  void met(StockImport open) {
    final Paper? paper = of(open.branchId);
    if (paper != null &&
        !paper.sending &&
        open.status != StockImportStatus.discarded &&
        paper.attempt.isIn(open)) {
      _arrive(paper);
    }
  }

  void _arrive(Paper paper) {
    paper.arrived = true;
    unawaited(drop(paper));
  }

  /// Thrown away by the person, or not needed any more.
  Future<void> drop(Paper paper) {
    if (!_has(paper)) return Future<void>.value();
    _papers.remove(paper.branch);
    _ends.remove(paper)?.cancel();
    _tell();
    return _tray.drop(paper.branch);
  }

  // --- waiting ------------------------------------------------------------------------------------------------------

  /// The page of the paper is open, or not any more.
  void watch(Paper paper, {required bool open}) {
    if (!_has(paper)) return;
    paper
      .._watchers += open ? 1 : -1
      ..at = stock.now();
    if (paper._watchers == 0 && paper.isEmpty) {
      unawaited(drop(paper));
      return;
    }
    unawaited(_keep(paper.branch));
    _rest(paper);
  }

  /// Its time runs while nobody does anything with it.
  void _rest(Paper paper) {
    _ends.remove(paper)?.cancel();
    final bool used = paper._watchers > 0 || paper.sending;
    if (_disposed || used || !_has(paper)) return;
    _ends[paper] = Timer(
      _fresh - stock.now().difference(paper.at).abs(),
      () => unawaited(drop(paper)),
    );
  }

  // --- what the phone keeps -----------------------------------------------------------------------------------------

  /// The paper of [branch] as it is now, and whether the camera or the gallery is open for it, or for photo [retake].
  Future<void> _keep(
    int branch, {
    bool picking = false,
    ({int import, int n})? retake,
  }) {
    final Paper? paper = of(branch);
    final ({int user, int store})? owner = stock.owner;
    // Nothing is kept for somebody who signed out
    if (owner == null || paper == null && !picking) return _tray.drop(branch);
    return _tray.keep(
      TrayState(
        user: owner.user,
        store: owner.store,
        branch: branch,
        at: paper == null || picking ? stock.now() : paper.at,
        pages: paper?.pages ?? const <PaperPhoto>[],
        sent: paper?.attempt.sent,
        picking: picking,
        retake: retake,
      ),
    );
  }

  /// What the camera was open for when Android closed the app, until the section goes on with it.
  ({int branch, RetakenPhoto? retaken})? found;
  Future<void>? _recovered;

  /// What was kept when the app was closed, once after a start, as soon as it is known who is here and what time it is.
  /// What is too old or somebody else's leaves the phone.
  Future<void> recover() => _recovered ??= _recover();

  Future<void> _recover() async {
    final ({int user, int store})? owner = stock.owner;
    List<PickedPhoto> lost = await _source.lost();
    for (final TrayState was in await _tray.read()) {
      final int branch = was.branch;
      final bool ours =
          (user: was.user, store: was.store) == owner && stock.owner == owner;
      final List<PickedPhoto> mine = was.picking ? lost : <PickedPhoto>[];
      if (ours && !_isOld(was.at)) {
        final ({int import, int n})? retake = was.retake;
        final bool grows = mine.isNotEmpty && retake == null;
        if (was.pages.isNotEmpty || grows) {
          final Paper paper = _papers[branch] = Paper._(
            branch,
            was.at,
            pages: was.pages,
            sent: was.sent,
          );
          _rest(paper);
          if (grows) unawaited(_take(paper, mine));
        }
        if (mine.isNotEmpty) {
          lost = const <PickedPhoto>[];
          found = (
            branch: branch,
            retaken: retake == null
                ? null
                : (import: retake.import, n: retake.n, photo: mine.first),
          );
        }
      }
      await _keep(branch);
    }
    _dropAll(lost);
    _tell();
  }

  /// The person is gone, or may not do this any more: nothing of theirs stays.
  Future<void> forget() async {
    for (final Timer end in _ends.values) {
      end.cancel();
    }
    _ends.clear();
    _papers.clear();
    _dropAll(<PickedPhoto>[?found?.retaken?.photo]);
    found = null;
    _tell();
    await _tray.clear();
    await _source.clear();
  }

  @override
  void dispose() {
    _disposed = true;
    for (final Timer end in _ends.values) {
      end.cancel();
    }
    super.dispose();
  }
}
