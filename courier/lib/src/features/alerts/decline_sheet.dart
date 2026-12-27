import 'package:courier_data/courier_data.dart';
import 'package:flutter/material.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/error_text.dart';
import '../../shell/notice.dart';

/// Asks why, and declines an offer or an order that is not picked up yet. Online only: until the server has taken it
/// back the order is still this courier's, so nothing is pretended. `true`: it is not theirs any more.
Future<bool> declineDelivery(BuildContext context, String deliveryUuid) async =>
    await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      showDragHandle: true,
      builder: (BuildContext context) =>
          _DeclineSheet(deliveryUuid: deliveryUuid),
    ) ??
    false;

class _DeclineSheet extends StatefulWidget {
  const _DeclineSheet({required this.deliveryUuid});

  final String deliveryUuid;

  @override
  State<_DeclineSheet> createState() => _DeclineSheetState();
}

class _DeclineSheetState extends State<_DeclineSheet> {
  static const String _other = 'other';

  final TextEditingController _note = TextEditingController();
  String? _reason;
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  bool get _ready =>
      _reason != null && (_reason != _other || _note.text.trim().isNotEmpty);

  String _text(AppL10n tr, String code) => switch (code) {
    'too_far' => tr.t('alerts.decline.tooFar'),
    'too_many_orders' => tr.t('alerts.decline.tooMany'),
    'vehicle_problem' => tr.t('alerts.decline.vehicle'),
    'personal' => tr.t('alerts.decline.personal'),
    _ => tr.t('alerts.decline.other'),
  };

  Future<void> _send() async {
    final CourierStore? store = CourierScope.of(context).session.store;
    if (store == null || !_ready || _busy) return;
    final AppL10n tr = context.tr;
    final ScaffoldMessengerState messenger = ScaffoldMessenger.of(context);
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await store.decline(
        widget.deliveryUuid,
        reason: _reason!,
        note: _reason == _other ? _note.text.trim() : null,
      );
      if (mounted) Navigator.of(context).pop(true);
    } on CourierApiException catch (e) {
      if (!mounted) return;
      if (e.reason == RefusalReason.notAssigned) {
        // Somebody else has it already: what the courier wanted has happened
        messenger.showSnackBar(SnackBar(content: Text(errorText(tr, e))));
        Navigator.of(context).pop(true);
        return;
      }
      setState(() {
        _busy = false;
        _error = errorText(tr, e);
      });
    } on StateError {
      // the session ended: the shell closes everything
    }
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final List<String> given =
        CourierScope.of(context).session.store?.settings?.declineReasons ??
        const <String>[];
    // A store without a list still lets the courier say something
    final List<String> reasons = given.isEmpty ? const <String>[_other] : given;
    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          Flexible(
            child: SingleChildScrollView(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: <Widget>[
                  Text(tr.t('alerts.decline.title'), style: RzType.title),
                  const SizedBox(height: 8),
                  for (final String code in reasons)
                    ChoiceRow(
                      key: Key('decline-reason-$code'),
                      text: _text(tr, code),
                      chosen: _reason == code,
                      onTap: _busy
                          ? null
                          : () => setState(() => _reason = code),
                    ),
                  if (_reason == _other)
                    Padding(
                      padding: const EdgeInsets.only(top: 8),
                      child: TextField(
                        key: const Key('decline-note'),
                        controller: _note,
                        enabled: !_busy,
                        maxLength: CourierStore.maxNote,
                        minLines: 1,
                        maxLines: 3,
                        textCapitalization: TextCapitalization.sentences,
                        style: RzType.headline.copyWith(color: c.fg),
                        decoration: InputDecoration(
                          labelText: tr.t('alerts.decline.note'),
                        ),
                        onChanged: (String _) => setState(() {}),
                      ),
                    ),
                  if (_error != null)
                    Padding(
                      padding: const EdgeInsets.only(top: 8),
                      child: Notice(
                        key: const Key('decline-error'),
                        tone: NoticeTone.danger,
                        text: _error!,
                      ),
                    ),
                ],
              ),
            ),
          ),
          SafeArea(
            top: false,
            child: Padding(
              padding: const EdgeInsets.fromLTRB(16, 4, 16, 12),
              child: FilledButton(
                key: const Key('decline-send'),
                onPressed: _ready && !_busy ? _send : null,
                style: FilledButton.styleFrom(
                  minimumSize: const Size.fromHeight(60),
                  textStyle: RzType.headline,
                  backgroundColor: c.danger,
                  foregroundColor: c.onDanger,
                ),
                child: _busy
                    ? const SizedBox.square(
                        dimension: 24,
                        child: CircularProgressIndicator(strokeWidth: 3),
                      )
                    : Text(tr.t('alerts.decline.send')),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// One answer of a list where one is chosen: the whole row is the button.
class ChoiceRow extends StatelessWidget {
  const ChoiceRow({
    super.key,
    required this.text,
    required this.chosen,
    required this.onTap,
  });

  final String text;
  final bool chosen;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Semantics(
        inMutuallyExclusiveGroup: true,
        checked: chosen,
        child: Material(
          color: chosen ? c.brandSoft : c.surface2,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(RzRadius.card),
            side: BorderSide(
              color: chosen ? c.brand : Colors.transparent,
              width: 2,
            ),
          ),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: onTap,
            child: ConstrainedBox(
              constraints: const BoxConstraints(minHeight: 56),
              child: Padding(
                padding: const EdgeInsets.symmetric(
                  horizontal: 14,
                  vertical: 10,
                ),
                child: Row(
                  children: <Widget>[
                    Icon(
                      chosen
                          ? Icons.radio_button_checked
                          : Icons.radio_button_off,
                      color: chosen ? c.brandSoftFg : c.fgMuted,
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Text(
                        text,
                        style: RzType.headline.copyWith(
                          color: chosen ? c.brandSoftFg : c.fg,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
