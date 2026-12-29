import 'package:dio/dio.dart' show RequestOptions;

import '../models/json.dart';
import '../models/sms_settings.dart' show maskPhone;
import 'fake_partner_server.dart';

/// What [FakePartnerServer] keeps of a branch: the whole numbers, which no answer of it shows.
class FakeBranchSms {
  bool enabled = true;
  final List<({int n, String phone, DateTime verifiedAt})> phones =
      <({int n, String phone, DateTime verifiedAt})>[];
}

class _Code {
  _Code(this.sentAt);
  final DateTime sentAt;
  int tries = 0;
}

/// `/partner/alert-settings*` of [FakePartnerServer] (docs/PHASE8_PLAN.md 6.8, "SMS va qo'shimcha raqam"). The code of
/// every SMS is [FakePartnerServer.code].
class FakeSmsSettings {
  FakeSmsSettings(this._server);

  final FakePartnerServer _server;
  final Map<int, FakeBranchSms> _branches = <int, FakeBranchSms>{};
  final Map<String, _Code> _codes = <String, _Code>{};

  /// The requests for a code by person and by number (`throttle:otp-send`).
  final Map<String, List<DateTime>> _asked = <String, List<DateTime>>{};
  final Map<int, List<DateTime>> _byStore = <int, List<DateTime>>{};

  static const int max = 2;
  static const Duration codeLife = Duration(minutes: 5);
  static const int codeTries = 5;
  static const int codesPerStoreDaily = 10;

  static const String _path = '/partner/alert-settings';

  FakeBranchSms of(int branch) =>
      _branches.putIfAbsent(branch, FakeBranchSms.new);

  /// A colleague added [phone], into the first free place.
  void add(int branch, String phone) {
    final FakeBranchSms s = of(branch);
    int n = 1;
    while (s.phones.any(
      (({int n, String phone, DateTime verifiedAt}) p) => p.n == n,
    )) {
      n++;
    }
    s.phones
      ..add((n: n, phone: phone, verifiedAt: _server.now))
      ..sort((a, b) => a.n.compareTo(b.n));
  }

  /// The minute between two codes is over (and the hour that has five), for the person and for the number.
  void passCodeMinute(int person, String phone) {
    _asked
      ..remove('user:$person')
      ..remove('phone:$phone');
  }

  /// `null`: not one of these routes.
  FakeResponse? answer(RequestOptions o, FakeStaff me, String path, Json body) {
    if (!path.startsWith(_path)) return null;
    final bool reads = o.method == 'GET';
    if (!me.permissions.contains(reads ? 'orders.manage' : 'settings.manage')) {
      return _fixture('error.403.forbidden');
    }
    final String step = path.substring(_path.length);
    final String? phone = stringOf(body['phone']);
    // The middleware counts before the request is looked at
    if (o.method == 'POST' && step == '/sms-phones') {
      final int wait = _wait(<String>['user:${me.id}', 'phone:$phone']);
      if (wait > 0) return _tooMany(wait);
    }
    final int? branch = intOf(
      reads || o.method == 'DELETE'
          ? o.uri.queryParameters['branch_id']
          : body['branch_id'],
    );
    if (branch == null ||
        o.method == 'POST' && !RegExp(r'^\+998\d{9}$').hasMatch(phone ?? '')) {
      return _fixture('error.422.validation');
    }
    if (_server.branches[branch]?.storeId != me.storeId ||
        !me.inBranch(branch)) {
      return _fixture('pause.start.404.not_found');
    }
    final FakeBranchSms s = of(branch);
    final RegExpMatch? place = RegExp(r'^/sms-phones/([1-9])$')
        .firstMatch(step);
    switch ('${o.method} $step') {
      case 'GET ':
        return _show(branch);
      case 'PUT ':
        if (body['sms_enabled'] is! bool) {
          return _fixture('error.422.validation');
        }
        s.enabled = body['sms_enabled']! as bool;
        return _show(branch);
      case 'POST /sms-phones':
        return _send(me.storeId, s, phone!);
      case 'POST /sms-phones/confirm':
        return _confirm(branch, s, phone!, stringOf(body['code']) ?? '');
      case _ when o.method == 'DELETE' && place != null:
        final int n = int.parse(place.group(1)!);
        s.phones.removeWhere((p) => p.n == n);
        return _show(branch);
    }
    return null;
  }

