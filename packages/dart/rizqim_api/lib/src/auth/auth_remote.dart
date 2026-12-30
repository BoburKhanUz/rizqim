import 'package:dio/dio.dart';

import 'api_exception.dart';
import 'models.dart';
import 'pairing_code.dart';

/// So'rov qaysi token bilan yuboriladi (`Options.extra['rizqim.scope']`). Odatda yozish shart emas: yo'l bo'yicha
/// [AuthInterceptor] o'zi tanlaydi.
enum AuthScope {
  /// Xodim sessiyasi, bo'lmasa shaxsiy ilova tokeni.
  current,

  /// Terminalning o'z tokeni (`/terminal*`, `/devices/{uuid}/staff-session`).
  terminal,

  /// Token yuborilmaydi (kirish, ulash, refresh).
  none,
}

const String scopeExtraKey = 'rizqim.scope';

/// `Options.extra`: the personal session ([AuthSession.userSessionId]) the request belongs to. [AuthInterceptor] sends
/// it with that session's token or not at all.
const String userSessionExtraKey = 'rizqim.userSession';

Options scoped(AuthScope scope, [Options? options]) =>
    (options ?? Options()).copyWith(
      extra: <String, Object?>{...?options?.extra, scopeExtraKey: scope},
    );

/// Kod noto'g'ri shaklda: serverga yuborilmaydi.
class InvalidPairingCodeException implements Exception {
  const InvalidPairingCodeException();

  String get message =>
      "Kod 8 ta belgidan iborat bo'lishi kerak (masalan, ABCD-EFGH).";

  @override
  String toString() => 'InvalidPairingCodeException';
}

/// The phone is not `+998` and nine digits: nothing is sent to the server.
class InvalidPhoneException implements Exception {
  const InvalidPhoneException();

  String get message =>
      "Telefon raqami +998 va 9 ta raqamdan iborat bo'lishi kerak.";

  @override
  String toString() => 'InvalidPhoneException';
}

/// `data.reason` of the refusals of a phone sign-in (docs/AUTH.md, section 1).
abstract final class PhoneLoginReason {
  /// 403: no store staff account holds the phone as its login phone.
  static const String staffAccountNotFound = 'staff_account_not_found';

  /// 403: only a superadmin / RIZQIM team account holds the phone (it signs in through the control centre).
  static const String platformAccount = 'platform_account';

  /// 409: the phone holds several staff accounts ([AccountSelectionRequiredException]).
  static const String accountSelectionRequired = 'account_selection_required';

  /// 422: the selection token is unknown, used or expired, or the account was not offered: sign in again.
  static const String selectionInvalid = 'selection_invalid';
}

/// The `device` of a phone sign-in: the server registers it (or refreshes the one with [uuid]) and binds the session
/// to it. A staff sign-in (`account: staff`) always carries one.
class PhoneLoginDevice {
  const PhoneLoginDevice({
    required this.type,
    this.uuid,
    this.name,
    this.platform,
    this.appVersion,
    this.pushToken,
  });

  /// `device.type` of the courier app.
  static const String courier = 'courier';

  /// `device.type` of the partner's mobile app.
  static const String partnerMobile = 'partner_mobile';

  final String type;

  /// The uuid the server gave this device at an earlier sign-in (kept by the app); `null` on a new device.
  final String? uuid;
  final String? name;
  final String? platform;
  final String? appVersion;
  final String? pushToken;

  Map<String, Object?> toJson() => <String, Object?>{
    'type': type,
    'uuid': ?uuid,
    'name': ?name,
    'platform': ?platform,
    'app_version': ?appVersion,
    'push_token': ?pushToken,
  };

  /// [input] as the server takes it (`+998901234567`): spaces, dashes and brackets are dropped. `null` when what is
  /// left is not `+998` and nine digits.
  static String? normalizePhone(String input) {
    final String compact = input.replaceAll(RegExp(r'[\s\-()]'), '');
    return _phone.hasMatch(compact) ? compact : null;
  }

  static final RegExp _phone = RegExp(r'^\+998\d{9}$');
}

