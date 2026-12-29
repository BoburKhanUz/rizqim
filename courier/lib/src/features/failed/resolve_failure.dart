import 'dart:async';

import 'package:courier_data/courier_data.dart';
import 'package:flutter/material.dart';
import 'package:rizqim_api/generated.dart' as gen;
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/error_text.dart';
import '../../shell/notice.dart';
import '../orders/work_widgets.dart';

/// `POST /dispatch/deliveries/{uuid}/resolve-failure` (docs/PHASE7_PLAN.md 7.3) for a courier who may also decide
/// (an owner or a manager who delivers). Online only. The key belongs to the decision on this version of the
/// delivery, so pressing again after no answer sends the same request.
class FailureResolver {
  FailureResolver._();

  static final Expando<Map<String, String>> _keys =
      Expando<Map<String, String>>();

  static Future<void> send(
    CourierServices services,
    Delivery d, {
    required bool retry,
  }) async {
    final CourierStore store = services.store;
    final Map<String, String> keys = _keys[store] ??= <String, String>{};
    final String intent = '${d.uuid} ${d.version} $retry';
    final String key = keys[intent] ??= uuidV7(services.clock());
    try {
      await services.client.api.dispatch.dispatchDeliveryResolveFailure(
        uuid: d.uuid,
        idempotencyKey: key,
        body: gen.DispatchResolveFailureRequest(
          decision: retry
              ? gen.FailureDecision.retry
              : gen.FailureDecision.cancel,
          version: d.version,
        ),
      );
      keys.remove(intent);
    } on Object catch (e) {
      final CourierApiException error = CourierApiException.from(e);
      // 409 without a reason: the first request with this key is still running
      final bool running = error.statusCode == 409 && error.reasonCode == null;
      if (!error.isTransient && !running) keys.remove(intent);
      throw error;
    }
  }
}

/// The two decisions about a failed delivery, for a person who has the permission; nothing for everybody else.
class ResolveFailure extends StatefulWidget {
  const ResolveFailure({super.key, required this.delivery});

  final Delivery delivery;

  @override
  State<ResolveFailure> createState() => _ResolveFailureState();
}

class _ResolveFailureState extends State<ResolveFailure> {
  bool _busy = false;
  String? _error;

  Future<void> _decide({required bool retry}) async {
    final AppL10n tr = context.tr;
    final CourierServices services = CourierScope.of(context);
    final Delivery d = widget.delivery;
    final bool sure = await askSure(
      context,
      title: tr.t(
        retry ? 'failed.resolve.retryAsk' : 'failed.resolve.cancelAsk',
      ),
      text: tr.t(
        retry ? 'failed.resolve.retryText' : 'failed.resolve.cancelText',
      ),
      yes: tr.t(retry ? 'failed.resolve.retry' : 'failed.resolve.cancel'),
      yesKey: const Key('resolve-sure'),
      danger: !retry,
    );
    if (!sure || !mounted || _busy) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    String? error;
    try {
      await FailureResolver.send(services, d, retry: retry);
    } on CourierApiException catch (e) {
      error = errorText(tr, e);
    }
    // Decided, or decided by somebody else meanwhile: the list knows
    await services.session.store?.refresh();
    if (!mounted) return;
    setState(() {
      _busy = false;
      _error = error;
    });
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final CourierProfile? me = CourierScope.of(context)
        .session
        .store
        ?.me
        ?.courier;
    if (me == null) return const SizedBox.shrink();
    // The food is off the courier's hands: the server refuses `retry`, the store sends the order out again itself
    final bool retry =
        me.permissions.contains('orders.assign_courier') &&
        widget.delivery.times.returnedAt == null;
    final bool cancel = me.canCancelOrders;
    if (!retry && !cancel) return const SizedBox.shrink();
    Widget button(String key, String text, Color color, VoidCallback press) =>
        Padding(
          padding: const EdgeInsets.only(top: 8),
          child: OutlinedButton(
            key: Key(key),
            onPressed: _busy ? null : press,
            style: OutlinedButton.styleFrom(
              minimumSize: const Size.fromHeight(54),
              textStyle: RzType.headline,
              foregroundColor: color,
            ),
            child: Text(tr.t(text), textAlign: TextAlign.center),
          ),
        );
    return WorkCard(
      title: tr.t('failed.resolve.title'),
      children: <Widget>[
        if (_error != null)
          Notice(
            key: const Key('resolve-error'),
            tone: NoticeTone.danger,
            text: _error!,
          ),
        if (retry)
          button(
            'resolve-retry',
            'failed.resolve.retry',
            c.fg,
            () => unawaited(_decide(retry: true)),
          ),
        if (cancel)
          button(
            'resolve-cancel',
            'failed.resolve.cancel',
            c.dangerSoftFg,
            () => unawaited(_decide(retry: false)),
          ),
      ],
    );
  }
}
