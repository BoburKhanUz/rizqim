import 'dart:async';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../shell/approval_dialog.dart';
import '../../shell/pos_scope.dart';
import '../billing/cashier_ui.dart';

/// How the dialog ended when the sale has its receipt.
enum FiscalManualOutcome {
  /// Written down by hand.
  marked,

  /// The server had it all along (`already_issued`): it is ours and is printed as a late one.
  alreadyIssued,
}

/// "Chek boshqa kassada chiqarilgan": the receipt of [bill] was made on another device; its terminal, number and time
/// are written down, and RIZQIM sends none of its own. `pos.refund` or a manager's PIN. `null`: closed with nothing done.
///
/// The amount is the sale's and cannot be typed. A lost answer is sent again as it was ([LostRequest], kept while the
/// till runs: the fields come back when the dialog is opened again).
Future<FiscalManualOutcome?> showFiscalManualDialog(
  BuildContext context, {
  required PosBill bill,
  String? orderCode,
}) => showScopedDialog<FiscalManualOutcome>(
  context,
  (BuildContext _) => _FiscalManualDialog(bill: bill, orderCode: orderCode),
  barrierDismissible: false,
);

/// "14:35", "1435", "14.35" → minutes of the day; `null`: not a time.
int? parseClock(String text) {
  final RegExpMatch? m = RegExp(r'^(\d{1,2})[:. ]?(\d{2})$')
      .firstMatch(text.trim());
  if (m == null) return null;
  final int h = int.parse(m.group(1)!);
  final int min = int.parse(m.group(2)!);
  return h < 24 && min < 60 ? h * 60 + min : null;
}

class _FiscalManualDialog extends StatefulWidget {
  const _FiscalManualDialog({required this.bill, this.orderCode});

  final PosBill bill;
  final String? orderCode;

  @override
  State<_FiscalManualDialog> createState() => _FiscalManualDialogState();
}

class _FiscalManualDialogState extends State<_FiscalManualDialog> {
  final TextEditingController _terminal = TextEditingController();
  final TextEditingController _number = TextEditingController();
  final TextEditingController _time = TextEditingController();
  final TextEditingController _sign = TextEditingController();
  final TextEditingController _reason = TextEditingController();
  late DateTime _day;
  LostRequest? _lost;
  String? _error;
  bool _busy = false;

  /// The cashier said yes to "it may be registered already".
  bool _confirmed = false;

  /// The approval of the try the server answered `may_be_registered` to: it still stands.
  String? _token;

