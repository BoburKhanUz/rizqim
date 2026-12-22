import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../shell/approval_dialog.dart';
import '../../shell/pos_scope.dart';
import '../billing/cashier_ui.dart';

/// U-1: qarzdorga nasiya eslatmasi — serverdan kelgan matn, "Telegramga yuborish" (qo'lda) va "Matndan nusxa olish"
/// (Telegrami yo'q qarzdorga menejer o'zi yuboradi). [lost] sahifaniki: javobsiz qolgan yuborish o'sha kalit bilan
/// qaytadi.
Future<void> showReminderDialog(
  BuildContext context,
  PosCustomerAccount account,
  LostRequest lost,
) => showScopedDialog<void>(
  context,
  (BuildContext _) => _ReminderDialog(account: account, lost: lost),
);

class _ReminderDialog extends StatefulWidget {
  const _ReminderDialog({required this.account, required this.lost});

  final PosCustomerAccount account;
  final LostRequest lost;

  @override
  State<_ReminderDialog> createState() => _ReminderDialogState();
}

class _ReminderDialogState extends State<_ReminderDialog> {
  PosAccountReminder? _reminder;
  PosException? _loadError;
  bool _sending = false;
  bool _started = false;
  ({String text, StatusTone tone})? _notice;

  PosScope get _scope => PosScope.of(context);

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_started) {
      _started = true;
      unawaited(_load());
    }
  }

  /// Ko'rinish soatga bog'liq (tinch soatlar, oraliq): har ochilganda va har yuborishdan keyin qayta o'qiladi.
  Future<void> _load() async {
    setState(() => _loadError = null);
    try {
      final PosAccountReminder r = await _scope.data.accounts.reminder(
        widget.account.uuid,
      );
      if (mounted) setState(() => _reminder = r);
    } on PosException catch (e) {
      if (mounted) setState(() => _loadError = e);
    }
  }

  Future<void> _send() async {
    setState(() {
      _sending = true;
      _notice = null;
    });
    final PosScope scope = _scope;
    try {
      await widget.lost.run<void>(
        context,
        'reminder ${widget.account.uuid}',
        (String? _, String? key) => scope.data.accounts.sendReminder(
          widget.account.uuid,
          idempotencyKey: key,
        ),
      );
      if (!mounted) return;
      _notice = (text: 'Eslatma yuborildi.', tone: StatusTone.success);
      await _load();
    } on PosNetworkException {
      _notice = (
        text: "Aloqa yo'q: eslatma yuborilgani noma'lum. Qayta bosing — qarzdorga ikki marta bormaydi.",
        tone: StatusTone.warning,
      );
    } on PosException catch (e) {
      _notice = (text: e.message, tone: StatusTone.danger);
      if (mounted) await _load();
    } on Object catch (e) {
      if (mounted) showPosError(context, e);
    }
    if (mounted) setState(() => _sending = false);
  }

  Future<void> _copy(String text) async {
    await Clipboard.setData(ClipboardData(text: text));
    if (!mounted) return;
    setState(
      () => _notice = (
        text: "Matn nusxalandi: uni qarzdorga o'zingiz yuboring.",
        tone: StatusTone.success,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final PosAccountReminder? r = _reminder;
    final ({String text, StatusTone tone})? notice = _notice;
    final String? text = r?.text;
    final DateTime? last = r?.lastRemindedAt;
    return AlertDialog(
      title: Text('Nasiya eslatmasi · ${widget.account.name}'),
      content: SizedBox(
        width: 480,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              if (last != null)
                Text(
                  'Oxirgi eslatma: ${dm(last)}, ${hm(last)}',
                  style: RzType.footnote.copyWith(color: c.fgMuted),
                ),
              if (text != null) ...<Widget>[
                const SizedBox(height: 8),
                DecoratedBox(
                  decoration: BoxDecoration(
                    color: c.surface2,
                    borderRadius: BorderRadius.circular(RzRadius.control),
                    border: Border.all(color: c.line),
                  ),
                  child: Padding(
                    padding: const EdgeInsets.all(12),
                    child: SelectableText(
                      text,
                      key: const ValueKey<String>('reminder-text'),
                      style: RzType.body.copyWith(color: c.fg),
                    ),
                  ),
                ),
              ],
              if (r == null && _loadError != null)
                InlineError(
                  message: _loadError!.isNetworkError
                      ? "Internet kerak: eslatma matni serverdan olinadi."
                      : _loadError!.message,
                  onRetry: () => unawaited(_load()),
                )
              else if (r == null)
                const LoadingBox(),
              if (r?.reasonText != null) ...<Widget>[
                const SizedBox(height: 8),
                Text(
                  r!.reasonText!,
                  style: RzType.footnote.copyWith(color: c.fgMuted),
                ),
              ],
              if (notice != null) ...<Widget>[
                const SizedBox(height: 8),
                NoticeBanner(
                  key: const ValueKey<String>('reminder-notice'),
                  message: notice.text,
                  tone: notice.tone,
                  icon: notice.tone == StatusTone.success
                      ? Icons.check_circle_outline_rounded
                      : Icons.info_outline_rounded,
                ),
              ],
            ],
          ),
        ),
      ),
      actions: <Widget>[
        RzButton(
          label: 'Yopish',
          variant: RzButtonVariant.ghost,
          onPressed: () => Navigator.pop(context),
        ),
        if (text != null)
          RzButton(
            key: const ValueKey<String>('reminder-copy'),
            label: 'Matndan nusxa olish',
            icon: Icons.copy_rounded,
            variant: RzButtonVariant.secondary,
            onPressed: () => unawaited(_copy(text)),
          ),
        if (r != null && r.enabled)
          RzButton(
            key: const ValueKey<String>('reminder-send'),
            label: 'Telegramga yuborish',
            icon: Icons.send_rounded,
            loading: _sending,
            onPressed: r.canSend && !_sending ? _send : null,
          ),
      ],
    );
  }
}
