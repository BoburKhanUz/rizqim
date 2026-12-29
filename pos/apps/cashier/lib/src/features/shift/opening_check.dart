import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../shell/approval_dialog.dart';
import '../../shell/pos_scope.dart';
import '../billing/cashier_ui.dart';

/// Wave L (finding 9): "Oxirgi yopishda sanalgan: 200 000 so'm (Z-12, 12.01 23:40, Kamola)". [remembered]: the server
/// did not tell it now, the till says what it keeps itself.
String lastCountText(PosLastClose last, {bool remembered = false}) {
  final String when = <String>[
    if (last.zNumber != null) 'Z-${last.zNumber}',
    if (last.closedAt != null) '${dm(last.closedAt!)} ${hm(last.closedAt!)}',
    ?last.closedBy,
  ].join(', ');
  return 'Oxirgi yopishda sanalgan: ${last.countedCash.format()}${when.isEmpty ? '' : ' ($when)'}.'
      '${remembered ? ' Serverdan olinmadi: bu kassa eslab qolgan oxirgi sanoq.' : ''}';
}

/// "−50 000 so'm" / "+60 000 so'm".
String signedMoney(PosMoney amount) =>
    '${amount.isNegative ? '−' : '+'}${(amount.isNegative ? PosMoney(-amount.tiyin) : amount).format()}';

/// "Smena boshida farq −50 000 so'm (oldingi yopishda 200 000 so'm sanalgan). Sababi: egasiga berildi."
String openingDifferenceText(PosOpeningCheck check) =>
    'Smena boshida farq ${signedMoney(check.difference)} (oldingi yopishda ${check.previousClose.format()} sanalgan). '
    "Sababi: ${check.reason?.label.toLowerCase() ?? "ko'rsatilmagan"}"
    '${check.note == null ? '' : ' (${check.note})'}.';

/// The cash the shift opens with differs from the last count: by how much, and why. Never a reason to refuse.
class OpeningDifference extends StatelessWidget {
  const OpeningDifference({
    super.key,
    required this.difference,
    required this.reason,
    required this.onReason,
    this.asked = false,
  });

  final PosMoney difference;
  final PosOpeningReason? reason;
  final ValueChanged<PosOpeningReason> onReason;

  /// The cashier pressed the button without a reason: the next press goes on without it.
  final bool asked;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        Text(
          'Oxirgi sanoqdan farq: ${signedMoney(difference)}. Sababini tanlang:',
          key: const ValueKey<String>('opening-difference'),
          style: RzType.body.copyWith(color: c.warningSoftFg),
        ),
        const SizedBox(height: 8),
        ChoiceRow<PosOpeningReason>(
          options: <PosOpeningReason, String>{
            for (final PosOpeningReason r in PosOpeningReason.values)
              r: r.label,
          },
          selected: reason,
          onSelected: onReason,
        ),
        if (asked) ...<Widget>[
          const SizedBox(height: 8),
          Text(
            reason == PosOpeningReason.other
                ? 'Izohga sababini yozing. Bilmasangiz, tugmani yana bosing.'
                : "Sababini bilmasangiz, tugmani yana bosing: hisobotda sababi ko'rsatilmagan bo'ladi.",
            key: const ValueKey<String>('opening-reason-asked'),
            style: RzType.footnote.copyWith(color: c.dangerSoftFg),
          ),
        ],
      ],
    );
  }
}

/// Whether the difference is explained: a reason, and for "Boshqa" a text.
bool openingExplained(PosOpeningReason? reason, String note) =>
    reason != null &&
    (reason != PosOpeningReason.other || note.trim().isNotEmpty);

/// A mistyped opening sum, corrected while the shift is open: with the manager's approval, kept in the journal.
Future<PosShift?> showOpeningCorrection(BuildContext context, PosShift shift) =>
    showScopedDialog<PosShift>(
      context,
      (BuildContext _) => _OpeningCorrectionDialog(shift: shift),
    );

class _OpeningCorrectionDialog extends StatefulWidget {
  const _OpeningCorrectionDialog({required this.shift});

  final PosShift shift;

  @override
  State<_OpeningCorrectionDialog> createState() =>
      _OpeningCorrectionDialogState();
}

class _OpeningCorrectionDialogState extends State<_OpeningCorrectionDialog> {
  final TextEditingController _amount = TextEditingController();
  late final TextEditingController _note = TextEditingController(
    text: widget.shift.openingCheck?.note ?? '',
  );
  late PosOpeningReason? _reason = widget.shift.openingCheck?.reason;
  bool _asked = false;
  bool _busy = false;
  String? _error;

