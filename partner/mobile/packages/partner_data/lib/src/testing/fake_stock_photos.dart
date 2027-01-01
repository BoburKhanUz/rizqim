import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart' show RequestOptions;

import '../models/json.dart';
import '../stock/decimals.dart';
import 'fake_partner_server.dart';
import 'name_key.dart';

/// An ingredient of a store; [unit]: kg, l or piece. [price]: what one unit costs, `null` before the first receipt.
class FakeIngredient {
  FakeIngredient(this.id, this.storeId, this.name, this.unit, {this.price});

  final int id;
  final int storeId;
  final String name;
  String unit;
  String? price;
  bool archived = false;
}

/// What a photo turns out to have on it. [lines] are the server's own, without `key` and `photo`.
class FakePaper {
  const FakePaper(this.lines, {this.head = const <String, Object?>{}})
    : failure = null;

  /// [failure]: `unreadable` or `unavailable`.
  const FakePaper.failed(String this.failure)
    : lines = const <Json>[],
      head = const <String, Object?>{};

  final List<Json> lines;

  /// `number`, `date`, `supplier`, `total`.
  final Json head;
  final String? failure;
}

class _Photo {
  _Photo(this.id, this.jpeg, this.size, this.paper);
  final int id;
  final Uint8List jpeg;
  final ({int w, int h}) size;
  final FakePaper paper;
  bool read = false;
}

class _Import {
  _Import(this.id, this.branchId, this.by, this.createdAt);
  final int id;
  final int branchId;
  final FakeStaff by;
  final DateTime createdAt;
  final Map<int, _Photo> photos = <int, _Photo>{};

  /// `applied` or `discarded`.
  String? closed;
  Json? result;
}

/// `/owner/stock/imports*`, the receipts and the ingredients of [FakePartnerServer], and `GET /features`
/// (docs/STOCK_PHOTO.md). Like the server's own fake reader it takes an upright photo for the invoice № 418 and a wide
/// one for the market list, unless [next] says what comes; `partner/mobile/tool/server-check.sh` compares the two.
class FakeStockPhotos {
  FakeStockPhotos(this._server);

  final FakePartnerServer _server;
  int _serial = 0;
  final Map<int, _Import> _imports = <int, _Import>{};
  final Map<String, Json> _starts = <String, Json>{};
  final List<Json> _receipts = <Json>[];

  /// By person, branch and ingredient: what they typed last, all that somebody is compared with who sees no costs.
  final Map<(int, int, int), String> _typed = <(int, int, int), String>{};
  final Map<int, FakeIngredient> ingredients = <int, FakeIngredient>{};

  /// What the next photos have on them.
  final List<FakePaper> next = <FakePaper>[];

  /// A photo is read by the time it is asked about again. Off: when [finish] is called.
  bool readsAtOnce = true;
  bool subscriptionLocked = false;
  static const int perDay = 10;

  /// Of one photo, and of one stock-in.
  static const int linesMax = 100;

  static const String _path = '/owner/stock/imports';

  FakeIngredient addIngredient(
    String name,
    String unit, {
    String? price,
    int storeId = 7,
  }) {
    final FakeIngredient i = FakeIngredient(
      ++_serial,
      storeId,
      name,
      unit,
      price: price,
    );
    return ingredients[i.id] = i;
  }

  /// The ingredients of the two papers.
  void stockUp({int storeId = 7}) {
    for (final (String name, String unit, String price)
        in const <(String, String, String)>[
          ("Go'sht (mol, suyaksiz)", 'kg', '95000'),
          ('Guruch (lazer)', 'kg', '17500'),
          ("O'simlik yog'i", 'l', '16800'),
          ('Piyoz', 'kg', '3900'),
          ('Sabzi', 'kg', '5000'),
          ('Un (oliy nav)', 'kg', '6100'),
        ]) {
      addIngredient(name, unit, price: price, storeId: storeId);
    }
  }

  /// The reading of every photo under way is over.
  void finish() {
    for (final _Import i in _imports.values) {
      for (final _Photo p in i.photos.values) {
        p.read = true;
      }
    }
  }

  List<Json> get receipts => List<Json>.unmodifiable(_receipts);

  /// The import the person has open in the branch.
  int? openOf(int staffId, int branch) =>
      _open(_server.staff[staffId]!, branch)?.id;

  /// Photo [n] gives [paper] now: somebody took it again on another phone.
  void retake(int import, int n, FakePaper paper) {
    final _Photo old = _imports[import]!.photos[n]!;
    _imports[import]!.photos[n] = _Photo(++_serial, old.jpeg, old.size, paper)
      ..read = true;
  }