/// One of the staff accounts a phone holds (`accounts[]` of the 409 `account_selection_required`).
class PhoneAccount {
  /// `role` of RIZQIM's own courier.
  static const String fleetCourierRole = 'fleet_courier';

  const PhoneAccount({
    required this.userId,
    required this.name,
    required this.role,
    required this.roleLabel,
    required this.store,
    this.branch,
  });

  static PhoneAccount? tryParse(Object? json) {
    if (json is! Map) return null;
    final Object? id = json['user_id'];
    final Object? store = json['store'];
    if (id is! num) return null;
    // Without a store only RIZQIM's own courier (`store: null`)
    if (store == null) {
      if (json['role'] != fleetCourierRole) return null;
    } else if (store is! Map || store['id'] is! num) {
      return null;
    }
    final Object? branch = json['branch'];
    return PhoneAccount(
      userId: id.toInt(),
      name: _text(json['name']),
      role: _text(json['role']),
      roleLabel: _text(json['role_label']),
      store: store is Map
          ? NamedRef(
              id: (store['id'] as num).toInt(),
              name: _text(store['name']),
            )
          : null,
      branch: branch is Map && branch['id'] is num
          ? NamedRef(
              id: (branch['id'] as num).toInt(),
              name: _text(branch['name']),
            )
          : null,
    );
  }

  final int userId;
  final String name;
  final String role;

  /// The role in Uzbek, as the server words it (`Kuryer`, `Menejer`).
  final String roleLabel;

  /// `null`: a RIZQIM courier, who belongs to no store (docs/FLEET_API.md).
  final NamedRef? store;
  final NamedRef? branch;
}

String _text(Object? value) => value is String ? value : '';

/// 409 `account_selection_required`: the code was right, and the phone holds several staff accounts (the same person
/// in two stores). The app shows [accounts] and finishes with [AuthRemote.selectPhoneAccount] and [selectionToken]
/// (single use, [expiresIn]). An [ApiException], so an old handler still catches it.
class AccountSelectionRequiredException extends ApiException {
  const AccountSelectionRequiredException({
    required super.message,
    required this.selectionToken,
    required this.accounts,
    this.expiresIn,
    super.cause,
  }) : super(
         statusCode: 409,
         reason: PhoneLoginReason.accountSelectionRequired,
       );

  final String selectionToken;
  final List<PhoneAccount> accounts;
  final Duration? expiresIn;

  /// [response] as this exception when it is a 409 with a token and at least one account; otherwise `null`.
  static AccountSelectionRequiredException? tryFrom(
    Response<Object?> response, {
    Object? cause,
  }) {
    if (response.statusCode != 409) return null;
    final Object? body = response.data;
    final Object? data = body is Map ? body['data'] : null;
    if (data is! Map) return null;
    if (data['reason'] != PhoneLoginReason.accountSelectionRequired) {
      return null;
    }
    final Object? token = data['selection_token'];
    final Object? list = data['accounts'];
    if (token is! String || token.isEmpty || list is! List) return null;
    final List<PhoneAccount> accounts = <PhoneAccount>[
      for (final Object? item in list) ?PhoneAccount.tryParse(item),
    ];
    if (accounts.isEmpty) return null;
    final Object? seconds = data['selection_expires_in'];
    return AccountSelectionRequiredException(
      message: ApiException.fromResponse(response).message,
      selectionToken: token,
      accounts: accounts,
      expiresIn: seconds is num ? Duration(seconds: seconds.toInt()) : null,
      cause: cause,
    );
  }

  // The token is a credential for five minutes: never in a log
  @override
  String toString() =>
      'AccountSelectionRequiredException(${accounts.length} accounts)';
}

/// A finished phone sign-in: the device-bound [session] (hand it to [AuthSession.signInUser]) and who signed in.
class PhoneSignIn {
  const PhoneSignIn({
    required this.session,
    required this.userId,
    required this.userName,
    required this.role,
    this.store,
    this.branchId,
  });

