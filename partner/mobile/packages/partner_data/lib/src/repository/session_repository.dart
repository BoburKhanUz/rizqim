import 'dart:async';
import 'dart:convert';

import 'package:rizqim_api/rizqim_api.dart'
    show
        AccountSelectionRequiredException,
        InvalidPhoneException,
        PhoneLoginDevice,
        PhoneSignIn,
        RizqimClient,
        SecureKeyValueStore;

import '../api/partner_api.dart';
import '../api/partner_exception.dart';
import '../models/bootstrap.dart';
import '../models/enums.dart';
import '../models/json.dart';
import 'sign_outs.dart';

enum SessionStage {
  /// Nobody is signed in ([SessionRepository.ended] says how it ended).
  signedOut,

  /// Signed in, the bootstrap did not come yet ([SessionRepository.problem]: why). The alarms wait for it, unless this
  /// phone knows the account from before and the bootstrap failed.
  starting,

  /// The server does not let this account into the app ([SessionRepository.refusal]).
  refused,
  ready,
}

enum SessionEnd {
  /// The person signed out.
  signOut,

  /// The server ended the session: "sign in again".
  expired,
}

enum UpdateNeed {
  none,
  available,

  /// Below `min_build`: every screen closes but the alarm and the orders.
  required,
}

/// Whose order a push is about ([SessionRepository.storeOf]).
sealed class StoreRef {
  const StoreRef();
}

/// The store of the signed-in account.
class OwnStore extends StoreRef {
  const OwnStore();
}

/// Another store of the same person: its alarm rings here, its order opens only from its own account.
class LinkedStore extends StoreRef {
  const LinkedStore(this.id, this.name);
  final int id;
  final String name;
}

/// Not (any more) a store of this person.
class OtherStore extends StoreRef {
  const OtherStore();
}

/// The app has just started: the bootstrap will tell. An alarm rings on.
class StoreNotKnownYet extends StoreRef {
  const StoreNotKnownYet();
}

/// Who is signed in: the phone sign-in, the choice of the account, the bootstrap, the branch, the sign-out.
class SessionRepository {
  SessionRepository(
    this._api,
    this._store, {
    required this.appVersion,
    required this.deviceName,
    required this.platform,
    required this.onSignedIn,
    required this.onEnd,
    required this.onBranch,
    bool timers = true,
  }) : signOuts = SignOuts(_api.client, _store, timers: timers);

  final PartnerApi _api;

  /// Those the server has not heard of yet.
  final SignOuts signOuts;
  final SecureKeyValueStore _store;

  /// `1.2.0+15`.
  final String appVersion;
  final String deviceName;
  final String platform;
  final void Function() onSignedIn;
  final void Function(SessionEnd why) onEnd;
  final void Function() onBranch;

  RizqimClient get _client => _api.client;

  SessionStage _stage = SessionStage.signedOut;
  SessionEnd? _ended;
  Bootstrap? _bootstrap;
  PartnerException? _refusal;
  PartnerException? _problem;
  int? _branchId;
  final StreamController<void> _changes = StreamController<void>.broadcast();

  final StreamController<void> _answered = StreamController<void>.broadcast();

  Stream<void> get changes => _changes.stream;

  /// The server answered a read of the alarms: whatever else it has to be told can be tried now.
  Stream<void> get answered => _answered.stream;
  SessionStage get stage => _stage;

  /// How the last session ended; `null`: there was none since the app started.
  SessionEnd? get ended => _ended;
  Bootstrap? get bootstrap => _bootstrap;

  /// [SessionStage.refused]: `roleNotSupported`, `partnerAppOff` or another refusal with its text.
  PartnerException? get refusal => _refusal;

  /// Why the last read failed (`network`: no connection); `null`: it did not.
  PartnerException? get problem => _problem;

  /// The chosen branch; `null`: all. A person of one branch has that one.
  int? get branchId => _bootstrap?.branchId ?? _branchId;

