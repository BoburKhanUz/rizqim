/// The contract's code lists. Every list has `unknown`: a value a newer server adds is read as that, never thrown on;
/// the raw code stays in the model next to it.
library;

T _parse<T extends Enum>(
  List<T> values,
  String Function(T) code,
  Object? raw,
  T unknown,
) {
  if (raw is String) {
    for (final T v in values) {
      if (v != unknown && code(v) == raw) return v;
    }
  }
  return unknown;
}

/// What an alarm asks.
enum AlertKind {
  /// Accept or reject the order.
  accept('accept'),

  /// Paid online and accepted by the system: somebody must see it.
  seen('seen'),

  /// The screen offers to open the order; the server decides.
  unknown('');

  const AlertKind(this.code);
  final String code;
  static AlertKind parse(Object? raw) =>
      _parse(values, (AlertKind v) => v.code, raw, unknown);
}

enum AlertState {
  ringing('ringing'),
  acked('acked'),
  voided('void'),
  expired('expired'),
  unknown('');

  const AlertState(this.code);
  final String code;
  static AlertState parse(Object? raw) =>
      _parse(values, (AlertState v) => v.code, raw, unknown);
}

/// Where the customer's money goes back (docs/PHASE8_PLAN.md 5.6), the lightest first.
enum RefundRoute {
  none('none'),
  balance('balance'),
  providerAuto('provider_auto'),
  manual('manual'),
  storeOwn('store_own'),

  /// Treated as [manual]: somebody has to give the money back.
  unknown('');

  const RefundRoute(this.code);
  final String code;
  static RefundRoute parse(Object? raw) =>
      _parse(values, (RefundRoute v) => v.code, raw, unknown);
}

enum PartnerRole {
  owner('owner'),
  manager('manager'),
  unknown('');

  const PartnerRole(this.code);
  final String code;
  static PartnerRole parse(Object? raw) =>
      _parse(values, (PartnerRole v) => v.code, raw, unknown);
}

/// The permissions a screen of the app asks about (`permissions[]` of the bootstrap holds more).
enum PartnerPermission {
  ordersView('orders.view'),
  ordersManage('orders.manage'),
  ordersCancel('orders.cancel'),
  ordersAssignCourier('orders.assign_courier'),
  stoplistManage('stoplist.manage'),
  stockManage('stock.manage'),

  /// The pause and the working hours.
  branchesManage('branches.manage'),
  settingsManage('settings.manage'),
  reportsView('reports.view');

  const PartnerPermission(this.code);
  final String code;
}

/// `data.reason` of a refusal the app acts on. Every other one is [unknown] with its text in the message.
enum PartnerRefusal {
  /// 409: the order has another status than the person saw ([PartnerException.currentStatus]).
  stale('stale'),

  /// 409: nobody else would hear the alarms of [PartnerException.branches].
  lastListener('last_listener'),

  /// 422: an alarm of kind `accept` is answered by accepting or rejecting the order.
  decisionRequired('decision_required'),

  /// 403: the phone is not (any more) this account's: sign in again.
  deviceMismatch('device_mismatch'),
  partnerAppOff('partner_app_off'),
  roleNotSupported('role_not_supported'),
  staffSessionNotAllowed('staff_session_not_allowed'),
  forbidden('forbidden'),
  notFound('not_found'),
  courierRequired('courier_required'),
  posOrder('pos_order'),

  /// 409: the courier pays [PartnerException.cashDue] in first; nothing was done with the order.
  cashLimit('cash_limit'),

  /// 409: the courier's account is in use at this very moment; nothing was done, the same request may be sent again.
  busy('busy'),
  validation('validation'),

  // Managing (wave H2). 409: the branch is closed by hand already, it cannot be paused.
  branchNotOpen('branch_not_open'),

  /// 422, `until_close` only: the branch works round the clock.
  noClosingTime('no_closing_time'),

  /// 422, `until_close` only: the branch is outside its working hours.
  outsideHours('outside_hours'),

  /// 409: the branch has as many extra numbers as it may.
  phoneLimit('phone_limit'),
  phoneExists('phone_exists'),
  codeInvalid('code_invalid'),
  codeExpired('code_expired'),
  smsFailed('sms_failed'),

  // The phone sign-in
  staffAccountNotFound('staff_account_not_found'),
  platformAccount('platform_account'),
  selectionInvalid('selection_invalid'),
  unknown('');

  const PartnerRefusal(this.code);
  final String code;
  static PartnerRefusal parse(Object? raw) =>
      _parse(values, (PartnerRefusal v) => v.code, raw, unknown);
}
