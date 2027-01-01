import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/error_text.dart';
import '../../shell/load_view.dart' show SectionHeading;
import '../../shell/notice.dart';
import 'stock_widgets.dart';
import 'stock_words.dart';

/// "Oxirgi kirimlar": one line each; a press opens what came in and the paper it is from. Only to look at.
class ReceiptsList extends StatefulWidget {
  const ReceiptsList({super.key, required this.branchId});

  final int branchId;

  @override
  State<ReceiptsList> createState() => ReceiptsListState();
}

class ReceiptsListState extends State<ReceiptsList> {
  List<StockReceipt>? _receipts;
  String? _next;
  PartnerException? _problem;
  final Set<String> _opened = <String>{};

  /// The last question: an answer to one before is old news.
  int _asked = 0;
  bool _more = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_asked == 0) unawaited(reload());
  }

  Future<void> reload() => _ask(null);

  Future<void> _ask(String? cursor) async {
    final int mine = ++_asked;
    _more = cursor != null;
    try {
      final ReceiptPage page = await PartnerScope.of(context).data.stockPhotos
          .receipts(widget.branchId, cursor: cursor);
      if (!mounted || mine != _asked) return;
      _receipts = <StockReceipt>[
        if (cursor != null) ...?_receipts,
        ...page.receipts,
      ];
      _next = page.nextCursor;
      _problem = null;
    } on PartnerException catch (e) {
      if (!mounted || mine != _asked) return;
      _problem = e;
    }
    setState(() => _more = false);
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final List<StockReceipt>? receipts = _receipts;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        SectionHeading(tr.t('stock.receipts')),
        if (_problem case final PartnerException e) ...<Widget>[
          Notice(
            key: const Key('receipts-problem'),
            tone: NoticeTone.warning,
            text: errorText(tr, e),
            actionKey: const Key('receipts-retry'),
            actionLabel: tr.t('common.retry'),
            onAction: () => unawaited(reload()),
          ),
          const SizedBox(height: 12),
        ] else if (receipts == null)
          Padding(
            padding: const EdgeInsets.all(24),
            child: Center(
              child: CircularProgressIndicator(
                semanticsLabel: tr.t('common.loading'),
              ),
            ),
          ),
        if (receipts != null && receipts.isNotEmpty)
          StockList(
            children: <Widget>[
              for (final StockReceipt r in receipts)
                _Receipt(
                  key: Key('receipt-${r.uuid}'),
                  receipt: r,
                  isOpen: _opened.contains(r.uuid),
                  onTap: () => setState(
                    () => _opened.remove(r.uuid) || _opened.add(r.uuid),
                  ),
                ),
            ],
          )
        else if (receipts != null)
          EmptyState(
            icon: Icons.inventory_2_outlined,
            title: tr.t('stock.receipt.listEmpty'),
          ),
        if (_next != null && _problem == null)
          Center(
            child: QuietButton(
              key: const Key('receipts-more'),
              label: tr.t('stock.receipt.more'),
              onPressed: _more ? null : () => unawaited(_ask(_next)),
            ),
          ),
      ],
    );
  }
}

class _Receipt extends StatelessWidget {
  const _Receipt({
    super.key,
    required this.receipt,
    required this.isOpen,
    required this.onTap,
  });

  final StockReceipt receipt;
  final bool isOpen;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final StockReceipt r = receipt;
    final (:DateTime now, :String timezone) = storeClock(
      PartnerScope.of(context),
    );
    final TextStyle muted = RzType.footnote.copyWith(color: c.fgMuted);
    final TextDecoration? through = r.isVoided
        ? TextDecoration.lineThrough
        : null;
    final TextStyle strong = RzType.body.copyWith(
      color: c.fg,
      fontWeight: FontWeight.w700,
    );
    return Semantics(
      expanded: isOpen,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 11),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              TwoSides(
                left: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Text(
                      whenText(tr, r.receivedAt, now: now, timezone: timezone),
                      style: strong,
                    ),
                    Text(
                      <String>[
                        tr.t('stock.count', <String, Object?>{
                          'n': r.lines.length,
                        }),
                        ?r.createdBy,
                      ].join(' · '),
                      style: muted,
                    ),
                    if (r.isVoided)
                      Text(
                        tr.t('stock.receipt.voided'),
                        style: muted.copyWith(
                          color: c.dangerSoftFg,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                  ],
                ),
                right: Text(
                  r.total == null ? '' : sumText(tr, r.total),
                  style: strong.copyWith(decoration: through),
                ),
              ),
              if (isOpen) ...<Widget>[
                const SizedBox(height: 8),
                for (final ReceiptLine line in r.lines)
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 2),
                    child: TwoSides(
                      left: Text(
                        line.name ?? '—',
                        style: RzType.body.copyWith(
                          color: c.fg,
                          decoration: through,
                        ),
                      ),
                      right: Text(
                        _came(tr, line),
                        style: RzType.body.copyWith(
                          color: c.fgMuted,
                          decoration: through,
                        ),
                      ),
                    ),
                  ),
                for (final String text in <String>[
                  paperOf(tr, r.paper, now: now),
                  if (r.fromExpense) tr.t('stock.receipt.fromExpense'),
                  ?r.note,
                  ?r.voidReason,
                ])
                  if (text.isNotEmpty)
                    Padding(
                      padding: const EdgeInsets.only(top: 6),
                      child: Text(text, style: muted),
                    ),
              ],
            ],
          ),
        ),
      ),
    );
  }

  static String _came(AppL10n tr, ReceiptLine line) {
    final String? unit = switch (line.unit) {
      'g' => 'stock.receipt.uG',
      'kg' => 'stock.receipt.uKg',
      'ml' => 'stock.receipt.uMl',
      'l' => 'stock.receipt.uL',
      'piece' => 'stock.receipt.uPiece',
      _ => null,
    };
    return <String>[
      <String>[
        decimalText(tr, Decimals.short(line.quantity)),
        if (unit != null) tr.t(unit),
      ].join('\u00a0'),
      if (line.amount != null) sumText(tr, line.amount),
    ].join(' · ');
  }
}
