part of 'fake_partner_server.dart';

/// A dish of a store's menu.
class FakeDish {
  FakeDish(this.id, this.storeId, this.name, this.variants);
  final int id;
  final int storeId;
  final String name;
  final List<FakeVariant> variants;
  bool batchTracked = false;

  /// The ingredients it cannot be made without, the extras of which one must be chosen, and the dishes a set is made of.
  final Set<int> needs = <int>{};
  final Set<int> oneOf = <int>{};
  final Set<int> parts = <int>{};
}

/// A size of a dish. The switches are those of the one branch the tests look at.
class FakeVariant {
  FakeVariant(this.id, this.name);
  final int id;
  final String name;
  bool isActive = true;
  String? hiddenReason;
  int sortOrder = 0;
}

class FakeStop {
  FakeStop({
    required this.id,
    required this.branchId,
    required this.type,
    required this.subjectId,
    required this.name,
    required this.createdAt,
  });
  final int id;
  final int branchId;
  final StopSubject type;
  final int subjectId;
  final String name;
  final DateTime createdAt;
  String? reason;
  DateTime? until;
  int? by;
}

/// The branches (hours, pauses) and the stop-list: `BranchController`, `StopListController`,
/// `BranchProductVariantController`, and docs/PHASE8_PLAN.md 6.8 for the pause.
extension FakePartnerBranches on FakePartnerServer {
  FakeDish addDish(
    String name, {
    int storeId = 7,
    List<String> variants = const <String>['Oddiy'],
    bool batchTracked = false,
  }) {
    final FakeDish d = FakeDish(100 + ++_serial, storeId, name, <FakeVariant>[
      for (final String v in variants) FakeVariant(100 + ++_serial, v),
    ])..batchTracked = batchTracked;
    return dishes[d.id] = d;
  }

  /// The till, the panel or a phone stops something; [name] of what is no dish and no size.
  FakeStop stop(
    StopSubject type,
    int subjectId, {
    int branchId = 12,
    String? name,
    String? reason,
    DateTime? until,
    int? by,
  }) {
    FakeStop? s;
    for (final FakeStop x in stops.values) {
      if (x.branchId == branchId &&
          x.type == type &&
          x.subjectId == subjectId) {
        s = x;
      }
    }
    s ??= FakeStop(
      id: 100 + ++_serial,
      branchId: branchId,
      type: type,
      subjectId: subjectId,
      name: name ?? _subjectName(type, subjectId) ?? '',
      createdAt: _now,
    );
    s
      ..reason = reason
      ..until = until
      ..by = by;
    stops[s.id] = s;
    _menuChanged(branchId);
    return s;
  }

  void _menuChanged(int branchId) {
    _rev++;
    final int storeId = branches[branchId]!.storeId;
    for (final FakePartnerLive l in _lives) {
      if (l.channel == 'private-store.$storeId' ||
          l.channel == 'private-branch.$branchId') {
        l.push(
          PartnerLiveEvent('menu.availability_changed', <String, Object?>{
            'store_id': storeId,
            'branch_id': branchId,
            'items': const <Object?>[],
            'rev': <String, Object?>{
              'store.$storeId': '$_rev',
              'branch.$branchId': '$_rev',
            },
          }),
        );
      }
    }
  }

  /// What the server ends by itself when the time is over.
  void _endTimedOnBranches() {
    for (final FakeStop s in stops.values.toList()) {
      if (s.until != null && !_now.isBefore(s.until!)) {
        stops.remove(s.id);
        _menuChanged(s.branchId);
      }
    }
    for (final FakeBranch b in branches.values) {
      final DateTime? until = b.pausedUntil;
      if (until != null && !_now.isBefore(until.add(pausesEndAfter))) {
        b
          ..pausedUntil = null
          ..status = 'active';
        _rev++;
      }
    }
  }

  String? _subjectName(StopSubject type, int id, [int? storeId]) {
    for (final FakeDish d in dishes.values) {
      if (storeId != null && d.storeId != storeId) continue;
      if (type == StopSubject.product && d.id == id) return d.name;
      for (final FakeVariant v in d.variants) {
        if (type == StopSubject.variant && v.id == id) return v.name;
      }
    }
    return null;
  }

