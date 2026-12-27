import 'dart:async';

import 'package:courier_data/courier_data.dart';
import 'package:flutter/material.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/notice.dart';
import '../../shell/wait.dart';
import '../alerts/decline_sheet.dart' show ChoiceRow;
import '../onboarding/nav_sheet.dart';
import '../orders/delivery_words.dart';
import '../orders/work_widgets.dart';

/// Why the order could not be handed over. The store's wait at the door runs here (docs/PHASE7_PLAN.md 5.2, move 8);
/// a wrong address needs neither the door nor the wait.
class FailedPage extends StatefulWidget {
  const FailedPage({super.key, required this.deliveryUuid});

  final String deliveryUuid;

  @override
  State<FailedPage> createState() => _FailedPageState();
}

class _FailedPageState extends State<FailedPage> {
  static const String _wrongAddress = 'wrong_address';

  final TextEditingController _note = TextEditingController();
  String? _reason;
  bool _busy = false;

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  Future<void> _send(CourierStore store, Delivery d, String reason) async {
    final AppL10n tr = context.tr;
    final bool sure = await askSure(
      context,
      title: tr.t('failed.ask'),
      text: tr.t('failed.askText', <String, Object?>{
        'reason': failReasonText(tr, reason),
      }),
      yes: tr.t('failed.yes'),
      yesKey: const Key('failed-sure'),
      danger: true,
    );
    if (!sure || !mounted || _busy) return;
    setState(() => _busy = true);
    forgetIssues(store, d.uuid, CourierOpType.failed);
    final int calls = callsOf(store, d.uuid);
    final String note = _note.text.trim();
    final QueuedAction? action = await act(
      context,
      (CourierStore s) => s.failed(
        d.uuid,
        reason: reason,
        note: note.isEmpty ? null : note,
        callAttempts: calls == 0 ? null : calls,
      ),
    );
    if (!mounted) return;
    if (action == null) {
      setState(() => _busy = false);
    } else {
      Navigator.of(context).pop();
    }
  }

  Future<void> _call(CourierStore store, String uuid, String phone) async {
    if (await openCall(context, phone)) countCall(store, uuid);
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final CourierServices services = CourierScope.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(tr.t('failed.title'))),
      body: ListenableBuilder(
        listenable: services.session,
        builder: (BuildContext context, Widget? _) {
          final CourierStore? store = services.session.store;
          if (store == null) return const SizedBox.shrink();
          final Delivery? d = store.delivery(widget.deliveryUuid);
          final bool ours =
              d != null &&
              !d.isHandingOver &&
              (d.state == DeliveryState.pickedUp ||
                  d.state == DeliveryState.atCustomer);
          if (!ours) return _busy ? const SizedBox.shrink() : _changed(tr);
          return _form(tr, store, d);
        },
      ),
    );
  }

  Widget _changed(AppL10n tr) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: <Widget>[
      Expanded(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(12),
          child: Notice(
            key: const Key('failed-changed'),
            tone: NoticeTone.warning,
            text: tr.t('failed.changed'),
          ),
        ),
      ),
      ActionBar(
        mainKey: const Key('failed-back'),
        label: tr.t('failed.back'),
        onMain: () => Navigator.of(context).pop(),
      ),
    ],
  );

  Widget _form(AppL10n tr, CourierStore store, Delivery d) {
    final RzColors c = context.rz;
    final CourierSettings? settings = store.settings;
    final bool there = d.state == DeliveryState.atCustomer;
    final List<String> reasons = <String>[
      for (final String code in settings?.failReasons ?? const <String>[])
        if (there || code == _wrongAddress) code,
    ];
    final String? reason = reasons.length == 1 ? reasons.single : _reason;
    final String? phone = d.customer?.phone;
    return WaitBuilder(
      left: () {
        final DateTime? since = d.times.arrivedAt;
        if (since == null || reason == _wrongAddress) return null;
        final Duration left = since
            .add(Duration(seconds: settings?.failWaitS ?? 600))
            .difference(store.now());
        return left > Duration.zero ? left : null;
      },
      builder: (BuildContext context, Duration? left) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          Expanded(
            child: SingleChildScrollView(
              padding: const EdgeInsets.all(12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: <Widget>[
                  if (!there)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 8),
                      child: Notice(text: tr.t('failed.onTheWay')),
                    ),
                  if (phone != null)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 8),
                      child: OutlinedButton.icon(
                        key: const Key('failed-call'),
                        onPressed: () => unawaited(_call(store, d.uuid, phone)),
                        style: OutlinedButton.styleFrom(
                          minimumSize: const Size.fromHeight(56),
                          textStyle: RzType.headline,
                          foregroundColor: c.fg,
                        ),
                        icon: const Icon(Icons.call_outlined),
                        label: Text(
                          tr.t('failed.call'),
                          textAlign: TextAlign.center,
                        ),
                      ),
                    ),
                  for (final String code in reasons)
                    ChoiceRow(
                      key: Key('failed-reason-$code'),
                      text: failReasonText(tr, code),
                      chosen: reason == code,
                      onTap: _busy
                          ? null
                          : () => setState(() => _reason = code),
                    ),
                  const SizedBox(height: 8),
                  TextField(
                    key: const Key('failed-note'),
                    controller: _note,
                    enabled: !_busy,
                    maxLength: CourierStore.maxNote,
                    minLines: 1,
                    maxLines: 4,
                    textCapitalization: TextCapitalization.sentences,
                    style: RzType.headline.copyWith(color: c.fg),
                    decoration: InputDecoration(labelText: tr.t('failed.note')),
                  ),
                ],
              ),
            ),
          ),
          ActionBar(
            mainKey: const Key('failed-send'),
            danger: true,
            hint: left == null
                ? null
                : tr.t('failed.wait', <String, Object?>{
                    'time': waitLabel(left),
                  }),
            label: tr.t('failed.send'),
            busy: _busy,
            onMain: reason == null || left != null
                ? null
                : () => unawaited(_send(store, d, reason)),
          ),
        ],
      ),
    );
  }
}