  final UserSession session;
  final int userId;
  final String userName;
  final String role;
  final NamedRef? store;
  final int? branchId;

  @override
  String toString() =>
      'PhoneSignIn(user: $userId, role: $role, store: ${store?.id})';
}

/// Kirish endpointlariga qo'lda yozilgan, yupqa HTTP qatlami. Javob konverti `{success, message, data}` ochiladi,
/// xatolar [ApiException] bo'ladi.
class AuthRemote {
  AuthRemote(this._dio);

  final Dio _dio;

  /// `POST /v1/devices/pair`. Kod chiziqcha bilan yoki usiz, har qanday harf bilan berilishi mumkin. [app] (P6 B
  /// bosqichi) — qaysi POS ilovasi ulanmoqda: `cashier`, `waiter`, `kds`, `customer_display` (filialning lokal tarmoq
  /// markazi sukut bo'yicha kassa bo'ladi, ofitsiant telefoni emas).
  ///
  /// [pendingOperations] (M5 S5, review M3): serverga yetmagan navbat amallari soni (chetga olinganlari ham). `> 0`
  /// bo'lsa server eski versiyani 426 bilan rad etmaydi (navbat yo'qolmasin); `null` — yuborilmaydi.
  Future<PairedTerminal> pair(
    String code, {
    String? name,
    String? platform,
    String? appVersion,
    String? app,
    int? pendingOperations,
  }) async {
    final String? normalized = PairingCode.normalize(code);
    if (normalized == null) throw const InvalidPairingCodeException();
    final Map<String, Object?> data = await _send(
      pairing: true,
      () => _dio.post<Object?>(
        '/v1/devices/pair',
        data: <String, Object?>{
          'code': normalized,
          'name': ?name,
          'platform': ?platform,
          'app_version': ?appVersion,
          'app': ?app,
          'pending_operations': ?pendingOperations,
        },
        options: scoped(AuthScope.none),
      ),
    );
    return PairedTerminal.fromJson(data);
  }

  /// `GET /v1/terminal/staff` (terminal tokeni bilan): PIN klaviaturasi uchun xodimlar.
  Future<List<StaffMember>> terminalStaff() async {
    final Response<Object?> response = await _raw(
      () => _dio.get<Object?>(
        '/v1/terminal/staff',
        options: scoped(AuthScope.terminal),
      ),
    );
    final Object? data = (response.data as Map<Object?, Object?>?)?['data'];
    return ((data as List<Object?>?) ?? const <Object?>[])
        .map(
          (Object? e) => StaffMember.fromJson(
            (e! as Map<Object?, Object?>).cast<String, Object?>(),
          ),
        )
        .toList();
  }

  /// `POST /v1/devices/{uuid}/staff-session` (terminal tokeni bilan). [userId] yoki [staffCode] dan biri kerak.
  Future<StaffSession> startStaffSession(
    String deviceUuid, {
    int? userId,
    String? staffCode,
    required String pin,
  }) async {
    assert(
      userId != null || staffCode != null,
      'user_id yoki staff_code kerak',
    );
    final Map<String, Object?> data = await _send(
      () => _dio.post<Object?>(
        '/v1/devices/$deviceUuid/staff-session',
        data: <String, Object?>{
          'user_id': ?userId,
          'staff_code': ?staffCode,
          'pin': pin,
        },
        options: scoped(AuthScope.terminal),
      ),
    );
    return StaffSession.fromJson(data);
  }

  /// `DELETE /v1/devices/{uuid}/staff-session` (terminal tokeni bilan).
  Future<void> endStaffSession(String deviceUuid) async {
    await _raw(
      () => _dio.delete<Object?>(
        '/v1/devices/$deviceUuid/staff-session',
        options: scoped(AuthScope.terminal),
      ),
    );
  }

  /// `DELETE /v1/terminal` (terminal tokeni bilan): terminal o'zini serverda bekor qiladi — tokenlari va xodim
  /// sessiyalari darhol to'xtaydi (docs/AUTH.md 4-bo'lim).
  Future<void> revokeTerminal() async {
    await _raw(
      () => _dio.delete<Object?>(
        '/v1/terminal',
        options: scoped(AuthScope.terminal),
      ),
    );
  }