  /// Without an answer the very same request goes again: corrected once, the approval used once.
  final LostRequest _lost = LostRequest();

  @override
  void initState() {
    super.initState();
    _amount.addListener(() => setState(() {}));
  }

  @override
  void dispose() {
    _amount.dispose();
    _note.dispose();
    super.dispose();
  }

  PosMoney? get _difference {
    final PosMoney? amount = parseMoney(_amount.text);
    final PosMoney? last = widget.shift.openingCheck?.previousClose;
    return amount == null || last == null ? null : amount - last;
  }

  Future<void> _submit() async {
    final PosMoney? amount = parseMoney(_amount.text);
    if (amount == null) {
      setState(() => _error = 'Summani kiriting.');
      return;
    }
    final String note = _note.text.trim();
    final bool differs = !(_difference?.isZero ?? true);
    if (differs && !_asked && !openingExplained(_reason, note)) {
      setState(() {
        _asked = true;
        _error = null;
      });
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    final PosScope scope = PosScope.of(context);
    final PosOpeningReason? reason = differs ? _reason : null;
    try {
      final PosShift fixed = await _lost.run<PosShift>(
        context,
        '${amount.toApiString()}|${reason?.wire}|$note',
        (String? token, String? key) => scope.data.shifts.correctOpening(
          widget.shift.uuid,
          openingCash: amount,
          openingReason: reason,
          note: note.isEmpty ? null : note,
          approvalToken: token,
          idempotencyKey: key,
        ),
        asked: PosApprovalAction.openingCorrection,
      );
      if (!mounted) return;
      showPosMessage(
        context,
        "Boshlang'ich naqd tuzatildi: ${fixed.openingCash.format()}.",
      );
      Navigator.pop(context, fixed);
    } on PosNetworkException {
      if (mounted) {
        setState(() {
          _busy = false;
          _error = "Aloqa yo'q: tuzatilgani noma'lum. Qayta yuborish xavfsiz.";
        });
      }
    } on Object catch (e) {
      if (mounted) {
        setState(() => _busy = false);
        if (e is PosValidationException) {
          setState(() => _error = e.firstError);
        } else {
          showPosError(context, e);
        }
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final PosMoney? difference = _difference;
    return AlertDialog(
      title: const Text("Boshlang'ich naqdni tuzatish"),
      content: SizedBox(
        width: 480,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              Text(
                "Smena ochilganda ${widget.shift.openingCash.format()} yozilgan. Xato yozilgan bo'lsa, smena boshida "
                "kassada haqiqatda bo'lgan summani kiriting. Menejer tasdiqlaydi, eski va yangi summa jurnalda qoladi.",
                style: RzType.body.copyWith(color: c.fgMuted),
              ),
              const SizedBox(height: 16),
              MoneyField(
                fieldKey: const ValueKey<String>('opening-fix-amount'),
                controller: _amount,
                label: "To'g'ri summa",
                helperText: widget.shift.openingCheck == null
                    ? null
                    : 'Oldingi yopishda sanalgan: ${widget.shift.openingCheck!.previousClose.format()}',
              ),
              if (difference != null && !difference.isZero) ...<Widget>[
                const SizedBox(height: 12),
                OpeningDifference(
                  difference: difference,
                  reason: _reason,
                  asked: _asked,
                  onReason: (PosOpeningReason r) => setState(() => _reason = r),
                ),
                const SizedBox(height: 12),
                TextField(
                  key: const ValueKey<String>('opening-fix-note'),
                  controller: _note,
                  decoration: const InputDecoration(labelText: 'Izoh'),
                ),
              ],
              if (_error != null) ...<Widget>[
                const SizedBox(height: 12),
                Text(
                  _error!,
                  style: RzType.body.copyWith(color: c.dangerSoftFg),
                ),
              ],
            ],
          ),
        ),
      ),
      actions: <Widget>[
        RzButton(
          label: 'Bekor qilish',
          variant: RzButtonVariant.ghost,
          onPressed: () => Navigator.pop(context),
        ),
        RzButton(
          key: const ValueKey<String>('opening-fix-submit'),
          label: 'Tuzatish',
          onPressed: _busy ? null : _submit,
        ),
      ],
    );
  }
}