  /// Somebody else threw it away.
  void throwAway(int import) => _imports[import]!.closed = 'discarded';

  /// A stock-in written by hand; [lines]: ingredient, quantity, sum.
  Json addReceipt(
    List<(FakeIngredient, String, String?)> lines, {
    int branch = 12,
    String? by,
    String? number,
    String? date,
    String? supplier,
    bool voided = false,
  }) {
    final Json r = <String, Object?>{
      'uuid':
          '01a2cf5f-0000-7000-8000-${(++_serial).toString().padLeft(12, '0')}',
      'branch_id': branch,
      'received_at': isoUtc(_server.now),
      'note': null,
      'created_by_name': by,
      'cash_movement_uuid': null,
      'cash_movement_category': null,
      'voided_at': voided ? isoUtc(_server.now) : null,
      'voided_by_name': voided ? by : null,
      'void_reason': voided ? 'Xato kiritilgan' : null,
      'document_number': number,
      'document_date': date,
      'supplier': supplier,
      'lines': <Json>[
        for (final (FakeIngredient i, String quantity, String? amount) in lines)
          <String, Object?>{
            'ingredient_id': i.id,
            'name': i.name,
            'base_unit': i.unit,
            'quantity': _fixed(quantity, 6),
            'amount': amount == null ? null : _fixed(amount, 2),
            'unit_cost': amount == null
                ? null
                : _fixed(Decimals.over(amount, quantity) ?? '0', 4),
          },
      ],
      'total_amount': _fixed(
        _sum(<String?>[for (final (_, _, String? amount) in lines) amount]),
        2,
      ),
    };
    _receipts.insert(0, r);
    return r;
  }

  // --- the answers --------------------------------------------------------------------------------------------------

  /// `null`: not one of these routes.
  FakeResponse? answer(
    RequestOptions o,
    FakeStaff me,
    String path,
    Json body,
    List<(String, Uint8List)> files,
  ) {
    final FakeStore store = _server.stores[me.storeId]!;
    if (path == '/features') {
      // A flag of a store that is off is not named
      return FakeResponse(200, <String, Object?>{
        'success': true,
        'data': <String, Object?>{
          'features': <String, Object?>{
            'new-checkout-copy': false,
            if (store.stockPhoto) 'stock_photo': true,
          },
        },
      });
    }
    if (!path.startsWith('/owner/stock/')) return null;
    if (!me.permissions.contains('stock.manage')) {
      return _refuse(403, 'Ruxsat etilmagan');
    }
    final bool money = _seesMoney(me);
    final int? branch =
        me.branchId ??
        intOf(body['branch_id'] ?? o.uri.queryParameters['branch_id']);
    if (path == '/owner/stock/balances') {
      return _balances(me, branch, money: money);
    }
    if (path.startsWith('/owner/stock/receipts')) {
      return _receiptsOf(o, me, path, branch, money: money);
    }
    if (!path.startsWith(_path)) return null;
    if (!store.stockPhoto) {
      return _refuse(
        403,
        'Kirimni rasmdan kiritish restoraningiz uchun yoqilmagan.',
        reason: 'stock_photo_off',
      );
    }
    final String rest = path.substring(_path.length);
    if (o.method == 'POST' && rest.isEmpty) return _start(o, me, branch, files);
    if (rest == '/open') {
      final _Import? open = branch == null ? null : _open(me, branch);
      return _ok(open == null ? null : _show(open, me));
    }
    final List<String> at = rest.split('/');
    final _Import? i = _imports[int.tryParse(at.elementAtOrNull(1) ?? '')];
    if (i == null ||
        i.by.storeId != me.storeId ||
        !me.inBranch(i.branchId) ||
        !money && i.by.id != me.id) {
      return _refuse(404, "Ro'yxat topilmadi.");
    }
    final int? n = int.tryParse(at.elementAtOrNull(3) ?? '');
    return switch ((o.method, at.elementAtOrNull(2))) {
      ('GET', null) => _ok(_show(i, me)),
      ('DELETE', null) => _discard(i, me),
      ('POST', 'apply') => _apply(i, me, body),
      ('GET', 'photos') =>
        i.closed == 'discarded' || i.photos[n] == null
            ? _refuse(404, 'Rasm topilmadi.')
            : FakeResponse(200, i.photos[n]!.jpeg),
      ('POST', 'photos') => _replace(i, me, n!, files),
      ('DELETE', 'photos') => _leaveOut(i, me, n!),
      _ => _refuse(404, 'Topilmadi.'),
    };
  }