  /// `POST /v1/terminal/sync-key` (terminal token, POS terminals only: 403 `terminal_required` for the others): the
  /// key of the signed offline queue (wave M5 S3). EVERY call rotates the key on the server (the first one issues
  /// `kid` 1), so there is no `Idempotency-Key` and the caller decides when ([AuthSession.renewSyncKey]).
  Future<TerminalSyncKey> issueSyncKey() async {
    final Map<String, Object?> data = await _send(
      () => _dio.post<Object?>(
        '/v1/terminal/sync-key',
        options: scoped(AuthScope.terminal),
      ),
    );
    final TerminalSyncKey? key = TerminalSyncKey.tryParse(data);
    if (key == null) {
      // Never the answer itself in the message: it may hold a part of a key
      throw const ApiException(message: 'Server kutilmagan javob qaytardi.');
    }
    return key;
  }

  /// `POST /v1/auth/phone/send-code`: an SMS code to [phone] (`+998` and nine digits; spaces and dashes are dropped).
  /// The server answers the same whether the phone holds an account or not; 429 when codes are asked too often
  /// ([ApiException.retryAfter]). Nothing of the answer is returned: a test server puts the code itself there.
  Future<void> sendPhoneCode(String phone) async {
    final String number = _phoneOrThrow(phone);
    await _raw(
      () => _dio.post<Object?>(
        '/v1/auth/phone/send-code',
        data: <String, Object?>{'phone': number},
        options: scoped(AuthScope.none),
      ),
    );
  }

  /// `POST /v1/auth/phone/verify`: checks the SMS [code] and signs in. With [account] `staff` (the default: the
  /// courier app, the partner's mobile app) the store staff account holding [phone] as its login phone signs in,
  /// always bound to [device]; never a customer account and never a new one. [fleet] (the courier app only): the app
  /// knows RIZQIM's own couriers too, accounts without a store; a server that does not know the word ignores it.
  ///
  /// Throws [AccountSelectionRequiredException] when the phone holds several staff accounts, [AppOutdatedException]
  /// on 426, and [ApiException] otherwise: 403 [PhoneLoginReason.staffAccountNotFound] or
  /// [PhoneLoginReason.platformAccount], 422 for a wrong or expired code, 429.
  Future<PhoneSignIn> verifyPhoneCode({
    required String phone,
    required String code,
    required PhoneLoginDevice device,
    String account = 'staff',
    bool fleet = false,
  }) => _phoneSignIn('/v1/auth/phone/verify', <String, Object?>{
    'phone': _phoneOrThrow(phone),
    'code': code,
    'account': account,
    if (fleet) 'fleet': true,
    'device': device.toJson(),
  });

  /// `POST /v1/auth/phone/select-account`: finishes a sign-in that answered [AccountSelectionRequiredException], with
  /// its token and the chosen account. 422 [PhoneLoginReason.selectionInvalid]: the token is used or expired, sign in
  /// again with a new code.
  Future<PhoneSignIn> selectPhoneAccount({
    required String selectionToken,
    required int userId,
    required PhoneLoginDevice device,
  }) => _phoneSignIn('/v1/auth/phone/select-account', <String, Object?>{
    'selection_token': selectionToken,
    'user_id': userId,
    'device': device.toJson(),
  });

  Future<PhoneSignIn> _phoneSignIn(
    String path,
    Map<String, Object?> body,
  ) async {
    final Map<String, Object?> data = await _send(
      signIn: true,
      () =>
          _dio.post<Object?>(path, data: body, options: scoped(AuthScope.none)),
    );
    try {
      final Map<String, Object?> user = (data['user']! as Map<Object?, Object?>)
          .cast<String, Object?>();
      final Object? store = data['store'];
      return PhoneSignIn(
        session: UserSession.fromJson(data),
        userId: (user['id']! as num).toInt(),
        userName: _text(user['name']),
        role: _text(user['role']),
        store: store is Map && store['id'] is num
            ? NamedRef(
                id: (store['id'] as num).toInt(),
                name: _text(store['name']),
              )
            : null,
        branchId: (user['branch_id'] as num?)?.toInt(),
      );
    } on Object {
      // A sign-in answer that cannot be read (no refresh token: the device did not reach the server). Never the
      // answer itself in the error: it holds a token
      throw const ApiException(
        message: 'Server kutilmagan javob qaytardi.',
        statusCode: 200,
        reason: ApiException.unexpectedResponse,
      );
    }
  }

