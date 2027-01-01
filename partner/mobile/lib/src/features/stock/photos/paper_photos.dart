import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:partner_data/partner_data.dart';

import 'photo_shrink.dart';
import 'photo_source.dart';
import 'photo_tray.dart';

/// Why there is no photo.
enum PickTrouble {
  /// What was chosen cannot be opened.
  unreadable,

  /// The phone opens neither the camera nor the gallery: the app has to be started again.
  stuck,
}

/// The photos of a paper on this phone: where they come from, and what is kept of them until the server has them.
class PaperPhotos {
  PaperPhotos({PhotoSource? source, PhotoTray? tray})
    : source = source ?? PhonePhotoSource(),
      tray = tray ?? DiskPhotoTray();

  final PhotoSource source;
  final PhotoTray tray;

  /// The camera did not open the last time: photos come from the gallery.
  bool noCamera = false;
  bool _picking = false;
  bool _asked = false;

  /// Papers that were left on their way and did not go through, the newest first. Each waits [_fresh].
  final ValueNotifier<List<TrayState>> waiting = ValueNotifier<List<TrayState>>(
    const <TrayState>[],
  );
  final Map<String, Timer> _ends = <String, Timer>{};

  void _wait(TrayState paper, Duration left) {
    _ends[paper.id] = Timer(left, () => unawaited(drop(paper.id)));
    waiting.value = <TrayState>[paper, ...waiting.value];
  }

  Future<void> wait(TrayState paper) {
    _wait(paper, _fresh);
    return tray.keep(paper);
  }

  /// It waits no longer: somebody goes on with it.
  void take(String id) {
    final Timer? end = _ends.remove(id);
    if (end == null) return;
    end.cancel();
    waiting.value = <TrayState>[
      for (final TrayState paper in waiting.value)
        if (paper.id != id) paper,
    ];
  }

  Future<void> drop(String id) {
    take(id);
    return tray.drop(id);
  }

  void dispose() {
    for (final Timer end in _ends.values) {
      end.cancel();
    }
  }

  /// The camera or the gallery, one at a time; no photos: nothing was chosen, the camera did not open ([noCamera]), or
  /// the trouble says why. What was going on ([before]) is kept first: a cheap phone closes the app while its camera is open.
  Future<({List<PickedPhoto> photos, PickTrouble? trouble})> pick({
    required bool camera,
    required int max,
    required TrayState before,
  }) async {
    const List<PickedPhoto> none = <PickedPhoto>[];
    if (_picking) return (photos: none, trouble: null);
    _picking = true;
    try {
      await tray.keep(before);
      if (!camera) return (photos: await source.choose(max), trouble: null);
      final List<PickedPhoto> taken = await source.take();
      noCamera = false;
      return (photos: taken, trouble: null);
    } on CameraMissing {
      noCamera = true;
      return (photos: none, trouble: null);
    } on UnreadablePhoto {
      return (photos: none, trouble: PickTrouble.unreadable);
    } on PickerStuck {
      return (photos: none, trouble: PickTrouble.stuck);
    } finally {
      _picking = false;
    }
  }

  /// Longer ago than this nobody waits for it to come back.
  static const Duration _fresh = Duration(minutes: 15);

  /// What Android closed the app over, once after a start; `null`: nothing of [owner]'s. Other papers of theirs wait,
  /// and whatever is not gone on with leaves the phone.
  Future<(TrayState, List<PickedPhoto>)?> recover({
    required ({int user, int store}) owner,
    required DateTime now,
  }) async {
    if (_asked) return null;
    _asked = true;
    final List<TrayState> all = await tray.read()
      ..sort((TrayState a, TrayState b) => a.at.compareTo(b.at));
    final List<PickedPhoto> lost = await source.lost();
    // The camera was opened last
    final TrayState? last = all.where((TrayState s) => !s.waits).lastOrNull;
    TrayState? open;
    for (final TrayState was in all) {
      final Duration left = _fresh - now.difference(was.at).abs();
      if (was.user != owner.user ||
          was.store != owner.store ||
          left <= Duration.zero) {
        await tray.drop(was.id);
      } else if (was == last && (was.pages.isNotEmpty || lost.isNotEmpty)) {
        open = was;
      } else if (was.pages.isNotEmpty) {
        _wait(was, left);
      } else {
        await tray.drop(was.id);
      }
    }
    if (open != null) return (open, lost);
    for (final PickedPhoto photo in lost) {
      await photo.drop();
    }
    return null;
  }

  /// Somebody signed out: nothing of them stays.
  Future<void> forget() async {
    waiting.value.map((TrayState s) => s.id).forEach(take);
    await tray.clear();
    await source.clear();
  }

  /// A new state of [data]'s person.
  static TrayState state(
    PartnerData data,
    int branch, {
    String? id,
    List<PaperPhoto> pages = const <PaperPhoto>[],
    String? key,
    bool waits = false,
    ({int import, int n})? retake,
  }) {
    final ({int user, int store})? owner = data.stockPhotos.owner;
    return TrayState(
      id: id ?? data.stockPhotos.newKey(),
      user: owner?.user ?? 0,
      store: owner?.store ?? 0,
      branch: branch,
      at: data.clock.now(),
      pages: pages,
      key: key,
      waits: waits,
      retake: retake,
    );
  }
}