  BranchHours _hoursOf(FakeBranch b) =>
      BranchHours(open: b.open, close: b.close);

  bool _isOpen(FakeBranch b) =>
      b.isActive && b.status == 'active' && !_hoursOf(b).isOutside(_now);

  Json _branchJson(FakeBranch b) => <String, Object?>{
    'id': b.id,
    'name': b.name,
    'phone': '+998712000001',
    'address': 'Chilonzor 9',
    'region_id': null,
    'district_id': null,
    'latitude': 41.311081,
    'longitude': 69.240562,
    'radius_km': 5,
    'status': b.status,
    'is_active': b.isActive,
    'working_hours': <String, Object?>{
      'open': _hoursOf(b).isAllDay ? null : b.open,
      'close': _hoursOf(b).isAllDay ? null : b.close,
      'all_day': _hoursOf(b).isAllDay,
      'overnight': _hoursOf(b).isOvernight,
      'timezone': 'Asia/Tashkent',
    },
    'is_open_now': _isOpen(b),
    'created_at': FakePartnerServer._seconds(_start),
    'updated_at': FakePartnerServer._seconds(_start),
    if (stores[b.storeId]!.appOn) 'pause': _pauseJson(b),
  };

  Json? _pauseJson(FakeBranch b) => b.pausedUntil == null
      ? null
      : <String, Object?>{'until': FakePartnerServer._ms(b.pausedUntil!)};

  /// `null`: not a route of the branches or the stop-list.
  FakeResponse? _branchRoute(
    RequestOptions o,
    FakeStaff me,
    String path,
    Json body,
  ) {
    if (path.startsWith('/owner/branches')) return _branches(o, me, path, body);
    if (path.startsWith('/owner/stop-list')) {
      return _stopList(o, me, path, body);
    }
    if (path == '/owner/branch-variants') return _branchMenu(o, me, body);
    return null;
  }

  FakeResponse _branches(
    RequestOptions o,
    FakeStaff me,
    String path,
    Json body,
  ) {
    final bool reads = me.permissions.intersection(const <String>{
      'branches.manage',
      'settings.manage',
      'orders.view',
      'menu.view',
      'staff.view',
      'reports.view',
    }).isNotEmpty;
    if (o.method == 'GET'
        ? !reads
        : !me.permissions.contains('branches.manage')) {
      return _forbidden;
    }
    if (path == '/owner/branches') {
      return _ok(<Json>[
        for (final FakeBranch b in branches.values)
          if (b.storeId == me.storeId && me.inBranch(b.id)) _branchJson(b),
      ], message: '');
    }
    final List<String> parts = path.split('/');
    final FakeBranch? b = branches[intOf(parts[3])];
    final bool pause = parts.length == 5 && parts[4] == 'pause';
    if (pause) {
      // Another branch of the store does not exist for a person of one branch
      return b == null || b.storeId != me.storeId || !me.inBranch(b.id)
          ? _fixture('pause.start.404.not_found')
          : _pause(o, b, body);
    }
    if (b == null || b.storeId != me.storeId) {
      return _refuse(404, 'Filial topilmadi.');
    }
    if (!me.inBranch(b.id)) return _forbidden;
    if (o.method == 'GET') return _ok(_branchJson(b), message: '');
    if (o.method != 'PATCH') return _refuse(405, 'Method not allowed.');
    final bool open = body.containsKey('open_time');
    if (open != body.containsKey('close_time') ||
        (body['open_time'] == null) != (body['close_time'] == null)) {
      return _invalid(
        'open_time',
        'Ochilish va yopilish vaqtini birga yuboring.',
      );
    }
    final RegExp time = RegExp(r'^([01]\d|2[0-3]):[0-5]\d$');
    for (final String field in const <String>['open_time', 'close_time']) {
      final String? v = stringOf(body[field]);
      if (v != null && !time.hasMatch(v)) {
        return _invalid(field, "Vaqt SS:DD ko'rinishida bo'lishi kerak.");
      }
    }
    if (open) {
      b
        ..open = stringOf(body['open_time'])
        ..close = stringOf(body['close_time']);
      _rev++;
    }
    return _ok(_branchJson(b), message: 'Filial saqlandi.');
  }

