import 'package:flutter/material.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../billing/cashier_ui.dart';

/// The words of [UnseenPaidOrders]. The till speaks Uzbek only and has no language setting: it shows [uz]; the other two
/// wait for one. "Ko'rdim" is the panel's and the partner app's word in each language.
class SeenTexts {
  const SeenTexts._({
    required this.title,
    required this.hint,
    required this.seen,
    required this.paid,
    required this.justNow,
    required this.ago,
    required this.later,
  });

  static final SeenTexts uz = SeenTexts._(
    title: (int n) => "To'langan, hali ko'rilmagan ($n)",
    hint: "Onlayn to'langan, o'zi qabul qilingan. «Ko'rdim» bosilsa, telefonlardagi signal to'xtaydi.",
    seen: "Ko'rdim",
    paid: "To'langan",
    justNow: 'Hozir keldi',
    ago: (int m) => '${minutesLabel(m)} oldin',
    later: "Hozir bo'lmadi. Birozdan keyin yana bosing yoki telefondan javob bering.",
  );

  static final SeenTexts ru = SeenTexts._(
    title: (int n) => 'Оплачено, ещё не просмотрено ($n)',
    hint: 'Оплачено онлайн и принято автоматически. Нажмите «Просмотрено», и сигнал на телефонах прекратится.',
    seen: 'Просмотрено',
    paid: 'Оплачено',
    justNow: 'Только что',
    ago: (int m) =>
        m < 60 ? '$m мин назад' : '${m ~/ 60} ч ${m % 60} мин назад',
    later: 'Сейчас не получилось. Нажмите ещё раз чуть позже или ответьте с телефона.',
  );

  static final SeenTexts en = SeenTexts._(
    title: (int n) => 'Paid, not seen yet ($n)',
    hint: 'Paid online and accepted by itself. Press “Seen” and the alarm on the phones stops.',
    seen: 'Seen',
    paid: 'Paid',
    justNow: 'Just now',
    ago: (int m) => m < 60 ? '$m min ago' : '${m ~/ 60} h ${m % 60} min ago',
    later: 'That did not work now. Press again in a moment, or answer from a phone.',
  );

  final String Function(int count) title;
  final String hint;
  final String seen;
  final String paid;
  final String justNow;
  final String Function(int minutes) ago;
  final String later;
}

/// H2-P (docs/PHASE8_PLAN.md 4.6): the online orders that were paid and accepted by themselves and that nobody has seen
/// yet. The phones of the store ring for them until somebody says "Ko'rdim": here, on a phone or in the panel.
class UnseenPaidOrders extends StatelessWidget {
  const UnseenPaidOrders({
    super.key,
    required this.orders,
    required this.texts,
    required this.busy,
    required this.later,
    required this.ageMinutes,
    required this.onSeen,
  });

  final List<PosOpenOrder> orders;
  final SeenTexts texts;

  /// Pressed, the answer is on its way.
  final Set<String> busy;

  /// The last press did not get through.
  final Set<String> later;
  final int Function(DateTime? at) ageMinutes;
  final void Function(PosOpenOrder order) onSeen;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return PosCard(
      title: texts.title(orders.length),
      color: Color.alphaBlend(c.infoSoft, c.surface),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          Text(
            texts.hint,
            style: RzType.footnote.copyWith(color: c.infoSoftFg),
          ),
          for (final PosOpenOrder o in orders) ...<Widget>[
            const SizedBox(height: 16),
            _row(c, o),
          ],
        ],
      ),
    );
  }

  Widget _row(RzColors c, PosOpenOrder o) {
    final int age = ageMinutes(o.openedAt);
    final String dishes = <String>[
      for (final PosOnlineOrderItem i
          in o.online?.items ?? const <PosOnlineOrderItem>[])
        '${i.quantityLabel ?? ''} × ${i.displayName}',
    ].join(', ');
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: <Widget>[
        Text(
          '#${o.shortCode ?? ''} · ${channelLabel(o.channel)}',
          style: RzType.headline.copyWith(color: c.fg),
        ),
        Text(
          <String>[
            '${texts.paid} ${o.totalPrice.format()}',
            if (age == 0) texts.justNow else texts.ago(age),
          ].join(' · '),
          style: RzType.footnote.copyWith(color: c.fgMuted),
        ),
        if (dishes.isNotEmpty)
          Text(
            dishes,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
            style: RzType.footnote.copyWith(color: c.fg),
          ),
        const SizedBox(height: 8),
        RzButton(
          key: ValueKey<String>('seen-${o.uuid}'),
          label: texts.seen,
          icon: Icons.visibility_outlined,
          fullWidth: true,
          loading: busy.contains(o.uuid),
          onPressed: () => onSeen(o),
        ),
        if (later.contains(o.uuid)) ...<Widget>[
          const SizedBox(height: 4),
          Text(texts.later, style: RzType.footnote.copyWith(color: c.fgMuted)),
        ],
      ],
    );
  }
}