  FakeResponse _start(
    RequestOptions o,
    FakeStaff me,
    int? branch,
    List<(String, Uint8List)> files,
  ) {
    if (subscriptionLocked) return _locked;
    final String? key = o.headers['Idempotency-Key'] as String?;
    final Json? before = _starts['${me.id} $key'];
    // The middleware answers with what it answered then
    if (before != null) return _ok(before, status: 201);
    if (branch == null ||
        _server.branches[branch]?.storeId != me.storeId ||
        files.isEmpty ||
        files.length > 4) {
      return _invalid(<String, String>{'photos': "Qog'oz rasmini tanlang."});
    }
    final int today = _imports.values
        .where((_Import i) => i.by.storeId == me.storeId)
        .length;
    if (today >= perDay) {
      return _refuse(
        429,
        "Bugun kirim $perDay marta rasmdan kiritildi. Ertaga yana mumkin, hozir kirimni qo'lda yozing.",
        reason: 'stock_photo_limit',
      );
    }
    for (final (int n, (String, Uint8List) file) in files.indexed) {
      if (files.take(n).any(((String, Uint8List) f) => _same(f.$2, file.$2))) {
        return _invalid(<String, String>{'photos.$n': _twice});
      }
    }
    final _Import? old = _open(me, branch);
    old?.closed = 'discarded';
    final _Import i = _Import(++_serial, branch, me, _server.now);
    for (final (int n, (String, Uint8List) file) in files.indexed) {
      i.photos[n + 1] = _photo(file.$2);
    }
    _imports[i.id] = i;
    final Json shown = _show(i, me, now: true);
    if (key != null) _starts['${me.id} $key'] = shown;
    return _ok(shown, status: 201);
  }

  _Photo _photo(Uint8List jpeg) {
    final ({int w, int h}) size = _sizeOf(jpeg);
    final FakePaper paper = next.isNotEmpty
        ? next.removeAt(0)
        : size.w < 300
        ? const FakePaper.failed('unreadable')
        : size.w > size.h
        ? marketList
        : invoice;
    return _Photo(++_serial, jpeg, size, paper);
  }

  FakeResponse _replace(
    _Import i,
    FakeStaff me,
    int n,
    List<(String, Uint8List)> files,
  ) {
    if (subscriptionLocked) return _locked;
    if (i.closed != null) return _closed;
    if (i.photos[n] == null) return _refuse(404, 'Rasm topilmadi.');
    final Uint8List jpeg = files.single.$2;
    if (i.photos.entries.any(
      (MapEntry<int, _Photo> p) => p.key != n && _same(p.value.jpeg, jpeg),
    )) {
      return _invalid(<String, String>{'photo': _twice});
    }
    i.photos[n] = _photo(jpeg);
    return _ok(_show(i, me, now: true));
  }

  FakeResponse _leaveOut(_Import i, FakeStaff me, int n) {
    if (i.closed != null) return _closed;
    if (i.photos[n] == null) return _refuse(404, 'Rasm topilmadi.');
    if (i.photos.length == 1) {
      return _refuse(
        409,
        'Bu oxirgi rasm. Uni boshqasiga almashtiring yoki hammasini bekor '
        'qiling.',
        reason: 'stock_import_last_photo',
      );
    }
    i.photos.remove(n);
    return _ok(_show(i, me));
  }

  FakeResponse _discard(_Import i, FakeStaff me) {
    if (i.by.id != me.id) {
      return _refuse(
        403,
        "Bu ro'yxatni boshqa xodim boshlagan, uni faqat o'zi bekor qila "
        'oladi.',
        reason: 'stock_import_not_yours',
      );
    }
    if (i.closed != null) return _closed;
    i.closed = 'discarded';
    return _ok(_show(i, me));
  }

  // --- an import ----------------------------------------------------------------------------------------------------

  _Import? _open(FakeStaff me, int branch) {
    for (final _Import i in _imports.values) {
      if (i.by.id == me.id && i.branchId == branch && i.closed == null) {
        return i;
      }
    }
    return null;
  }