  static String _phoneOrThrow(String phone) =>
      PhoneLoginDevice.normalizePhone(phone) ??
      (throw const InvalidPhoneException());

  /// How long a refresh waits for the connection and for the answer (other requests: `RizqimClient`). The server takes
  /// a refresh token it has already spent once more for 30 s (`auth.tokens.refresh_grace_seconds`), for an app that
  /// never got the answer; later it is a stolen one (`refresh_reused`) and the person is signed out. So a refresh
  /// that hangs gives up well inside those 30 s, and the next attempt still counts as the same one.
  static const Duration refreshConnectTimeout = Duration(seconds: 8);
  static const Duration refreshReceiveTimeout = Duration(seconds: 10);

  /// `POST /v1/auth/refresh`: eski refresh token sarflanadi, yangi juftlik qaytadi. Faqat [AuthSession] chaqiradi
  /// (bir vaqtda bittadan: single-flight).
  Future<UserSession> refresh({
    required String refreshToken,
    required String deviceUuid,
  }) async {
    final Map<String, Object?> data = await _send(
      () => _dio.post<Object?>(
        '/v1/auth/refresh',
        data: <String, Object?>{
          'refresh_token': refreshToken,
          'device_uuid': deviceUuid,
        },
        options: scoped(
          AuthScope.none,
          Options(
            connectTimeout: refreshConnectTimeout,
            receiveTimeout: refreshReceiveTimeout,
          ),
        ),
      ),
    );
    // Javobdagi `device.uuid` bo'lmasa ham, qurilma o'zgarmaydi
    return UserSession.fromJson(<String, Object?>{
      'device_uuid': deviceUuid,
      ...data,
    });
  }

  /// `POST /v1/auth/logout` (joriy sessiya tokeni bilan). [userSession] ([AuthSession.userSessionId]): only with the
  /// token of that session, never of the person who signed in since.
  Future<void> logout({int? userSession}) async {
    await _raw(
      () => _dio.post<Object?>(
        '/v1/auth/logout',
        options: Options(
          extra: <String, Object?>{userSessionExtraKey: ?userSession},
        ),
      ),
    );
  }

  Future<Map<String, Object?>> _send(
    Future<Response<Object?>> Function() call, {
    bool pairing = false,
    bool signIn = false,
  }) async {
    final Response<Object?> response = await _raw(
      call,
      pairing: pairing,
      signIn: signIn,
    );
    final Object? data = (response.data as Map<Object?, Object?>?)?['data'];
    if (data is! Map) {
      throw ApiException(
        message: "Server kutilmagan javob qaytardi.",
        statusCode: response.statusCode,
      );
    }
    return data.cast<String, Object?>();
  }

  Future<Response<Object?>> _raw(
    Future<Response<Object?>> Function() call, {
    bool pairing = false,
    bool signIn = false,
  }) async {
    try {
      return await call();
    } on DioException catch (e) {
      // M5 S5: a version below the minimum is refused at pairing with 426 and the download link; phase 7A: at a
      // phone sign-in too
      final Response<Object?>? r = e.response;
      if ((pairing || signIn) && r != null) {
        final AppOutdatedException? outdated = AppOutdatedException.tryFrom(
          r,
          cause: e,
        );
        if (outdated != null) throw outdated;
      }
      if (signIn && r != null) {
        final AccountSelectionRequiredException? choice =
            AccountSelectionRequiredException.tryFrom(r, cause: e);
        if (choice != null) throw choice;
      }
      throw ApiException.from(e);
    }
  }
}
