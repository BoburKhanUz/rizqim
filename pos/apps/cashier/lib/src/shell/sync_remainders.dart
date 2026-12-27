import 'package:pos_data/pos_data.dart';

/// Wave X (audit au3 H1): remainders split off an unallocated payment when it was put on a bill
/// (`attach` answer `remainder`), by the sync error's op id. The server's error list names them too (wave X
/// round 2, so a restarted till can still give one back); the till keeps what the answer told it for the run of the
/// app, to show such a payment as a remainder, until it is given back.
class SyncRemainders {
  final Map<String, List<PosUnallocatedPayment>> _byOp =
      <String, List<PosUnallocatedPayment>>{};

  List<PosUnallocatedPayment> of(String opId) =>
      _byOp[opId] ?? const <PosUnallocatedPayment>[];

  void add(String opId, PosUnallocatedPayment payment) =>
      _byOp.putIfAbsent(opId, () => <PosUnallocatedPayment>[]).add(payment);

  void settled(String paymentUuid) {
    for (final List<PosUnallocatedPayment> list in _byOp.values) {
      list.removeWhere((PosUnallocatedPayment p) => p.uuid == paymentUuid);
    }
    _byOp.removeWhere((_, List<PosUnallocatedPayment> list) => list.isEmpty);
  }

  /// Another staff member or terminal.
  void clear() => _byOp.clear();
}