  /// [now]: the answer to the request that brought the photos, before one of them could be read.
  Json _show(_Import i, FakeStaff me, {bool now = false}) {
    if (!now && readsAtOnce) {
      for (final _Photo p in i.photos.values) {
        p.read = true;
      }
    }
    final List<_Photo> read = <_Photo>[
      for (final _Photo p in i.photos.values)
        if (p.read && p.paper.failure == null) p,
    ];
    final List<Json> lines = i.closed != null ? <Json>[] : _lines(i, me);
    final Json head = <String, Object?>{
      for (final String f in const <String>[
        'number', 'date', 'supplier', 'total', //
      ])
        f: read.map((_Photo p) => p.paper.head[f]).nonNulls.firstOrNull,
    };
    return <String, Object?>{
      'id': i.id,
      'status':
          i.closed ??
          (i.photos.values.any((_Photo p) => !p.read)
              ? 'reading'
              : read.isEmpty
              ? 'failed'
              : 'ready'),
      'branch_id': i.branchId,
      'created_at': '${isoUtc(i.createdAt).substring(0, 19)}Z',
      'sees_money': _seesMoney(me),
      'photos': <Json>[
        for (final MapEntry<int, _Photo> p in i.photos.entries)
          <String, Object?>{
            'n': p.key,
            'status': !p.value.read
                ? 'reading'
                : p.value.paper.failure == null
                ? 'done'
                : 'failed',
            'reason': p.value.read ? p.value.paper.failure : null,
            'lines': p.value.read ? _taken(p.value).length : 0,
            'width': p.value.size.w,
            'height': p.value.size.h,
          },
      ],
      'paper': head,
      'total': _fixed(
        _sum(<String?>[for (final Json l in lines) stringOf(l['amount'])]),
        2,
      ),
      'same_as': i.closed != null || head['number'] == null
          ? null
          : _sameAs(i, stringOf(head['number'])),
      'lines': lines,
      'lines_max': linesMax,
      'lines_cut': i.closed != null
          ? 0
          : read.fold<int>(
              0,
              (int cut, _Photo p) =>
                  cut + p.paper.lines.length - _taken(p).length,
            ),
      'result': i.result,
    };
  }

  static Iterable<Json> _taken(_Photo p) => p.paper.lines.take(linesMax);

  List<Json> _lines(_Import i, FakeStaff me) => <Json>[
    for (final MapEntry<int, _Photo> p in i.photos.entries)
      if (p.value.read)
        for (final (int at, Json l) in _taken(p.value).indexed)
          _line(i, me, l, '${p.value.id}-${at + 1}', p.key),
  ];

  /// The names of the store's own ingredients are found again, and what follows from their last prices.
  Json _line(_Import i, FakeStaff me, Json line, String key, int photo) {
    final Json l = <String, Object?>{'key': key, 'photo': photo, ...line};
    final FakeIngredient? ours = _named(
      i.by.storeId,
      stringOf(jsonOf(l['new'])?['name']) ?? '',
    );
    final String? known = ours == null ? null : _known(ours, me, i.branchId);
    final List<String> marks = stringsOf(l['marks']);
    if (known == null && marks.contains('pack_from_price')) {
      // Without a price nobody can tell how much the sack holds
      l
        ..['marks'] = <String>[...marks]
        ..remove('pack_from_price')
        ..['options'] = const <Json>[]
        ..['quantity'] = null
        ..['unit_price'] = null
        ..['ask'] = 'pack'
        ..['pack'] = <String, Object?>{...jsonOf(l['pack'])!, 'each': null};
    }
    if (known != null &&
        l['unit_price'] != null &&
        _jumps(known, '${l['unit_price']}')) {
      l['marks'] = <String>[...marks, 'price'];
    }
    if (ours != null) {
      l
        ..['ingredient'] = <String, Object?>{'id': ours.id, 'name': ours.name}
        ..['new'] = null
        ..['units'] = <Json>[
          for (final Json u in jsonListOf(l['units']))
            if (_base('${u['unit']}') != 'l' || ours.unit == 'l')
              <String, Object?>{
                ...u,
                'each': _base('${u['unit']}') == ours.unit ? '1' : null,
              },
        ]
        ..['last_price'] = _seesMoney(me) ? ours.price : null;
    }
    return l;
  }

  Json? _sameAs(_Import i, String? number) {
    for (final Json r in _receipts) {
      if (number != null &&
          r['document_number'] == number &&
          r['voided_at'] == null &&
          _server.branches[r['branch_id']]?.storeId == i.by.storeId) {
        return <String, Object?>{
          'uuid': r['uuid'],
          'received_at': r['received_at'],
          'created_by': r['created_by_name'],
        };
      }
    }
    return null;
  }

  // --- into the stock -----------------------------------------------------------------------------------------------

