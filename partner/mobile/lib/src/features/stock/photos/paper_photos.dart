import 'package:partner_data/partner_data.dart';

import 'photo_shrink.dart';
import 'photo_source.dart';
import 'photo_tray.dart';

/// The photos of a paper on this phone: where they come from, and what is kept of them until the server has them.
class PaperPhotos {
  PaperPhotos({PhotoSource? source, PhotoTray? tray})
    : source = source ?? PhonePhotoSource(),
      tray = tray ?? DiskPhotoTray();

  final PhotoSource source;
  final PhotoTray tray;

  /// The camera did not open: until the app is started again photos come from the gallery.
  bool noCamera = false;
  bool _picking = false;
  bool _asked = false;

  /// The camera or the gallery, one at a time; empty: nothing was chosen, or the camera did not open ([noCamera]).
  /// What was going on ([before]) is kept first: a cheap phone closes the app while its camera is open.
  Future<List<PickedPhoto>> pick({
    required bool camera,
    required int max,
    required TrayState before,
  }) async {
    if (_picking) return const <PickedPhoto>[];
    _picking = true;
    try {
      await tray.keep(before);
      return camera ? await source.take() : await source.choose(max);
    } on CameraMissing {
      noCamera = true;
      return const <PickedPhoto>[];
    } finally {
      _picking = false;
    }
  }

  /// Longer ago than this nobody waits for it to come back.
  static const Duration _fresh = Duration(minutes: 15);

  /// What Android closed the app over, once after a start; `null`: nothing of [owner]'s. Whatever is not gone on with
  /// leaves the phone.
  Future<(TrayState, List<PickedPhoto>)?> recover({
    required ({int user, int store}) owner,
    required DateTime now,
  }) async {
    if (_asked) return null;
    _asked = true;
    final TrayState? was = await tray.read();
    final List<PickedPhoto> lost = await source.lost();
    if (was != null &&
        was.user == owner.user &&
        was.store == owner.store &&
        now.difference(was.at).abs() < _fresh &&
        (was.pages.isNotEmpty || lost.isNotEmpty)) {
      return (was, lost);
    }
    for (final PickedPhoto photo in lost) {
      await photo.drop();
    }
    await tray.drop();
    return null;
  }

  /// A new state of [data]'s person.
  static TrayState state(
    PartnerData data,
    int branch, {
    List<PaperPhoto> pages = const <PaperPhoto>[],
    String? key,
    ({int import, int n})? retake,
  }) {
    final ({int user, int store})? owner = data.stockPhotos.owner;
    return TrayState(
      user: owner?.user ?? 0,
      store: owner?.store ?? 0,
      branch: branch,
      at: data.clock.now(),
      pages: pages,
      key: key,
      retake: retake,
    );
  }
}
