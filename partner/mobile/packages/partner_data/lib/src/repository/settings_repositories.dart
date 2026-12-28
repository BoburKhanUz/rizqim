import '../alerts/alert_models.dart';
import '../api/partner_api.dart';
import '../api/partner_exception.dart';
import '../models/phone.dart';

/// The person's own alarm: where it rings, "not at work", the test. Every call goes to the server at once and throws
/// `PartnerException`; 409 `lastListener` names the branches nobody else would hear.
class AlertSettingsRepository {
  AlertSettingsRepository(this._api, {required this.onChanged});

  final PartnerApi _api;

  /// The bootstrap (who hears which branch, is this phone ready) is, or may be, another one now.
  final void Function() onChanged;

  int _changes = 0;
  bool _unsure = false;

  /// The answer to a change was lost: the server has it or not, so what the bootstrap says of "not at work" and of who
  /// hears which branch may be wrong. Until the next bootstrap; `session.changes` tells of it. A screen that shows a
  /// list of [load] reads that again itself.
  bool get unsure => _unsure;

  /// The number to give to [readSince]: a bootstrap asked for from now on knows every change before.
  int get mark => _changes;

  /// The bootstrap that was asked for at [mark] has come.
  void readSince(int mark) {
    if (mark == _changes) _unsure = false;
  }

  /// Another person.
  void clear() {
    _changes++;
    _unsure = false;
  }

  Future<AlertPreferences> load() => _api.preferences();

  /// The whole list: a branch left out goes back to the default of the role.
  Future<AlertPreferences> save(List<AlertSubscription> subscriptions) =>
      _then(_api.savePreferences(subscriptions));

  /// One choice ([branchId] `null`: every branch; [mode] `null`: the default), put into the list the server has now: what
  /// was chosen on another phone since a screen read the list stays. [branches]: those the person works in; a row of
  /// one they left goes, the server refuses the whole list for it.
  Future<AlertPreferences> setMode(
    int? branchId,
    String? mode, {
    Set<int>? branches,
  }) async {
    final AlertPreferences now = await load();
    return save(<AlertSubscription>[
      for (final AlertSubscription s in now.subscriptions)
        if (s.branchId != branchId &&
            (s.branchId == null || (branches?.contains(s.branchId) ?? true)))
          s,
      if (mode != null) AlertSubscription(branchId: branchId, mode: mode),
    ]);
  }

  /// So long from now by the server's clock, a minute to a week, rounded up to whole minutes.
  Future<DateTime?> awayFor(Duration length) {
    final int minutes = (length.inMilliseconds / Duration.millisecondsPerMinute)
        .ceil();
    if (minutes < 1 || minutes > 7 * 24 * 60) {
      throw ArgumentError.value(length, 'length', '1 minute to 7 days');
    }
    return _then(_api.away(minutes: minutes));
  }

  Future<DateTime?> awayUntil(DateTime until) => _then(_api.away(until: until));

  Future<void> back() => _then(_api.away());

  /// 15 seconds to lock the phone, then the test alarm goes to every phone of the person.
  Future<AlarmTest> test() => _api.testAlarm();

  /// "Eshitdim": this phone is ready. The server's time of it.
  Future<DateTime?> confirmHeard() => _then(_api.confirmTest());

  /// What the Kotlin module's journal says arrived; also without items, to tell that the channel is switched off.
  Future<void> sendReceipts({
    required bool channelEnabled,
    List<ReceiptItem> items = const <ReceiptItem>[],
  }) async {
    int from = 0;
    do {
      final int to = from + 50 < items.length ? from + 50 : items.length;
      await _api.receipts(
        channelEnabled: channelEnabled,
        items: items.sublist(from, to),
      );
      from = to;
    } while (from < items.length);
  }

  Future<T> _then<T>(Future<T> request) async {
    final T value;
    try {
      value = await request;
    } on PartnerException catch (e) {
      // Without an answer of the server the change may have been made
      if (e.isTransient && e.failure != ApiFailure.rateLimited) {
        _changes++;
        _unsure = true;
        onChanged();
      }
      rethrow;
    }
    _changes++;
    onChanged();
    return value;
  }
}

/// The phones the person is signed in on, and this one's push token.
class DevicesRepository {
  DevicesRepository(this._api);

  final PartnerApi _api;

  Future<List<PartnerPhone>> list() => _api.devices();

  /// Signs another phone out. This one is signed out with `session.signOut`.
  Future<void> remove(String uuid) {
    if (uuid == _api.client.auth.user?.deviceUuid) {
      throw StateError('this phone: session.signOut');
    }
    return _api.removeDevice(uuid);
  }

  /// `null`: this phone gets no push any more.
  Future<void> registerPushToken(String? token) => _api.pushToken(token);
}