  FakeResponse _apply(_Import i, FakeStaff me, Json body) {
    if (i.result case final Json first) {
      return _ok(<String, Object?>{
        ...first,
        'already': true,
      }, message: 'Bu kirim avval saqlangan.');
    }
    final List<Json> sent = jsonListOf(body['lines']);
    if (sent.isEmpty) {
      return _invalid(<String, String>{
        'lines': 'Kamida bitta masalliq qoldiring.',
      });
    }
    if (sent.length > linesMax) {
      return _invalid(<String, String>{
        'lines': "Bitta kirimda ko'pi bilan $linesMax ta qator bo'ladi.",
      });
    }
    if (i.closed != null) return _closed;
    if (i.photos.values.any((_Photo p) => !p.read)) {
      return _refuse(
        409,
        "Rasmlar hali o'qilmoqda. Tugashini kuting yoki o'qilmayotgan rasmni "
        'olib tashlang.',
        reason: 'stock_import_reading',
      );
    }
    final Map<String, Json> shown = <String, Json>{
      for (final Json l in _lines(i, me)) '${l['key']}': l,
    };
    final List<(FakeIngredient?, Json, String)> rows =
        <(FakeIngredient?, Json, String)>[];
    for (final (int n, Json l) in sent.indexed) {
      FakeResponse wrong(String field, String message) =>
          _invalid(<String, String>{'lines.$n.$field': message});
      final Json? line = shown[l['key']];
      if (line == null) {
        return wrong('key', "Bu qator rasmda yo'q. Sahifani yangilang.");
      }
      final Json? made = jsonOf(l['new']);
      final FakeIngredient? ours = made == null
          ? ingredients[intOf(l['ingredient_id'])]
          : _named(me.storeId, stringOf(made['name']) ?? '');
      if (ours == null && made == null) {
        return wrong('ingredient_id', 'Masalliqni tanlang.');
      }
      if (line['leave_out'] == 'free' &&
          l['amount'] == null &&
          l['free'] != true) {
        return wrong(
          'amount',
          "Qog'ozda narxi 0. Summasini yozing yoki tekinga kelgan bo'lsa, "
              'shuni belgilang.',
        );
      }
      final String unit = '${l['unit']}';
      final String base = ours?.unit ?? '${made!['base_unit']}';
      final String quantity = '${l['quantity']}';
      final String? each = stringOf(l['pack_each']);
      if (_base(unit) != base && each == null) {
        return wrong('pack_each', '1 $unit qancha kelishini yozing.');
      }
      final String? stock = _base(unit) == base
          ? quantity
          : base == 'piece'
          ? Decimals.over(quantity, each!)
          : Decimals.times(quantity, each!);
      if (!Decimals.isMore(stock)) {
        return wrong('quantity', 'Qancha kelganini yozing.');
      }
      final BigInt has = Decimals.parse(stock)!;
      final BigInt? saw = Decimals.parse(stringOf(l['stock_quantity']));
      if (saw != null && (has - saw).abs() * BigInt.from(200) > has) {
        return wrong(
          'quantity',
          'Miqdor ekrandagidan boshqacha chiqdi. Sahifani yangilang.',
        );
      }
      rows.add((ours, l, stock!));
    }
    final Json paper = jsonOf(body['paper']) ?? <String, Object?>{};
    final Json? same = _sameAs(i, stringOf(paper['number']));
    if (same != null && same['uuid'] != body['seen_same_as']) {
      final DateTime at = timeOf(same['received_at'])!
          .add(const Duration(hours: 5));
      String two(int x) => '$x'.padLeft(2, '0');
      return _refuse(
        409,
        "Bu qog'oz omborga kirim qilib bo'lingan (${two(at.day)}."
        '${two(at.month)}.${at.year} ${two(at.hour)}:${two(at.minute)}'
        "${same['created_by'] == null ? '' : ', ${same['created_by']}'}). "
        "Baribir yana kirim qilish kerak bo'lsa, yana bir marta bosing.",
        reason: 'same_paper',
        data: <String, Object?>{'same_as': same},
      );
    }
    final List<String> seen = stringsOf(body['seen_jumps']);
    final List<Json> jumps = <Json>[
      for (final (FakeIngredient? ours, Json l, String stock) in rows)
        if (ours != null && l['amount'] != null && !seen.contains(l['key']))
          if ((
                _known(ours, me, i.branchId),
                Decimals.over('${l['amount']}', stock),
              )
              case (final String known, final String now)
              when _jumps(known, now))
            <String, Object?>{
              'key': l['key'],
              'ingredient_id': ours.id,
              'name': ours.name,
              if (_seesMoney(me)) ...<String, Object?>{
                'current_price': _fixed(known, 4),
                'new_price': _fixed(now, 4),
              },
            },
    ];
    if (jumps.isNotEmpty) {
      return _refuse(
        409,
        "${jumps.map((Json j) => j['name']).toSet().join(', ')}: narx "
        'odatdagidan keskin farq qilyapti. Miqdor va summani tekshiring; '
        "to'g'ri bo'lsa, yana bir marta bosing.",
        reason: 'price_jump',
        data: <String, Object?>{'lines': jumps},
      );
    }
    int created = 0;
    final Json receipt = addReceipt(
      <(FakeIngredient, String, String?)>[
        for (final (FakeIngredient? ours, Json l, String stock) in rows)
          (
            ours ??
                () {
                  created++;
                  final Json made = jsonOf(l['new'])!;
                  return addIngredient(
                    '${made['name']}',
                    '${made['base_unit']}',
                    storeId: me.storeId,
                  );
                }(),
            stock,
            stringOf(l['amount']),
          ),
      ],
      branch: i.branchId,
      by: me.name,
      number: stringOf(paper['number']),
      date: stringOf(paper['date']),
      supplier: stringOf(paper['supplier']),
    );
    for (final Json l in jsonListOf(receipt['lines'])) {
      if (l['amount'] == null) continue;
      final FakeIngredient one = ingredients[intOf(l['ingredient_id'])]!;
      final String now = Decimals.over('${l['amount']}', '${l['quantity']}')!;
      _typed[(me.id, i.branchId, one.id)] = now;
      // A price far from the one in force, of somebody who is shown none, is not taken over
      if (_seesMoney(me) || one.price == null || !_jumps(one.price!, now)) {
        one.price = now;
      }
    }
    i
      ..closed = 'applied'
      ..result = <String, Object?>{
        'receipt_uuid': receipt['uuid'],
        'lines': rows.length,
        'created': created,
        'total': receipt['total_amount'],
      };
    return _ok(<String, Object?>{
      ...i.result!,
      'already': false,
    }, message: 'Omborga kirim qilindi.');
  }