  /// `null`: every branch. Only what the screens show; the alarms are of all of them.
  void selectBranch(int? id) {
    final Bootstrap? b = _bootstrap;
    if (b == null || b.branchId != null || id == _branchId) return;
    if (id != null && !b.branches.any((PartnerBranch x) => x.id == id)) return;
    _branchId = id;
    onBranch();
    _notify();
  }

  bool can(PartnerPermission p) => _bootstrap?.can(p) ?? false;

  UpdateNeed get update {
    final AppVersions? app = _bootstrap?.app;
    final int? mine = int.tryParse(appVersion.split('+').last);
    if (app == null || mine == null || !appVersion.contains('+')) {
      return UpdateNeed.none;
    }
    if (mine < (app.minBuild ?? 0)) return UpdateNeed.required;
    if (mine < (app.latestBuild ?? 0)) return UpdateNeed.available;
    return UpdateNeed.none;
  }

  StoreRef storeOf(int storeId) {
    if (_stage == SessionStage.signedOut) return const OtherStore();
    final Bootstrap? b = _bootstrap;
    if (b == null) return const StoreNotKnownYet();
    if (b.storeId == storeId) return const OwnStore();
    for (final LinkedStoreInfo s in b.linkedStores) {
      if (s.id == storeId) return LinkedStore(s.id, s.name);
    }
    return const OtherStore();
  }

  // --- signing in -----------------------------------------------------------------------------------------------

  /// Throws `InvalidPhoneException` for a number that is not +998 and nine digits.
  Future<void> sendCode(String phone) async {
    await _asPartner(() => _client.auth.remote.sendPhoneCode(phone));
    // There is a connection
    unawaited(signOuts.deliver());
  }

  /// Throws `AccountSelectionRequiredException` when the phone has accounts in several stores: [chooseAccount].
  Future<void> verify({
    required String phone,
    required String code,
    String? pushToken,
  }) async {
    final _Devices devices = await _readDevices();
    await _signIn(
      () => _client.auth.remote.verifyPhoneCode(
        phone: phone,
        code: code,
        device: _device(devices.last, pushToken),
      ),
    );
  }

  Future<void> chooseAccount(
    AccountSelectionRequiredException choice, {
    required int userId,
    String? pushToken,
  }) => chooseAccountWith(
    choice.selectionToken,
    userId: userId,
    pushToken: pushToken,
  );

  /// [chooseAccount] by the token of the choice (a screen that kept only that).
  Future<void> chooseAccountWith(
    String selectionToken, {
    required int userId,
    String? pushToken,
  }) async {
    final _Devices devices = await _readDevices();
    await _signIn(
      () => _client.auth.remote.selectPhoneAccount(
        selectionToken: selectionToken,
        userId: userId,
        device: _device(devices.byUser['$userId'] ?? devices.last, pushToken),
      ),
    );
  }

  Future<void> _signIn(Future<PhoneSignIn> Function() request) async {
    await signOuts.during(() async {
      final PhoneSignIn signedIn = await _asPartner(request);
      await signOuts.forget(signedIn.session.deviceUuid);
      await _client.auth.signInUser(signedIn.session);
      await _rememberDevice(signedIn.userId, signedIn.session.deviceUuid);
      onSignedIn();
    });
    unawaited(signOuts.deliver());
  }

  Future<T> _asPartner<T>(Future<T> Function() request) async {
    try {
      return await request();
    } on AccountSelectionRequiredException {
      rethrow;
    } on InvalidPhoneException {
      rethrow;
    } on Object catch (e) {
      throw PartnerException.from(e);
    }
  }

  PhoneLoginDevice _device(String? uuid, String? pushToken) => PhoneLoginDevice(
    type: PhoneLoginDevice.partnerMobile,
    uuid: uuid,
    name: deviceName,
    platform: platform,
    appVersion: appVersion,
    pushToken: pushToken,
  );

  // --- signing out ----------------------------------------------------------------------------------------------

  /// Everything of the person is gone from the memory at once; the server is told after that. Without a connection the
  /// phone is signed out all the same and the server is told as soon as there is one ([signOuts]).
  Future<void> signOut() async {
    if (_client.auth.user == null) return;
    // Closed by Android meanwhile, the app goes on with the sign-out at its next start instead of coming back signed in
    await _write(_signingOutKey, '1');
    onEnd(SessionEnd.signOut);
    await finishSignOut();
  }

