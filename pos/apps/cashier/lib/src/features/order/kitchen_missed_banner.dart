import 'dart:async';

import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_ui/pos_ui.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../printing/kitchen_ticket_service.dart';
import '../billing/cashier_ui.dart';

/// "Oshxona cheki chiqmadi": o'z vaqtida o'zi chiqmagan oshxona markalari ([KitchenTicketService.missed]). Har biri "Chiqarish"
/// (hozirgi tarkibi bilan) yoki "Yopish" (oshxonaga aytildi). Sotuvni to'xtatmaydi.
class KitchenMissedBanner extends StatefulWidget {
  const KitchenMissedBanner({
    super.key,
    required this.service,
    required this.bootstrap,
  });

  final KitchenTicketService service;
  final PosBootstrap? Function() bootstrap;

  @override
  State<KitchenMissedBanner> createState() => _KitchenMissedBannerState();
}

class _KitchenMissedBannerState extends State<KitchenMissedBanner> {
  final Set<String> _busy = <String>{};

  Future<void> _run(
    KitchenTicketRequest r,
    Future<String?> Function(KitchenTicketRequest) action,
  ) async {
    setState(() => _busy.add(r.requestId));
    final String? problem = await action(r);
    if (!mounted) return;
    setState(() => _busy.remove(r.requestId));
    if (problem != null) showPosMessage(context, problem);
  }

  String _line(KitchenTicketRequest r) {
    final PosBootstrap? boot = widget.bootstrap();
    final DateTime at = r.requestedAt.toStoreTime();
    final String time =
        '${at.hour.toString().padLeft(2, '0')}:${at.minute.toString().padLeft(2, '0')}';
    final String? code = r.order.shortCode;
    return <String>[
      time,
      if (r.order.dailyNumber case final int n) orderNumberLabel(n),
      if (code != null) '#$code',
      r.order.table?.name ??
          r.orderLabel ??
          (r.order.posChannel == PosChannel.takeaway ? 'Olib ketish' : 'Zal'),
      boot?.station(r.stationId)?.name ?? 'Oshxona',
      switch (r.kind) {
        KitchenTicketKind.sent => '${r.items.length} ta taom',
        KitchenTicketKind.voided => "O'CHIRILDI",
        KitchenTicketKind.moved when r.dishMoved => "KO'CHIRILDI",
        KitchenTicketKind.moved => "STOL O'ZGARDI",
      },
      if (r.takenName != null && r.takenDevice != boot?.device?.uuid)
        "«${r.takenName}» olgan, chiqqani noma'lum"
      else if (r.targetName != null && r.targetDevice != boot?.device?.uuid)
        '«${r.targetName}» chiqarmadi',
    ].join(' · ');
  }

  @override
  Widget build(BuildContext context) => ListenableBuilder(
    listenable: widget.service,
    builder: (BuildContext context, _) {
      final List<KitchenTicketRequest> missed = widget.service.missed;
      if (missed.isEmpty) return const SizedBox.shrink();
      final RzColors c = context.rz;
      return Semantics(
        liveRegion: true,
        child: Material(
          color: Color.alphaBlend(c.warningSoft, c.surface),
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 8, 8),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              mainAxisSize: MainAxisSize.min,
              children: <Widget>[
                Row(
                  children: <Widget>[
                    Icon(Icons.print_disabled_outlined, color: c.warningSoftFg),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Text(
                        'Oshxona cheki chiqmadi (${missed.length}). Oshxona biladimi, tekshiring.',
                        style: RzType.headline.copyWith(color: c.warningSoftFg),
                      ),
                    ),
                  ],
                ),
                for (final KitchenTicketRequest r in missed.take(3))
                  Padding(
                    padding: const EdgeInsets.only(top: 4),
                    child: Row(
                      children: <Widget>[
                        const SizedBox(width: 36),
                        Expanded(
                          child: Text(
                            _line(r),
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: RzType.footnote.copyWith(color: c.fg),
                          ),
                        ),
                        if (widget.service.canPrint(r))
                          RzButton(
                            key: ValueKey<String>(
                              'missed-print-${r.requestId}',
                            ),
                            label: 'Chiqarish',
                            icon: Icons.print_outlined,
                            variant: RzButtonVariant.secondary,
                            onPressed: _busy.contains(r.requestId)
                                ? null
                                : () => unawaited(
                                    _run(r, widget.service.printMissed),
                                  ),
                          ),
                        const SizedBox(width: 4),
                        RzButton(
                          key: ValueKey<String>('missed-close-${r.requestId}'),
                          label: 'Yopish',
                          variant: RzButtonVariant.ghost,
                          onPressed: _busy.contains(r.requestId)
                              ? null
                              : () => unawaited(
                                  _run(r, widget.service.dismissMissed),
                                ),
                        ),
                      ],
                    ),
                  ),
              ],
            ),
          ),
        ),
      );
    },
  );
}

/// Sexda na ekran, na printer bor: undagi taomlar oshxonaga hech qayerdan bormaydi. "Yopish" ilova yopilguncha.
class SilentStationBanner extends StatefulWidget {
  const SilentStationBanner({super.key, required this.text});

  /// Bo'sh — ko'rinmaydi.
  final String text;

  @override
  State<SilentStationBanner> createState() => _SilentStationBannerState();
}

class _SilentStationBannerState extends State<SilentStationBanner> {
  static String? _closed;

  @override
  Widget build(BuildContext context) {
    if (widget.text.isEmpty || _closed == widget.text) {
      return const SizedBox.shrink();
    }
    final RzColors c = context.rz;
    return Material(
      color: Color.alphaBlend(c.warningSoft, c.surface),
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 8, 8, 8),
        child: Row(
          children: <Widget>[
            Icon(Icons.soup_kitchen_outlined, color: c.warningSoftFg),
            const SizedBox(width: 12),
            Expanded(
              child: Text(
                widget.text,
                style: RzType.body.copyWith(color: c.fg),
              ),
            ),
            RzButton(
              label: 'Yopish',
              variant: RzButtonVariant.ghost,
              onPressed: () => setState(() => _closed = widget.text),
            ),
          ],
        ),
      ),
    );
  }
}