  // --- the store room -----------------------------------------------------------------------------------------------

  FakeResponse _balances(
    FakeStaff me,
    int? branch, {
    required bool money,
  }) => _ok(
    <String, Object?>{
      'branch_id': branch,
      'sees_money': money,
      'balances': <Json>[
        for (final FakeIngredient i in ingredients.values)
          if (i.storeId == me.storeId)
            <String, Object?>{
              'ingredient_id': i.id,
              'name': i.name,
              'base_unit': i.unit,
              'archived': i.archived,
              'quantity': '0.000000',
              'min_quantity': null,
              'low': false,
              'negative': false,
              'moved': false,
              'days_left': null,
              'last_in_at': null,
              'last_movement_at': null,
              if (money) ...<String, Object?>{'avg_cost': null, 'value': null},
            },
      ],
      'summary': <String, Object?>{
        'count': ingredients.length,
        'negative': 0,
        if (money) ...<String, Object?>{'unpriced': 0, 'value': '0.00'},
      },
    },
    meta: <String, Object?>{'low_count': 0},
  );

  FakeResponse _receiptsOf(
    RequestOptions o,
    FakeStaff me,
    String path,
    int? branch, {
    required bool money,
  }) {
    Json show(Json r) => money
        ? r
        : <String, Object?>{
            for (final MapEntry<String, Object?> e in r.entries)
              if (e.key == 'lines')
                e.key: <Json>[
                  for (final Json l in jsonListOf(e.value))
                    <String, Object?>{...l}
                      ..remove('amount')
                      ..remove('unit_cost'),
                ]
              else if (e.key != 'total_amount')
                e.key: e.value,
          };
    if (path == '/owner/stock/receipts') {
      final List<Json> all = <Json>[
        for (final Json r in _receipts)
          if (r['branch_id'] == branch) show(r),
      ];
      final int from = int.tryParse(o.uri.queryParameters['cursor'] ?? '') ?? 0;
      final String? next = all.length > from + pageSize
          ? '${from + pageSize}'
          : null;
      return _ok(
        <String, Object?>{
          'branch_id': branch,
          'sees_money': money,
          'receipts': all.skip(from).take(pageSize).toList(),
          'next_cursor': next,
        },
        meta: <String, Object?>{'next_cursor': next},
      );
    }
    for (final Json r in _receipts) {
      if (path.endsWith('/${r['uuid']}') &&
          me.inBranch(intOf(r['branch_id']))) {
        return _ok(show(r));
      }
    }
    return _refuse(404, 'Kirim topilmadi.');
  }

  static const int pageSize = 20;

  bool _seesMoney(FakeStaff me) =>
      const <String>{'owner', 'manager'}.contains(me.role) &&
      me.permissions.any(
        (String p) => p == 'costs.view' || p == 'costs.manage',
      );