  Future<void> finishSignOut() async {
    await signOuts.signOut();
    if (_client.auth.user == null) await _write(_signingOutKey, null);
  }

  Future<bool> get wasSigningOut async => await _read(_signingOutKey) != null;

  // --- for PartnerData ------------------------------------------------------------------------------------------

  void begin() {
    unawaited(_write(_signingOutKey, null));
    _stage = SessionStage.starting;
    _ended = null;
    _bootstrap = null;
    _refusal = null;
    _problem = null;
    _branchId = null;
    _notify();
  }

  void end(SessionEnd why) {
    unawaited(_write(_admittedKey, null));
    _stage = SessionStage.signedOut;
    _ended = why;
    _bootstrap = null;
    _refusal = null;
    _problem = null;
    _branchId = null;
    _notify();
  }

  void ready(Bootstrap b) {
    if (_stage != SessionStage.ready) {
      unawaited(_write(_admittedKey, _client.auth.user?.deviceUuid));
    }
    _bootstrap = b;
    _refusal = null;
    _stage = SessionStage.ready;
    if (!b.branches.any((PartnerBranch x) => x.id == _branchId)) {
      _branchId = null;
    }
    _notify();
  }

  /// The server let this account into the app before: its alarms need not wait for a bootstrap that fails.
  Future<bool> get wasAdmitted async {
    final String? device = _client.auth.user?.deviceUuid;
    return device != null && await _read(_admittedKey) == device;
  }

  void refused(PartnerException e) {
    unawaited(_write(_admittedKey, null));
    _bootstrap = null;
    _refusal = e;
    _stage = SessionStage.refused;
    _notify();
  }

  void readEnded(PartnerException? problem) {
    final bool same = _problem?.failure == problem?.failure;
    _problem = problem;
    if (!same) _notify();
  }

  void alarmsAnswered() {
    if (!_answered.isClosed) _answered.add(null);
  }

  /// Something the screens show beside the session changed (`alertSettings.unsure`).
  void touch() => _notify();

  void _notify() {
    if (!_changes.isClosed) _changes.add(null);
  }

  Future<void> dispose() {
    signOuts.dispose();
    unawaited(_answered.close());
    return _changes.close();
  }

  // --- the disk: device numbers, no person ------------------------------------------------------------------------

  static const String _devicesKey = 'partner.devices.v1';
  static const String _signingOutKey = 'partner.signing_out.v1';

  /// The number of the phone (one per account) the server let in last.
  static const String _admittedKey = 'partner.admitted.v1';

  /// The server gives an install one number per account. Handing it back at the next sign-in keeps the phone "ready"
  /// (the test alarm was heard on it) and its list of phones short.
  Future<_Devices> _readDevices() async {
    try {
      final Json? j = jsonOf(jsonDecode(await _read(_devicesKey) ?? ''));
      return _Devices(
        last: stringOf(j?['last']),
        byUser: <String, String>{
          for (final MapEntry<String, Object?> e
              in (jsonOf(j?['users']) ?? const <String, Object?>{}).entries)
            e.key: ?stringOf(e.value),
        },
      );
    } on FormatException {
      return const _Devices();
    }
  }

  Future<void> _rememberDevice(int userId, String uuid) async {
    final _Devices d = await _readDevices();
    await _write(
      _devicesKey,
      jsonEncode(<String, Object?>{
        'last': uuid,
        'users': <String, String>{...d.byUser, '$userId': uuid},
      }),
    );
  }

  Future<String?> _read(String key) async {
    try {
      return await _store.read(key);
    } on Object {
      return null; // an unreadable store: a new device number, nothing worse
    }
  }

  Future<void> _write(String key, String? value) async {
    try {
      value == null ? await _store.delete(key) : await _store.write(key, value);
    } on Object {
      // Signing in and out go on without it
    }
  }
}

class _Devices {
  const _Devices({this.last, this.byUser = const <String, String>{}});
  final String? last;
  final Map<String, String> byUser;
}