  FakeResponse _send(int store, FakeBranchSms s, String phone) {
    if (s.phones.any((p) => p.phone == phone)) {
      return _fixture('sms_phones.send.409.phone_exists');
    }
    if (s.phones.length >= max) {
      return _fixture('sms_phones.send.409.phone_limit');
    }
    final List<DateTime> day = _byStore.putIfAbsent(store, () => <DateTime>[])
      ..removeWhere(
        (DateTime t) => _server.now.difference(t) >= const Duration(days: 1),
      );
    if (day.length >= codesPerStoreDaily) {
      return _tooMany(
        const Duration(days: 1).inSeconds -
            _server.now.difference(day.first).inSeconds,
      );
    }
    day.add(_server.now);
    _codes[phone] = _Code(_server.now);
    return FakeResponse(200, <String, Object?>{
      'success': true,
      'message': 'OK',
      'data': <String, Object?>{
        'phone': maskPhone(phone),
        'expires_in': codeLife.inSeconds,
        'resend_in': 60,
      },
    });
  }

  FakeResponse _confirm(
    int branch,
    FakeBranchSms s,
    String phone,
    String code,
  ) {
    if (s.phones.any((p) => p.phone == phone)) return _show(branch);
    if (s.phones.length >= max) {
      return _fixture('sms_phones.confirm.409.phone_limit');
    }
    final _Code? sent = _codes[phone];
    if (sent == null ||
        sent.tries >= codeTries ||
        _server.now.difference(sent.sentAt) >= codeLife) {
      return _fixture('sms_phones.confirm.422.code_expired');
    }
    if (code != _server.code) {
      // The last try says at once that another code is needed
      return _fixture(
        ++sent.tries < codeTries
            ? 'sms_phones.confirm.422.code_invalid'
            : 'sms_phones.confirm.422.code_expired',
      );
    }
    _codes.remove(phone);
    add(branch, phone);
    return _show(branch);
  }

  FakeResponse _show(int branch) {
    final FakeBranchSms s = of(branch);
    return FakeResponse(200, <String, Object?>{
      'success': true,
      'message': 'OK',
      'data': <String, Object?>{
        'branch_id': branch,
        'sms_enabled': s.enabled,
        'sms_phones': <Json>[
          for (final p in s.phones)
            <String, Object?>{
              'n': p.n,
              'phone': maskPhone(p.phone),
              'verified_at': p.verifiedAt.toIso8601String(),
            },
        ],
        'max_sms_phones': max,
      },
    });
  }

  /// One request a minute and five an hour under each of [keys]; the seconds to wait, 0: go on.
  int _wait(List<String> keys) {
    int wait = 0;
    for (final String key in keys) {
      final List<DateTime> asked = _asked.putIfAbsent(key, () => <DateTime>[])
        ..removeWhere(
          (DateTime t) => _server.now.difference(t) >= const Duration(hours: 1),
        );
      if (asked.isEmpty) continue;
      final int last = 60 - _server.now.difference(asked.last).inSeconds;
      final int hour = asked.length < 5
          ? 0
          : 3600 - _server.now.difference(asked.first).inSeconds;
      for (final int left in <int>[last, hour]) {
        if (left > wait) wait = left;
      }
    }
    if (wait > 0) return wait;
    for (final String key in keys) {
      _asked[key]!.add(_server.now);
    }
    return 0;
  }

  FakeResponse _tooMany(int seconds) => FakeResponse(
    429,
    _server.fixtures.response('error.429.too_many_requests'),
    headers: <String, String>{'retry-after': '$seconds'},
  );

  FakeResponse _fixture(String name) => FakeResponse(
    _server.fixtures.status(name),
    _server.fixtures.response(name),
  );
}
