import 'package:courier_data/courier_data.dart';
import 'package:flutter/material.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/error_text.dart';
import '../../shell/notice.dart';
import '../../shell/wait.dart';
import '../orders/delivery_words.dart';
import '../orders/work_widgets.dart';
import 'decline_sheet.dart';

/// An offer with its answer: how long it stands, from where to where, the money; accept, or decline with a reason.
/// The body of the offer window and of the order's own screen while it is offered. The customer is not known yet
/// (the contract gives them with the acceptance).
class OfferPanel extends StatefulWidget {
  const OfferPanel({
    super.key,
    required this.offer,
    required this.onClose,
    this.onAccepted,
  });

  /// The offer as it was last seen (it may have left the store meanwhile).
  final Delivery offer;

  /// Declined, or over and read.
  final VoidCallback onClose;
  final VoidCallback? onAccepted;

  @override
  State<OfferPanel> createState() => _OfferPanelState();
}

class _OfferPanelState extends State<OfferPanel> {
  bool _busy = false;
  String? _error;

  /// The server's word that it is over.
  String? _over;

  Future<void> _accept() async {
    final CourierStore? store = CourierScope.of(context).session.store;
    if (store == null || _busy) return;
    final AppL10n tr = context.tr;
    setState(() {
      _busy = true;
      _error = null;
    });
    String? error;
    String? over;
    try {
      await store.accept(widget.offer.uuid);
    } on CourierApiException catch (e) {
      switch (e.reason) {
        case RefusalReason.offerExpired || RefusalReason.notAssigned:
          over = errorText(tr, e);
        default:
          error = errorText(tr, e);
      }
    } on StateError {
      return; // the session ended: the shell closes everything
    }
    if (!mounted) return;
    setState(() {
      _busy = false;
      _error = error;
      _over = over;
    });
    if (error == null && over == null) widget.onAccepted?.call();
  }

  Future<void> _decline() async {
    if (await declineDelivery(context, widget.offer.uuid) && mounted) {
      widget.onClose();
    }
  }

  @override
  Widget build(BuildContext context) {
    final CourierServices services = CourierScope.of(context);
    final Delivery d = widget.offer;
    return ListenableBuilder(
      listenable: services.session,
      builder: (BuildContext context, Widget? _) {
        final CourierStore? store = services.session.store;
        if (store == null) return const SizedBox.shrink();
        return WaitBuilder(
          left: () {
            if (_over != null || store.delivery(d.uuid) == null) return null;
            final DateTime? end = d.offerExpiresAt;
            // Without a time it stands until it is answered; the clock face is then left out
            if (end == null) return const Duration(days: 1);
            final Duration left = end.difference(store.now());
            return left > Duration.zero ? left : null;
          },
          builder: (BuildContext context, Duration? left) =>
              _content(context, store, d, _busy ? left ?? Duration.zero : left),
        );
      },
    );
  }