  FakeResponse _pause(RequestOptions o, FakeBranch b, Json body) {
    final DateTime? before = b.pausedUntil;
    if (o.method == 'DELETE') {
      if (before != null) {
        b
          ..pausedUntil = null
          ..status = 'active';
      }
    } else {
      final int? minutes = intOf(body['minutes']);
      final bool untilClose = body['until_close'] == true;
      if (untilClose == (minutes != null) ||
          (minutes != null &&
              !const <int>{15, 30, 60, 120}.contains(minutes))) {
        return _invalid('minutes', 'Pauza muddatini tanlang.');
      }
      if (before == null && (!b.isActive || b.status != 'active')) {
        return _fixture('pause.start.409.branch_not_open');
      }
      final BranchHours hours = _hoursOf(b);
      if (untilClose && hours.isAllDay) {
        return _fixture('pause.start.422.no_closing_time');
      }
      final DateTime? until = untilClose
          ? hours.closesAfter(_now)
          : _now.add(Duration(minutes: minutes!));
      if (until == null) return _fixture('pause.start.422.outside_hours');
      b
        ..pausedUntil = until
        ..status = 'temporarily_closed';
    }
    _rev++;
    return _ok(<String, Object?>{
      'branch_id': b.id,
      'status': b.status,
      'is_open_now': _isOpen(b),
      'pause': _pauseJson(b),
      'server_time': FakePartnerServer._ms(_now),
    });
  }

  /// The dishes that cannot be sold because of [s] (`StopCloses`), without the one it is about.
  List<int> _closes(FakeStop s) {
    final int storeId = branches[s.branchId]!.storeId;
    final List<FakeDish> menu = <FakeDish>[
      for (final FakeDish d in dishes.values)
        if (d.storeId == storeId) d,
    ];
    bool stopped(int modifier) => stops.values.any(
      (FakeStop x) =>
          x.branchId == s.branchId &&
          x.type == StopSubject.modifier &&
          x.subjectId == modifier,
    );
    final Set<int> gone = <int>{
      if (s.type == StopSubject.product) s.subjectId,
      for (final FakeDish d in menu)
        if (s.type == StopSubject.ingredient && d.needs.contains(s.subjectId) ||
            s.type == StopSubject.variant &&
                d.variants.any((FakeVariant v) => v.id == s.subjectId))
          d.id,
    };
    return <int>[
      for (final FakeDish d in menu)
        if (s.type == StopSubject.ingredient && gone.contains(d.id) ||
            s.type == StopSubject.modifier &&
                d.oneOf.contains(s.subjectId) &&
                d.oneOf.every(stopped) ||
            d.parts.any(gone.contains) && d.id != s.subjectId)
          d.id,
    ];
  }

  Json _stopJson(FakeStop s, {required bool names}) => <String, Object?>{
    'id': s.id,
    'branch_id': s.branchId,
    'type': s.type.code,
    'subject_id': s.subjectId,
    'subject_uuid':
        '00000000-0000-4000-8000-${'${s.subjectId}'.padLeft(12, '0')}',
    'name': s.name,
    'reason': s.reason,
    'until': s.until == null ? null : isoUtc(s.until!),
    'created_by': s.by,
    'created_by_name': names ? staff[s.by]?.name : null,
    'created_at': isoUtc(s.createdAt),
    if (stores[branches[s.branchId]!.storeId]!.appOn)
      'closes': <String, Object?>{
        'products': _closes(s),
        'variants': const <int>[],
      },
  };

  /// The branch a request is about, or why not.
  (FakeBranch?, FakeResponse?) _branchFor(FakeStaff me, Object? asked) {
    final int? id = intOf(asked) ?? me.branchId;
    if (id == null) {
      return (null, _refuse(422, 'Filialni tanlang (branch_id).'));
    }
    final FakeBranch? b = branches[id];
    if (b == null || b.storeId != me.storeId) {
      return (null, _refuse(404, 'Filial topilmadi.'));
    }
    return me.inBranch(id) ? (b, null) : (null, _forbidden);
  }

