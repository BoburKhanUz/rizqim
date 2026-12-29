import 'dart:async';

import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../shell/pos_scope.dart';
import '../billing/cashier_ui.dart';

/// K2-P: the couriers' block beside an X or Z, from an endpoint of its own. The report, its print and the close never
/// wait for it: [value] is what has come so far (`null`: nothing yet, or it failed), and the paper takes only that.
class CourierShiftBlockController extends ChangeNotifier {
  PosShiftCourierCash? _value;
  bool _failed = false;
  bool _asked = false;
  bool _disposed = false;

  PosShiftCourierCash? get value => _value;
  bool get failed => _failed;

  /// Whether the store has couriers in the app and this person may read a shift's report. Otherwise nothing is asked and
  /// nothing is shown.
  static bool availableTo(PosSession session) =>
      (session.bootstrap?.features.courierApp ?? false) &&
      (session.can(PosPermissions.closeShift) ||
          session.can(PosPermissions.reportsView));

  /// Asks once; never throws.
  Future<void> load(PosData data, String shiftUuid) async {
    if (_asked) return;
    _asked = true;
    try {
      _value = await data.courierCash.ofShift(shiftUuid);
    } on Object {
      _failed = true;
    }
    if (!_disposed) notifyListeners();
  }

  @override
  void dispose() {
    _disposed = true;
    super.dispose();
  }
}

/// The block's lines, on the screen and in print.
List<ReportAmount> courierShiftLines(PosShiftCourierCash? block) {
  if (block == null || block.isEmpty) return const <ReportAmount>[];
  return <ReportAmount>[
    ReportAmount('Kuryerlardan olindi', block.received),
    ReportAmount('Kuryerlarga qaytarildi', block.paidOut),
    if (!block.prepaidUndelivered.isZero)
      ReportAmount("To'langan, hali yetkazilmagan", block.prepaidUndelivered),
    for (final PosCourierOutstanding o in block.outstanding)
      ReportAmount(
        o.balance.isNegative
            ? '  Qaytarish kerak: ${o.name}'
            : '  Topshirmagan: ${o.name}',
        o.balance.abs(),
      ),
  ];
}

/// [CourierShiftBlockController] on the screen.
class CourierShiftBlock extends StatefulWidget {
  const CourierShiftBlock({
    super.key,
    required this.controller,
    required this.shiftUuid,
  });

  final CourierShiftBlockController controller;
  final String shiftUuid;

  @override
  State<CourierShiftBlock> createState() => _CourierShiftBlockState();
}

class _CourierShiftBlockState extends State<CourierShiftBlock> {
  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final PosScope scope = PosScope.of(context);
    if (CourierShiftBlockController.availableTo(scope.session)) {
      unawaited(widget.controller.load(scope.data, widget.shiftUuid));
    }
  }

  @override
  Widget build(BuildContext context) {
    if (!CourierShiftBlockController.availableTo(
      PosScope.of(context).session,
    )) {
      return const SizedBox.shrink();
    }
    final RzColors c = context.rz;
    return ListenableBuilder(
      listenable: widget.controller,
      builder: (BuildContext context, _) {
        final PosShiftCourierCash? block = widget.controller.value;
        final List<ReportAmount> lines = courierShiftLines(block);
        return Padding(
          padding: const EdgeInsets.only(top: 16),
          child: PosCard(
            title: "Kuryerlar puli (ma'lumot uchun)",
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: <Widget>[
                if (lines.isEmpty)
                  Text(
                    widget.controller.failed
                        ? "Ma'lumot kelmadi. Hisobot va smenani yopishga ta'siri yo'q."
                        : block == null
                        ? 'Yuklanmoqda…'
                        : "Bu smenada kuryerlar puli yo'q.",
                    key: const ValueKey<String>('courier-block-note'),
                    style: RzType.body.copyWith(color: c.fgMuted),
                  )
                else
                  for (final ReportAmount l in lines)
                    AmountRow(
                      label: l.label.trim(),
                      amount: l.amount,
                      muted: l.label.startsWith('  '),
                    ),
              ],
            ),
          ),
        );
      },
    );
  }
}