  Widget _content(
    BuildContext context,
    CourierStore store,
    Delivery d,
    Duration? left,
  ) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final bool over = left == null;
    final CourierSettings? settings = store.settings;
    final String? trip = tripText(tr, d);
    final int pieces = d.items.fold(
      0,
      (int n, DeliveryItem i) => n + i.quantity,
    );
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        Expanded(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 10,
              children: <Widget>[
                if (over)
                  Notice(
                    key: const Key('offer-over'),
                    tone: NoticeTone.warning,
                    text: _over ?? tr.t('alerts.offer.over'),
                  )
                else if (d.offerExpiresAt != null)
                  _countdown(tr, c, left, settings?.offerTimeoutS ?? 180),
                if (_error != null)
                  Notice(
                    key: const Key('offer-error'),
                    tone: NoticeTone.danger,
                    text: _error!,
                  ),
                // A RIZQIM courier's order is always paid: what matters is what the way brings
                if (!store.isFleet)
                  MoneyBlock.of(d)
                else if (d.earning != null)
                  WorkCard(
                    children: <Widget>[
                      Text(
                        tr.t('alerts.offer.earning', <String, Object?>{
                          'sum': moneyText(tr, d.earning!),
                        }),
                        key: const Key('offer-earning'),
                        style: RzType.display,
                      ),
                    ],
                  ),
                WorkCard(
                  children: <Widget>[
                    _place(
                      c,
                      Icons.storefront,
                      tr.t('alerts.offer.from'),
                      <String>[
                        d.pickup.branchName,
                        ?d.pickup.address,
                      ].where((String s) => s.isNotEmpty).join('\n'),
                      name: d.storeName,
                    ),
                    if (d.dropoff != null) ...<Widget>[
                      const SizedBox(height: 14),
                      _place(
                        c,
                        Icons.location_on_outlined,
                        tr.t('alerts.offer.to'),
                        d.dropoff!.address,
                      ),
                    ],
                    if (trip != null) ...<Widget>[
                      const SizedBox(height: 14),
                      Row(
                        children: <Widget>[
                          Icon(Icons.route_outlined, color: c.fgMuted),
                          const SizedBox(width: 12),
                          Expanded(child: Text(trip, style: RzType.title)),
                        ],
                      ),
                    ],
                  ],
                ),
                WorkCard(
                  children: <Widget>[
                    Text(
                      tr.t('alerts.offer.items', <String, Object?>{
                        'code': d.orderCode,
                        'count': pieces,
                      }),
                      style: RzType.headline,
                    ),
                    if (d.earning != null && !store.isFleet)
                      Text(
                        tr.t('alerts.offer.earning', <String, Object?>{
                          'sum': moneyText(tr, d.earning!),
                        }),
                        style: RzType.headline,
                      ),
                  ],
                ),
              ],
            ),
          ),
        ),
        if (over)
          ActionBar(
            mainKey: const Key('offer-over-close'),
            label: tr.t('common.close'),
            onMain: widget.onClose,
          )
        else
          ActionBar(
            mainKey: const Key('offer-accept'),
            label: tr.t('alerts.offer.accept'),
            icon: Icons.check,
            busy: _busy,
            onMain: _accept,
            lessKey: const Key('offer-decline'),
            lessLabel: settings?.declineEnabled ?? false
                ? tr.t('alerts.offer.decline')
                : null,
            onLess: _decline,
          ),
      ],
    );
  }

  Widget _countdown(AppL10n tr, RzColors c, Duration left, int whole) {
    final bool soon = left < const Duration(seconds: 30);
    return DecoratedBox(
      decoration: BoxDecoration(
        color: soon ? c.danger : c.brand,
        borderRadius: BorderRadius.circular(RzRadius.card),
      ),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            Row(
              children: <Widget>[
                Expanded(
                  child: Text(
                    tr.t('alerts.offer.left'),
                    style: RzType.headline.copyWith(
                      color: soon ? c.onDanger : c.onBrand,
                    ),
                  ),
                ),
                const SizedBox(width: 8),
                Text(
                  waitLabel(left),
                  key: const Key('offer-countdown'),
                  style: RzType.display.copyWith(
                    fontSize: 36,
                    height: 1.1,
                    color: soon ? c.onDanger : c.onBrand,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 10),
            ExcludeSemantics(
              child: LinearProgressIndicator(
                value: whole <= 0
                    ? 0
                    : (left.inSeconds / whole).clamp(0, 1).toDouble(),
                minHeight: 8,
                borderRadius: BorderRadius.circular(4),
                color: soon ? c.onDanger : c.onBrand,
                backgroundColor: (soon ? c.onDanger : c.onBrand).withValues(
                  alpha: 0.3,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// [name]: the store's, where the courier works for many.
  Widget _place(
    RzColors c,
    IconData icon,
    String label,
    String text, {
    String? name,
  }) => Row(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: <Widget>[
      Icon(icon, color: c.fgMuted),
      const SizedBox(width: 12),
      Expanded(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: <Widget>[
            Text(label, style: RzType.body.copyWith(color: c.fgMuted)),
            if (name != null)
              Text(name, key: const Key('offer-store'), style: RzType.display),
            Text(text, style: RzType.title),
          ],
        ),
      ),
    ],
  );
}
