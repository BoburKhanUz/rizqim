import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:partner_data/partner_data.dart';

import '../../l10n/l10n.dart';
import 'order_widgets.dart';
import 'order_words.dart';

/// How something a person did with an order ended.
class OrderNote {
  const OrderNote({
    required this.uuid,
    required this.code,
    required this.tone,
    required this.text,
  });

  final String uuid;

  /// The number people call the order by.
  final String code;
  final NoticeTone tone;
  final String Function(AppL10n tr) text;
}

/// An open screen of one order: it tells what happened to that order itself.
class OrderNewsReader {
  const OrderNewsReader({
    required this.uuid,
    required this.isOpen,
    required this.onNote,
  });

  final String uuid;

  /// `false` as soon as the person left it, also while it still slides away.
  final bool Function() isOpen;
  final void Function(OrderNote) onNote;
}

/// Every result is told once, whoever waited for it: on the order's own screen while that is open (also under another
/// one: it is read on the way back), else in the list, with the order's number, as soon as the person is there. The
/// alarm window tells of what was pressed in it.
class OrderNews extends ChangeNotifier {
  OrderNews._(this._data);

  static final Expando<OrderNews> _all = Expando<OrderNews>();
  static OrderNews of(PartnerData data) => _all[data] ??= OrderNews._(data);

  final PartnerData _data;
  final List<OrderNewsReader> _readers = <OrderNewsReader>[];
  final Set<AcceptRun> _runs = <AcceptRun>{};
  final List<(int?, OrderNote)> _kept = <(int?, OrderNote)>[];

  int? get _me => _data.session.bootstrap?.userId;

  void open(OrderNewsReader reader) => _readers.add(reader);
  void close(OrderNewsReader reader) => _readers.remove(reader);

  OrderNewsReader? _readerOf(String uuid) {
    for (final OrderNewsReader r in _readers.reversed) {
      if (r.uuid == uuid && r.isOpen()) return r;
    }
    return null;
  }

  /// "Qabul" was pressed on the order's screen. That screen follows [run] by itself; here it is told only when the
  /// person is not on it any more.
  void follow(AcceptRun run, {required String code}) {
    if (!_runs.add(run)) return;
    final int? me = _me;
    unawaited(
      run.result.then((AcceptResult r) {
        _runs.remove(run);
        if (r.outcome == AcceptOutcome.signedOut ||
            _readerOf(run.orderUuid) != null) {
          return;
        }
        _keep(
          me,
          OrderNote(
            uuid: run.orderUuid,
            code: code,
            tone: acceptTone(r),
            text: (AppL10n tr) => acceptText(tr, r),
          ),
        );
      }),
    );
  }

  void tell(OrderNote note) {
    final OrderNewsReader? reader = _readerOf(note.uuid);
    if (reader != null) return reader.onNote(note);
    _keep(_me, note);
  }

  void _keep(int? me, OrderNote note) {
    _kept.add((me, note));
    notifyListeners();
  }

  bool get isEmpty => _kept.isEmpty;

  /// What nobody was told yet; it is told now. Nothing of a person who has signed out since.
  List<OrderNote> take() {
    final int? me = _me;
    final List<OrderNote> all = <OrderNote>[
      for (final (int? by, OrderNote n) in _kept)
        if (by == me) n,
    ];
    _kept.clear();
    return all;
  }
}

NoticeTone acceptTone(AcceptResult r) => switch (r.outcome) {
  AcceptOutcome.done => NoticeTone.success,
  AcceptOutcome.byOther => NoticeTone.info,
  AcceptOutcome.cancelled || AcceptOutcome.refused => NoticeTone.danger,
  _ => NoticeTone.warning,
};