  String? _known(FakeIngredient one, FakeStaff me, int branch) =>
      _seesMoney(me) ? one.price : _typed[(me.id, branch, one.id)];

  FakeIngredient? _named(int store, String name) {
    final String key = nameKey(name);
    for (final FakeIngredient i in ingredients.values) {
      if (i.storeId == store && key.isNotEmpty && nameKey(i.name) == key) {
        return i;
      }
    }
    return null;
  }

  static String _base(String unit) => unit == 'bunch' ? 'piece' : unit;

  static bool _jumps(String before, String now) {
    final BigInt old = Decimals.parse(before)!;
    final BigInt one = Decimals.parse(now)!;
    return one > old * BigInt.from(3) || one * BigInt.from(3) < old;
  }

  static String _sum(List<String?> all) => Decimals.show(
    all.fold(
      BigInt.zero,
      (BigInt s, String? a) => s + (Decimals.parse(a) ?? BigInt.zero),
    ),
  );

  static String _fixed(String value, int decimals) {
    final List<String> parts = Decimals.show(Decimals.parse(value)!).split('.');
    final String rest = parts.length > 1 ? parts[1] : '';
    return '${parts[0]}.${rest.padRight(decimals, '0').substring(0, decimals)}';
  }

  static bool _same(Uint8List a, Uint8List b) {
    if (a.length != b.length) return false;
    for (int i = 0; i < a.length; i++) {
      if (a[i] != b[i]) return false;
    }
    return true;
  }

  /// Out of the JPEG's own header; upright for what is none.
  static ({int w, int h}) _sizeOf(Uint8List b) {
    int at = 2;
    while (b.length > at + 9 && b.first == 0xFF && b[at] == 0xFF) {
      final int marker = b[at + 1];
      if (marker >= 0xC0 && marker <= 0xC2) {
        return (w: b[at + 7] << 8 | b[at + 8], h: b[at + 5] << 8 | b[at + 6]);
      }
      at += 2 + (b[at + 2] << 8 | b[at + 3]);
    }
    return (w: 900, h: 1200);
  }

  static const String _twice =
      'Bu rasm ikki marta tanlangan. Har sahifani bir marta yuboring.';

  FakeResponse get _closed => _refuse(
    409,
    "Bu ro'yxat yopilgan: omborga kirim qilingan yoki bekor qilingan.",
    reason: 'stock_import_closed',
  );

  FakeResponse get _locked =>
      _refuse(403, "Obuna to'lanmagan.", reason: 'subscription_locked');

  FakeResponse _ok(
    Object? data, {
    String message = '',
    int status = 200,
    Json? meta,
  }) => FakeResponse(status, <String, Object?>{
    'success': true,
    'message': message,
    'data': data,
    'meta': ?meta,
  });

  FakeResponse _refuse(
    int status,
    String message, {
    String? reason,
    Json data = const <String, Object?>{},
  }) => FakeResponse(status, <String, Object?>{
    'success': false,
    'message': message,
    'data': reason == null
        ? const <Object?>[]
        : <String, Object?>{'reason': reason, ...data},
  });

  FakeResponse _invalid(Map<String, String> fields) {
    final Json errors = <String, Object?>{
      for (final MapEntry<String, String> f in fields.entries)
        f.key: <String>[f.value],
    };
    return FakeResponse(422, <String, Object?>{
      'success': false,
      'message': fields.values.first,
      'errors': errors,
      'data': <String, Object?>{'reason': 'validation', 'errors': errors},
    });
  }

  // --- the two papers -----------------------------------------------------------------------------------------------

  /// A line as the server shows it, of something the store does not have yet; its own is found by [name].
  static Json line(
    String printed,
    String name,
    String? quantity,
    String? amount, {
    String unit = 'kg',
    String base = 'kg',
    List<(String, String)> units = const <(String, String)>[
      ('kg', 'kg'), ('l', 'l'), ('piece', 'dona'), //
    ],
    String? printedPack,
    (String, String, String, String?)? pack,
    List<String> marks = const <String>[],
    List<(String?, String?)> options = const <(String?, String?)>[],
    String? ask,
    String? leaveOut,
    double top = 0.3,
  }) => <String, Object?>{
    'box': <String, Object?>{'x': 0.0556, 'y': top, 'w': 0.8889, 'h': 0.05},
    'printed': printed,
    'ingredient': null,
    'new': <String, Object?>{'name': name, 'base_unit': base, 'unit': unit},
    'printed_pack': printedPack,
    'quantity': quantity,
    'unit': unit,
    'unit_label': <String, String>{
      for (final (String u, String label) in units) u: label,
    }[unit],
    'units': <Json>[
      for (final (String u, String label) in units)
        <String, Object?>{'unit': u, 'label': label, 'each': '1'},
    ],
    'amount': amount == null ? null : _fixed(amount, 2),
    'unit_price': amount == null || quantity == null
        ? null
        : Decimals.over(amount, quantity),
    'last_price': null,
    'marks': marks,
    'options': <Json>[
      for (final (String? q, String? a) in options)
        <String, Object?>{'quantity': q, 'amount': a},
    ],
    'ask': ask,
    'pack': switch (pack) {
      null => null,
      (
        final String count,
        final String unit,
        final String label,
        final String? each,
      ) =>
        <String, Object?>{
          'count': count,
          'unit': unit,
          'label': label,
          'each': each,
        },
    },
    'leave_out': leaveOut,
  };

