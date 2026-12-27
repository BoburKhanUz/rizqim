import 'enums.dart';
import 'json.dart';

/// A branch the person works in.
class PartnerBranch {
  const PartnerBranch({
    required this.id,
    required this.name,
    required this.status,
    required this.alertReady,
  });

  factory PartnerBranch.fromJson(Json j) => PartnerBranch(
    id: intOf(j['id']) ?? 0,
    name: stringOf(j['name']) ?? '',
    status: stringOf(j['status']) ?? '',
    alertReady: boolOf(j['alert_ready']),
  );

  final int id;
  final String name;

  /// `active`, `temporarily_closed`, ... as the server names it.
  final String status;

  /// `false`: a new order there rings on no phone where the test alarm was heard.
  final bool alertReady;

  bool get isActive => status == 'active';
}

/// Another store of the same person whose alarms ring on this phone too.
class LinkedStoreInfo {
  const LinkedStoreInfo(this.id, this.name);
  final int id;
  final String name;
}

/// The versions of the app (`app`).
class AppVersions {
  const AppVersions({this.minBuild, this.latestBuild, this.updateUrl});
  final int? minBuild;
  final int? latestBuild;
  final String? updateUrl;
}

/// `GET /staff/app/bootstrap`.
class Bootstrap {
  const Bootstrap({
    required this.userId,
    required this.userName,
    required this.role,
    required this.roleCode,
    required this.branchId,
    required this.storeId,
    required this.storeName,
    required this.timezone,
    required this.branches,
    required this.linkedStores,
    required this.permissions,
    required this.courierApp,
    required this.alertReady,
    required this.awayUntil,
    required this.app,
    required this.serverTime,
  });

  factory Bootstrap.fromJson(Json j) {
    final Json user = jsonOf(j['user']) ?? const <String, Object?>{};
    final Json store = jsonOf(j['store']) ?? const <String, Object?>{};
    final Json alert = jsonOf(j['alert']) ?? const <String, Object?>{};
    final Json app = jsonOf(j['app']) ?? const <String, Object?>{};
    return Bootstrap(
      userId: intOf(user['id']) ?? 0,
      userName: stringOf(user['name']) ?? '',
      role: PartnerRole.parse(user['role']),
      roleCode: stringOf(user['role']) ?? '',
      branchId: intOf(user['branch_id']),
      storeId: intOf(store['id']) ?? 0,
      storeName: stringOf(store['name']) ?? '',
      timezone: stringOf(store['timezone']) ?? 'Asia/Tashkent',
      branches: List<PartnerBranch>.unmodifiable(<PartnerBranch>[
        for (final Json b in jsonListOf(j['branches']))
          PartnerBranch.fromJson(b),
      ]),
      linkedStores: List<LinkedStoreInfo>.unmodifiable(<LinkedStoreInfo>[
        for (final Json s in jsonListOf(j['linked_stores']))
          LinkedStoreInfo(intOf(s['id']) ?? 0, stringOf(s['name']) ?? ''),
      ]),
      permissions: Set<String>.unmodifiable(stringsOf(j['permissions'])),
      courierApp: boolOf(jsonOf(j['features'])?['courier_app']),
      alertReady: boolOf(alert['ready']),
      awayUntil: timeOf(alert['away_until']),
      app: AppVersions(
        minBuild: intOf(app['min_build']),
        latestBuild: intOf(app['latest_build']),
        updateUrl: stringOf(app['update_url']),
      ),
      serverTime: timeOf(j['server_time']),
    );
  }

  final int userId;
  final String userName;
  final PartnerRole role;
  final String roleCode;

  /// `null`: the person works in every branch.
  final int? branchId;
  final int storeId;
  final String storeName;
  final String timezone;
  final List<PartnerBranch> branches;
  final List<LinkedStoreInfo> linkedStores;
  final Set<String> permissions;

  /// The store's couriers work with the courier app.
  final bool courierApp;

  /// The alarm was heard on THIS phone.
  final bool alertReady;

  /// "Not at work" until then.
  final DateTime? awayUntil;
  final AppVersions app;
  final DateTime? serverTime;

  bool can(PartnerPermission p) => permissions.contains(p.code);

  /// Open branches where a new order rings on no ready phone: the warning of 4.5.
  List<PartnerBranch> get silentBranches => <PartnerBranch>[
    for (final PartnerBranch b in branches)
      if (b.isActive && !b.alertReady) b,
  ];

  // No name in a log
  @override
  String toString() => 'Bootstrap(user $userId, store $storeId)';
}