  FakeResponse _stopList(
    RequestOptions o,
    FakeStaff me,
    String path,
    Json body,
  ) {
    final bool manages = me.permissions.contains('stoplist.manage');
    if (!manages &&
        !(o.method == 'GET' && me.permissions.contains('menu.view'))) {
      return _forbidden;
    }
    if (o.method == 'DELETE') {
      final FakeStop? s = stops[intOf(path.split('/').last)];
      if (s == null || branches[s.branchId]!.storeId != me.storeId) {
        return _refuse(404, 'Stop-list yozuvi topilmadi.');
      }
      if (!me.inBranch(s.branchId)) return _forbidden;
      stops.remove(s.id);
      _menuChanged(s.branchId);
      return _ok(null, message: 'Stop-listdan olib tashlandi.');
    }
    final (FakeBranch? b, FakeResponse? no) = _branchFor(
      me,
      o.method == 'GET'
          ? o.uri.queryParameters['branch_id']
          : body['branch_id'],
    );
    if (b == null) return no!;
    if (o.method == 'GET') {
      return _ok(<String, Object?>{
        'branch_id': b.id,
        'entries': <Json>[
          for (final FakeStop s in <FakeStop>[
            ...stops.values,
          ]..sort((FakeStop x, FakeStop y) => y.id - x.id))
            if (s.branchId == b.id) _stopJson(s, names: manages),
        ],
      }, message: '');
    }
    final StopSubject type = StopSubject.parse(body['type']);
    final int id = intOf(body['id']) ?? 0;
    if (_subjectName(type, id, me.storeId) == null) {
      return _invalid(
        'id',
        "Bu do'konda bunday mahsulot, variant yoki modifikator yo'q.",
      );
    }
    final DateTime? until = timeOf(body['until']);
    if (until != null && !until.isAfter(_now)) {
      return _invalid('until', "Tugash vaqti kelajakda bo'lishi kerak.");
    }
    final FakeStop s = stop(
      type,
      id,
      branchId: b.id,
      reason: stringOf(body['reason']),
      until: until,
      by: me.id,
    );
    return FakeResponse(201, <String, Object?>{
      'success': true,
      'message': "Stop-listga qo'shildi.",
      'data': _stopJson(s, names: true),
    });
  }

  FakeResponse _branchMenu(RequestOptions o, FakeStaff me, Json body) {
    final bool may = me.permissions.intersection(<String>{
      'stoplist.manage',
      'menu.manage',
      if (o.method == 'GET') 'menu.view',
    }).isNotEmpty;
    if (!may) return _forbidden;
    final (FakeBranch? b, FakeResponse? no) = _branchFor(
      me,
      o.method == 'GET'
          ? o.uri.queryParameters['branch_id']
          : body['branch_id'],
    );
    if (b == null) return no!;
    if (o.method == 'GET') {
      return _ok(<Json>[
        for (final FakeDish d in dishes.values)
          if (d.storeId == me.storeId)
            <String, Object?>{
              'product_id': d.id,
              'name': d.name,
              'description': null,
              'image_url': null,
              'batch_tracked': d.batchTracked,
              'variants': <Json>[
                for (final FakeVariant v in d.variants)
                  <String, Object?>{
                    'variant_id': v.id,
                    'variant_uuid':
                        '00000000-0000-4000-9000-${'${v.id}'.padLeft(12, '0')}',
                    'name': v.name,
                    'price': '50000.00',
                    'is_active': v.isActive,
                    'hidden_reason': v.hiddenReason,
                    'sort_order': v.sortOrder,
                  },
              ],
            },
      ], message: '');
    }
    for (final FakeVariant v
        in dishes[intOf(body['product_id'])]?.variants ??
            const <FakeVariant>[]) {
      if (v.id != intOf(body['product_variant_id'])) continue;
      final bool on = boolOf(body['is_active']);
      v
        ..isActive = on
        ..hiddenReason = on ? null : stringOf(body['hidden_reason'])
        ..sortOrder = intOf(body['sort_order']) ?? 0;
      _menuChanged(b.id);
      return _ok(<String, Object?>{
        'id': v.id,
        'branch_id': b.id,
        'variant_id': v.id,
        'is_active': on,
      }, message: 'Filialdagi holati saqlandi.');
    }
    return _refuse(404, 'Mahsulot topilmadi.');
  }
}