  static const List<String> _presets = <String>[
    'Provayder ishlamadi',
    "Internet yo'q edi",
    'Chek rad etildi',
  ];

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_lost != null) return;
    final PosScope scope = PosScope.of(context);
    _day = scope.services.now().toStoreDay();
    final LostRequest lost = _lost = LostRequest(
      memory: scope.services.lostRequests,
      scope: 'bill.fiscal-manual:${widget.bill.uuid}',
    );
    if (lost.signature case final String kept) _restore(kept);
  }

  void _restore(String signature) {
    final Map<String, Object?> f =
        jsonDecode(signature) as Map<String, Object?>;
    _terminal.text = '${f['terminal']}';
    _number.text = '${f['number']}';
    _sign.text = '${f['sign']}';
    _reason.text = '${f['reason']}';
    final DateTime at = DateTime.parse('${f['at']}').toStoreTime();
    _day = DateTime.utc(at.year, at.month, at.day);
    _time.text = formatReceiptTime(at);
    _confirmed = f['confirm'] == true;
    _error = 'Oldingi urinish javobsiz qolgan. Qayta yuborish xavfsiz: chek ikki marta yozilmaydi.';
  }

  @override
  void dispose() {
    for (final TextEditingController c in <TextEditingController>[
      _terminal,
      _number,
      _time,
      _sign,
      _reason,
    ]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _pickDay() async {
    final DateTime today = PosScope.of(context).services.now().toStoreDay();
    final DateTime first = today.subtract(const Duration(days: 60));
    final DateTime? d = await showDatePicker(
      context: context,
      initialDate: _day.isBefore(first) ? first : _day,
      firstDate: first,
      lastDate: today,
    );
    if (d != null && mounted) {
      setState(() => _day = DateTime.utc(d.year, d.month, d.day));
    }
  }

  /// [again]: the approval kept from the try before was over (60 seconds), a new PIN is asked for.
  Future<void> _submit({bool again = false}) async {
    if (_busy) return;
    final PosScope scope = PosScope.of(context);
    final String terminal = _terminal.text.trim();
    final String number = _number.text.trim();
    final String sign = _sign.text.trim();
    final String reason = _reason.text.trim();
    final int? clock = parseClock(_time.text);
    final DateTime? at = clock == null
        ? null
        : DateTime.utc(
            _day.year,
            _day.month,
            _day.day,
            clock ~/ 60,
            clock % 60,
          ).fromStoreTime();
    setState(() {
      _error = terminal.isEmpty
          ? 'Chekdagi kassa (terminal) raqamini yozing.'
          : number.isEmpty
          ? 'Chek raqamini yozing.'
          : at == null
          ? 'Chek vaqtini yozing, masalan 14:35.'
          : at.isAfter(scope.services.now())
          ? "Chek vaqti kelajakda bo'lishi mumkin emas."
          : reason.length < 3
          ? 'Sababini yozing (kamida 3 ta belgi).'
          : null;
    });
    if (_error != null) return;
    setState(() => _busy = true);
    String? used;
    try {
      await _lost!.run<PosBillResult>(
        context,
        jsonEncode(<String, Object?>{
          'terminal': terminal,
          'number': number,
          'at': at!.toUtc().toIso8601String(),
          'sign': sign,
          'reason': reason,
          'confirm': _confirmed,
        }),
        (String? token, String? key) {
          used = token;
          return scope.data.billing.fiscalManual(
            widget.bill.uuid,
            terminal: terminal,
            number: number,
            issuedAt: at,
            amount: widget.bill.total,
            reason: reason,
            sign: sign.isEmpty ? null : sign,
            confirmMayBeRegistered: _confirmed,
            approvalToken: token,
            idempotencyKey: key,
          );
        },
        approvalToken: _token,
        asked: PosApprovalAction.fiscalManualMark,
        billUuid: widget.bill.uuid,
      );
      if (mounted) Navigator.pop(context, FiscalManualOutcome.marked);
    } on PosNetworkException {
      _fail(
        "Aloqa yo'q: chek belgilangani noma'lum. Qayta yuborish xavfsiz: chek ikki marta yozilmaydi.",
      );
    } on PosApprovalCancelled {
      _fail(null);
    } on PosException catch (e) {
      if (!mounted) return;
      if (e.reason == 'already_issued') {
        Navigator.pop(context, FiscalManualOutcome.alreadyIssued);
        return;
      }
      if (e.reason == 'may_be_registered' && !_confirmed) {
        _token = used;
        setState(() => _busy = false);
        if (await _secondYes() && mounted) {
          _confirmed = true;
          await _submit();
        }
        return;
      }
      _token = null;
      if (!again &&
          e is PosApprovalRejected &&
          (e.reason == PosReasons.approvalExpired ||
              e.reason == PosReasons.approvalUsed)) {
        _busy = false;
        await _submit(again: true);
        return;
      }
      _fail(_refusal(e));
    } on Object catch (e) {
      _fail(null);
      if (mounted) showPosError(context, e);
    }
  }

  void _fail(String? text) {
    if (!mounted) return;
    setState(() {
      _busy = false;
      _error = text;
    });
  }

  String _refusal(PosException e) => switch (e) {
    final PosValidationException v => v.firstError,
    _ when e.reason == 'amount_mismatch' => switch (PosMoney.tryParse(
      e is PosRejected ? e.data['expected'] : null,
    )) {
      final PosMoney m =>
        "Chek summasi sotuv summasiga teng bo'lishi kerak: ${m.format()}. Oynani yopib, navbatni yangilang.",
      null => PosReasons.describe(e.reason) ?? e.message,
    },
    _ when e.reason == 'bill_void' =>
      'Bu schyot bekor qilingan: oynani yopib, navbatni yangilang.',
    _ when e.reason == 'bill_not_covered' =>
      "Schyot hali to'liq to'lanmagan: avval to'lovni oling.",
    // An older server, or the way out is switched off there
    PosNotFound() =>
      "Server chekni qo'lda belgilashni qo'llamaydi. Menejerga ayting.",
    _ when e.reason == 'not_implemented' =>
      "Server chekni qo'lda belgilashni qo'llamaydi. Menejerga ayting.",
    _ => PosReasons.describe(e.reason) ?? e.message,
  };

  Future<bool> _secondYes() async =>
      await showDialog<bool>(
        context: context,
        builder: (BuildContext context) => AlertDialog(
          key: const ValueKey<String>('fiscal-manual-second'),
          title: const Text('Yana bir marta tekshiring'),
          content: const SingleChildScrollView(
            child: Text(
              "Bu chek soliqqa allaqachon ketgan bo'lishi mumkin: ikki marta hisoblanadi.",
            ),
          ),
          actions: <Widget>[
            RzButton(
              label: 'Bekor qilish',
              variant: RzButtonVariant.ghost,
              onPressed: () => Navigator.pop(context, false),
            ),
            RzButton(
              key: const ValueKey<String>('fiscal-manual-anyway'),
              label: 'Baribir belgilash',
              variant: RzButtonVariant.danger,
              onPressed: () => Navigator.pop(context, true),
            ),
          ],
        ),
      ) ??
      false;

  Widget _field(
    String key,
    TextEditingController controller,
    String label, {
    int max = 64,
    String? hint,
    TextInputType? keyboard,
  }) => TextField(
    key: ValueKey<String>('fiscal-manual-$key'),
    controller: controller,
    enabled: !_busy,
    maxLength: max,
    keyboardType: keyboard,
    decoration: InputDecoration(
      labelText: label,
      hintText: hint,
      counterText: '',
    ),
    onChanged: (_) => setState(() => _error = null),
  );

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return AlertDialog(
      insetPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 24),
      title: const Text('Chek boshqa kassada chiqarilgan'),
      content: SizedBox(
        width: 460,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              Text(
                "Boshqa kassa apparatida chiqarilgan chekdagi ma'lumotni yozing.",
                style: RzType.body.copyWith(color: c.fgMuted),
              ),
              const SizedBox(height: 8),
              AmountRow(
                key: const ValueKey<String>('fiscal-manual-amount'),
                label: widget.orderCode == null
                    ? 'Sotuv summasi'
                    : 'Sotuv summasi (#${widget.orderCode})',
                amount: widget.bill.total,
                bold: true,
              ),
              const SizedBox(height: 8),
              _field('terminal', _terminal, 'Kassa (terminal) raqami'),
              const SizedBox(height: 8),
              _field('number', _number, 'Chek raqami'),
              const SizedBox(height: 8),
              Row(
                children: <Widget>[
                  Expanded(
                    child: RzButton(
                      key: const ValueKey<String>('fiscal-manual-day'),
                      label: formatReceiptDate(_day),
                      icon: Icons.calendar_today_outlined,
                      variant: RzButtonVariant.secondary,
                      fullWidth: true,
                      onPressed: _busy ? null : () => unawaited(_pickDay()),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: _field(
                      'time',
                      _time,
                      'Vaqti',
                      max: 5,
                      hint: '14:35',
                      keyboard: TextInputType.datetime,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 8),
              _field('sign', _sign, 'Fiskal belgi (ixtiyoriy)'),
              const SizedBox(height: 12),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: <Widget>[
                  for (final String p in _presets)
                    ChoiceChip(
                      label: Text(p),
                      selected: _reason.text == p,
                      materialTapTargetSize: MaterialTapTargetSize.padded,
                      onSelected: _busy
                          ? null
                          : (_) => setState(() {
                              _reason.text = p;
                              _error = null;
                            }),
                    ),
                ],
              ),
              const SizedBox(height: 8),
              _field('reason', _reason, 'Sabab', max: 500),
              const SizedBox(height: 12),
              const NoticeBanner(
                message: 'Bu sotuv cheki boshqa kassada chiqqanini tasdiqlayman. Rizqim bu chekni boshqa yubormaydi.',
                tone: StatusTone.warning,
                icon: Icons.info_outline_rounded,
              ),
              if (_error != null) ...<Widget>[
                const SizedBox(height: 12),
                Semantics(
                  liveRegion: true,
                  child: Text(
                    _error!,
                    key: const ValueKey<String>('fiscal-manual-error'),
                    style: RzType.body.copyWith(color: c.dangerSoftFg),
                  ),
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
          onPressed: _busy ? null : () => Navigator.pop(context),
        ),
        RzButton(
          key: const ValueKey<String>('fiscal-manual-submit'),
          label: 'Tasdiqlash',
          loading: _busy,
          onPressed: _busy ? null : () => unawaited(_submit()),
        ),
      ],
    );
  }
}