  static final FakePaper invoice = FakePaper(
    <Json>[
      line(
        'Говядина б/к',
        "Go'sht (mol, suyaksiz)",
        '15',
        '1530000',
        top: 0.336,
      ),
      line(
        'Рис лазер, 25 кг',
        'Guruch (lazer)',
        '50',
        '900000',
        printedPack: '2 × 25 кг',
        pack: ('2', 'sack', 'qop', '25'),
        top: 0.392,
      ),
      line(
        'Масло подсолн., 5 л',
        "O'simlik yog'i",
        '20',
        '340000',
        unit: 'l',
        base: 'l',
        units: const <(String, String)>[('l', 'l'), ('piece', 'dona')],
        printedPack: '4 × 5 л',
        pack: ('4', 'piece', 'dona', '5'),
        top: 0.448,
      ),
      line(
        'Лук репчатый',
        'Piyoz',
        '28',
        '112000',
        marks: const <String>['corrected'],
        options: const <(String?, String?)>[
          ('28', '112000.00'), ('30', '120000.00'), //
        ],
        top: 0.504,
      ),
      line('Морковь', 'Sabzi', '20', '100000', top: 0.56),
      line(
        'Томатная паста, 0,8 кг',
        'Tomat pastasi',
        '4.8',
        '144000',
        printedPack: '6 × 0,8 кг',
        pack: ('6', 'piece', 'dona', '0.8'),
        top: 0.616,
      ),
      line(
        'Мука в/с',
        'Un (oliy nav)',
        '50',
        '300000',
        marks: const <String>['pack_from_price'],
        options: const <(String?, String?)>[
          ('50', '300000.00'), ('25', '300000.00'), //
        ],
        pack: ('1', 'sack', 'qop', '50'),
        top: 0.672,
      ),
    ],
    head: const <String, Object?>{
      'number': '418',
      'date': '2026-12-30',
      'supplier': 'ООО «Namuna Savdo»',
      'total': '3434000.00',
    },
  );

  static final FakePaper marketList = FakePaper(
    <Json>[
      line("Go'sht", "Go'sht (mol, suyaksiz)", '8', '760000', top: 0.21),
      line('Sabzi', 'Sabzi', '10', '50000', top: 0.33),
      line('Pomidor', 'Pomidor', '5', '80000', top: 0.45),
      line(
        "Ko'kat",
        "Ko'kat",
        null,
        '15000',
        unit: 'bunch',
        base: 'piece',
        units: const <(String, String)>[('bunch', "bog'lam"), ('kg', 'kg')],
        ask: 'quantity',
        top: 0.57,
      ),
      line('Tuz', 'Tuz', '2', '6000', top: 0.68),
    ],
    head: const <String, Object?>{
      'number': null,
      'date': '2026-12-30',
      'supplier': null,
      'total': '911000.00',
    },
  );
}

/// A photo of nothing, of this size: only the size matters to the fake readers, ours and the server's.
Uint8List flatJpeg(int width, int height) {
  final Uint8List head = base64Decode(
    '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAFA3PEY8MlBGQUZaVVBfeMiCeG5uePWvuZHI////'
    '////////////////////////////////////////////////wAALCAMgAlgBAREA/8QAFQAB'
    'AQAAAAAAAAAAAAAAAAAAAAT/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAEBAAA/AA==',
  );
  ByteData.sublistView(head)
    ..setUint16(94, height)
    ..setUint16(96, width);
  final int bits = 2 * ((width + 7) ~/ 8) * ((height + 7) ~/ 8) + 5;
  final Uint8List body = Uint8List((bits + 7) ~/ 8);
  body[0] = 0xA8;
  body[body.length - 1] |= (1 << (body.length * 8 - bits)) - 1;
  return Uint8List.fromList(<int>[...head, ...body, 0xFF, 0xD9]);
}
