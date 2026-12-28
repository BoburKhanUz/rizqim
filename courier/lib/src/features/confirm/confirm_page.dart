import 'dart:async';

import 'package:courier_data/courier_data.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/notice.dart';
import '../onboarding/nav_sheet.dart';
import '../orders/delivery_words.dart';
import '../orders/work_widgets.dart';

/// The question before "delivered", which can never be taken back: the money, the customer's code where the store
/// asks for one, and one big answer. Works offline: a code that cannot be checked now is checked by the store later.
class ConfirmPage extends StatefulWidget {
  const ConfirmPage({super.key, required this.deliveryUuid});

  final String deliveryUuid;

  @override
  State<ConfirmPage> createState() => _ConfirmPageState();
}

class _ConfirmPageState extends State<ConfirmPage> {
  static const int _codeLength = 4;

  final TextEditingController _code = TextEditingController();

  /// The delivery as it was when it was last ours to hand over.
  Delivery? _last;
  bool _busy = false;
  String? _error;
  bool _locked = false;

  @override
  void dispose() {
    _code.dispose();
    super.dispose();
  }

  Future<void> _deliver(Delivery d) async {
    final CourierStore? store = CourierScope.of(context).session.store;
    if (store == null || _busy) return;
    final AppL10n tr = context.tr;
    final String code = _code.text;
    FocusScope.of(context).unfocus();
    setState(() {
      _busy = true;
      _error = null;
    });
    forgetIssues(store, d.uuid, CourierOpType.delivered);
    final QueuedAction? action = await act(
      context,
      (CourierStore s) => s.delivered(
        d.uuid,
        cashCollected: d.payment.collectsCash,
        code: code.isEmpty ? null : code,
      ),
    );
    ActionOutcome? answer;
    // Only a code is worth waiting for: it can be wrong, and the customer is still here
    if (action != null &&
        d.confirmation == ConfirmationMode.byCode &&
        !action.offline) {
      answer = await store.settled(action);
    }
    final bool wrong = answer?.reason == SyncRejectReason.codeInvalid;
    final bool locked = answer?.reason == SyncRejectReason.codeLocked;
    // Said on this screen: not once more in the list
    if (action != null && mounted && (wrong || locked)) {
      store.acknowledgeIssue(action.opId).ignore();
    }
    if (!mounted) return;
    if (action == null || wrong || locked) {
      setState(() {
        _busy = false;
        _locked = _locked || locked;
        if (wrong) {
          _code.clear();
          final Object? left = answer!.data?['attempts_left'];
          _error = left is num
              ? tr.t('confirm.code.wrong', <String, Object?>{
                  'count': left.toInt(),
                })
              : tr.t('reason.code_invalid');
        }
      });
      return;
    }
    // Done, or refused for a reason the order's screen tells
    Navigator.of(context).pop();
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final CourierServices services = CourierScope.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(tr.t('confirm.title'))),
      body: ListenableBuilder(
        listenable: services.session,
        builder: (BuildContext context, Widget? _) {
          final CourierStore? store = services.session.store;
          if (store == null) return const SizedBox.shrink();
          final Delivery? now = store.delivery(widget.deliveryUuid);
          final bool ours =
              now != null &&
              !now.isHandingOver &&
              (now.state.isPickedUp || now.state == DeliveryState.accepted);
          if (ours) _last = now;
          final Delivery? d = _last;
          // While the answer is on its way the delivery reads as delivered already
          if (d == null || (!ours && !_busy)) return _changed(tr);
          return _question(tr, store, d);
        },
      ),
    );
  }

  Widget _frame(List<Widget> children, Widget bar) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: <Widget>[
      Expanded(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(12),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 12,
            children: children,
          ),
        ),
      ),
      bar,
    ],
  );

  Widget _changed(AppL10n tr) => _frame(
    <Widget>[
      Notice(
        key: const Key('confirm-changed'),
        tone: NoticeTone.danger,
        text: tr.t('confirm.changed'),
      ),
    ],
    ActionBar(
      mainKey: const Key('confirm-no'),
      label: tr.t('confirm.back'),
      onMain: () => Navigator.of(context).pop(),
    ),
  );

  Widget _question(AppL10n tr, CourierStore store, Delivery d) {
    final RzColors c = context.rz;
    final bool byCode = d.confirmation == ConfirmationMode.byCode;
    final bool locked = byCode && (_locked || d.codeAttemptsLeft == 0);
    if (locked || d.confirmation == ConfirmationMode.unknown) {
      return _askStore(
        tr,
        d,
        locked ? 'confirm.locked' : 'confirm.unknown',
        key: locked ? 'confirm-locked' : 'confirm-unknown',
      );
    }
    final bool offline = !store.online;
    final int typed = _code.text.length;
    final bool ready =
        !byCode || typed == _codeLength || (offline && typed == 0);
    return _frame(
      <Widget>[
        Text(
          tr.t('confirm.ask', <String, Object?>{'code': d.orderCode}),
          style: RzType.display.copyWith(fontSize: 24, color: c.fg),
        ),
        MoneyBlock.of(d),
        if (byCode) ...<Widget>[
          Text(tr.t('confirm.code.ask'), style: RzType.headline),
          TextField(
            key: const Key('confirm-code'),
            controller: _code,
            enabled: !_busy,
            keyboardType: TextInputType.number,
            textAlign: TextAlign.center,
            autocorrect: false,
            enableSuggestions: false,
            inputFormatters: <TextInputFormatter>[
              FilteringTextInputFormatter.digitsOnly,
              LengthLimitingTextInputFormatter(_codeLength),
            ],
            style: RzType.display.copyWith(
              color: c.fg,
              fontSize: 34,
              letterSpacing: 14,
            ),
            decoration: const InputDecoration(
              hintText: '••••',
              contentPadding: EdgeInsets.symmetric(vertical: 14),
            ),
            onChanged: (String _) => setState(() => _error = null),
          ),
          if (_error != null)
            Notice(
              key: const Key('confirm-error'),
              tone: NoticeTone.danger,
              text: _error!,
            )
          else if (offline)
            Notice(
              key: const Key('confirm-offline-code'),
              tone: NoticeTone.warning,
              text: tr.t(
                store.unanswered == ApiFailure.network
                    ? 'confirm.code.offline'
                    : 'confirm.code.unchecked',
              ),
            ),
        ],
      ],
      ActionBar(
        mainKey: const Key('confirm-yes'),
        label: d.payment.collectsCash
            ? tr.t('confirm.yesCash', <String, Object?>{
                'sum': moneyText(tr, d.payment.cashToCollect),
              })
            : tr.t('confirm.yes'),
        busy: _busy,
        onMain: ready ? () => unawaited(_deliver(d)) : null,
        lessKey: const Key('confirm-no'),
        lessLabel: tr.t('confirm.no'),
        onLess: () => Navigator.of(context).pop(),
      ),
    );
  }

  /// Handing over is the store's to settle now: the courier calls them.
  Widget _askStore(
    AppL10n tr,
    Delivery d,
    String textKey, {
    required String key,
  }) {
    final String? phone = d.pickup.phone;
    return _frame(
      <Widget>[
        Notice(key: Key(key), tone: NoticeTone.danger, text: tr.t(textKey)),
        MoneyBlock.of(d),
      ],
      ActionBar(
        mainKey: Key(phone == null ? 'confirm-no' : 'confirm-call-store'),
        label: tr.t(phone == null ? 'confirm.back' : 'confirm.callStore'),
        icon: phone == null ? null : Icons.call,
        onMain: phone == null
            ? () => Navigator.of(context).pop()
            : () => unawaited(openCall(context, phone)),
      ),
    );
  }
}
