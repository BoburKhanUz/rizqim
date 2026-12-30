import '../api/partner_api.dart';
import '../api/partner_exception.dart';
import '../clock/server_clock.dart';
import '../models/branch.dart';
import '../models/json.dart';
import 'read_lane.dart';

/// The branches the person may see: open or closed, the pause ("Pauza") and the working hours. In memory only.
///
/// Every change goes to the server at once and throws [PartnerException]; nothing is queued. After a lost answer
/// [isUnsure] is true until the branch has been read again, which is tried at once.
class BranchesRepository {
  BranchesRepository(
    this._api,
    ServerClock clock, {
    required this.onChanged,
    required bool timers,
  }) {
    lane = ReadLane(
      clock,
      timers: timers,
      fetch: ({required bool all}) async {
        final List<StoreBranch> now;
        try {
          now = await _api.branches();
        } on PartnerException catch (e) {
          if (e.isForbidden) _all = const <StoreBranch>[];
          rethrow;
        }
        return () => _all = now;
      },
      endings: () => _all.map((StoreBranch b) => b.pausedUntil).nonNulls,
    );
  }

  final PartnerApi _api;

  /// The bootstrap says the status of the branches too: it is another one now.
  final void Function() onChanged;

  /// For [PartnerData] alone.
  late final ReadLane lane;
  List<StoreBranch> _all = const <StoreBranch>[];

  Stream<void> get changes => lane.changes;
  bool get loaded => lane.loaded;
  PartnerException? get problem => lane.problem;
  bool isUnsure(int id) => lane.isUnsure(id);

  List<StoreBranch> get all => _all;

  StoreBranch? find(int? id) {
    for (final StoreBranch b in _all) {
      if (b.id == id) return b;
    }
    return null;
  }

  Future<void> read() => lane.read();

  /// "Pauza" for [minutes] (15, 30, 60 or 120), `null`: until the end of the working hours. A pause that is there
  /// already gets the new end.
  Future<StoreBranch> pause(int id, {int? minutes}) =>
      _paused(id, () => _api.pauseBranch(id, minutes: minutes));

  /// "Ochish". A branch that is not paused stays as it is.
  Future<StoreBranch> resume(int id) =>
      _paused(id, () => _api.resumeBranch(id));

  /// The window of every day. A pause goes on, with the end it has.
  Future<StoreBranch> setHours(int id, BranchHours hours) =>
      lane.change<StoreBranch>(id, () => _api.setBranchHours(id, hours), _put);

  Future<StoreBranch> _paused(int id, Future<Json> Function() send) async {
    StoreBranch? now;
    await lane.change<Json>(id, send, (Json answer) {
      now = find(id)?.withPause(answer);
      if (now != null) _put(now!);
    });
    return now ??
        (throw const PartnerException(failure: ApiFailure.unexpected));
  }

  void _put(StoreBranch b) {
    _all = <StoreBranch>[
      for (final StoreBranch x in _all) x.id == b.id ? b : x,
    ];
    onChanged();
  }

  void clear() {
    _all = const <StoreBranch>[];
    lane.clear();
  }
}
