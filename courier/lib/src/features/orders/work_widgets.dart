import 'package:courier_data/courier_data.dart';
import 'package:flutter/material.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/notice.dart';
import 'delivery_words.dart';

bool _largeText(BuildContext context) =>
    MediaQuery.textScalerOf(context).scale(1) >= 1.6;

/// The bottom of a work screen, where the thumb is: at most one big button ([label]), under it a small one for the
/// rare way out. Never two big ones: on a motorbike the wrong one would be pressed.
class ActionBar extends StatelessWidget {
  const ActionBar({
    super.key,
    this.mainKey = const Key('detail-main'),
    this.label,
    this.icon,
    this.onMain,
    this.busy = false,
    this.danger = false,
    this.hint,
    this.due,
    this.lessKey = const Key('detail-less'),
    this.lessLabel,
    this.onLess,
  });

  final Key mainKey;

  /// `null`: there is nothing to press in this state.
  final String? label;
  final IconData? icon;

  /// `null` with a label: not now ([hint] says why).
  final VoidCallback? onMain;
  final bool busy;
  final bool danger;
  final String? hint;

  /// What has to be paid at the till before the button is of use (`CourierStore.cashDue`). The button works all the
  /// same: the server decides, and the money may have been taken a second ago.
  final String? due;
  final Key lessKey;
  final String? lessLabel;
  final VoidCallback? onLess;

  /// With very large text one line as wide as the bar: together with the offline banner more would push the button off
  /// a small screen. The full size is in [CashDueBlock].
  Widget _dueLine(BuildContext context) {
    final Widget line = Text(
      dueText(context.tr, due!),
      key: const Key('bar-due'),
      style: RzType.headline.copyWith(color: context.rz.fg),
      textAlign: TextAlign.center,
    );
    return _largeText(context)
        ? FittedBox(fit: BoxFit.scaleDown, child: line)
        : line;
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    if (label == null && lessLabel == null && hint == null) {
      return const SizedBox.shrink();
    }
    return DecoratedBox(
      decoration: BoxDecoration(
        color: c.surface,
        border: Border(top: BorderSide(color: c.line)),
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              if (due != null)
                Padding(
                  padding: const EdgeInsets.only(bottom: 8),
                  child: _dueLine(context),
                ),
              if (hint != null)
                Padding(
                  padding: const EdgeInsets.only(bottom: 8),
                  child: Text(
                    hint!,
                    style: RzType.body.copyWith(color: c.fg),
                    textAlign: TextAlign.center,
                  ),
                ),
              if (label != null)
                FilledButton(
                  key: mainKey,
                  onPressed: busy ? null : onMain,
                  style: FilledButton.styleFrom(
                    minimumSize: const Size.fromHeight(68),
                    padding: const EdgeInsets.symmetric(
                      horizontal: 12,
                      vertical: 10,
                    ),
                    textStyle: RzType.title,
                    backgroundColor: danger ? c.danger : null,
                    foregroundColor: danger ? c.onDanger : null,
                  ),
                  child: busy
                      ? const SizedBox.square(
                          dimension: 28,
                          child: CircularProgressIndicator(strokeWidth: 3),
                        )
                      : Row(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: <Widget>[
                            if (icon != null) ...<Widget>[
                              Icon(icon, size: 28),
                              const SizedBox(width: 10),
                            ],
                            Flexible(
                              child: Text(label!, textAlign: TextAlign.center),
                            ),
                          ],
                        ),
                ),
              if (lessLabel != null)
                Padding(
                  // Away from the big one
                  padding: const EdgeInsets.only(top: 8),
                  child: TextButton(
                    key: lessKey,
                    onPressed: busy ? null : onLess,
                    style: TextButton.styleFrom(
                      minimumSize: const Size.fromHeight(48),
                      foregroundColor: c.fg,
                    ),
                    child: Text(lessLabel!, textAlign: TextAlign.center),
                  ),
                )
              else
                const SizedBox(height: 4),
            ],
          ),
        ),
      ),
    );
  }
}

/// What the courier pays at the till before the food is theirs, and what happens then. Nothing when nothing is due.
class CashDueBlock extends StatelessWidget {
  const CashDueBlock({super.key, required this.deliveryUuid});

  final String deliveryUuid;

  @override
  Widget build(BuildContext context) {
    final CourierStore? store = CourierScope.of(context).session.store;
    final String? due = store?.cashDue(deliveryUuid);
    if (store == null || due == null) return const SizedBox.shrink();
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final DateTime? asOf = store.unanswered == null ? null : store.cashAsOf;
    return Semantics(
      container: true,
      liveRegion: true,
      child: DecoratedBox(
        key: const Key('money-due'),
        decoration: BoxDecoration(
          color: c.dangerSoft,
          borderRadius: BorderRadius.circular(RzRadius.card),
        ),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Row(
            children: <Widget>[
              // With large text the sum needs the whole line
              if (!_largeText(context)) ...<Widget>[
                Icon(Icons.point_of_sale, size: 32, color: c.dangerSoftFg),
                const SizedBox(width: 14),
              ],
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: 4,
                  children: <Widget>[
                    Text(
                      dueText(tr, due),
                      style: RzType.title.copyWith(color: c.dangerSoftFg),
                    ),
                    Text(
                      tr.t('cash.due.text'),
                      style: RzType.body.copyWith(color: c.dangerSoftFg),
                    ),
                    if (asOf != null)
                      Text(
                        tr.t('cash.asOf.old', <String, Object?>{
                          'time': formatDateTime(
                            asOf,
                            locale: localeOf(tr),
                            now: store.now(),
                          ),
                        }),
                        key: const Key('money-due-old'),
                        style: RzType.body.copyWith(color: c.dangerSoftFg),
                      ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The money, said so that it cannot be read two ways: take this much, or take nothing. Above it what the courier pays
/// in first, while there is something ([CashDueBlock]).
class MoneyBlock extends StatelessWidget {
  const MoneyBlock({
    super.key,
    required this.payment,
    this.unpaid = false,
    this.deliveryUuid,
  });

  MoneyBlock.of(Delivery d, {Key? key})
    : this(
        key: key,
        payment: d.payment,
        unpaid: d.flags.unpaidOnline,
        deliveryUuid: d.uuid,
      );

  final DeliveryPayment payment;
  final String? deliveryUuid;

  /// `flags.unpaid_online`.
  final bool unpaid;

  @override
  Widget build(BuildContext context) {
    final String? uuid = deliveryUuid;
    final CourierStore? store = CourierScope.of(context).session.store;
    if (uuid == null || store?.cashDue(uuid) == null) return _money(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: <Widget>[
        CashDueBlock(deliveryUuid: uuid),
        _money(context),
      ],
    );
  }

  Widget _money(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    if (payment.collectsCash) {
      return _box(
        key: const Key('money-collect'),
        back: c.warning,
        front: c.onWarning,
        icon: Icons.payments_outlined,
        label: tr.t('orders.money.collect'),
        big: moneyText(tr, payment.cashToCollect),
      );
    }
    if (unpaid || (!payment.paid && !payment.isCash)) {
      return _box(
        key: const Key('money-unpaid'),
        back: c.danger,
        front: c.onDanger,
        icon: Icons.money_off,
        big: tr.t('orders.money.unpaid'),
        text: tr.t('orders.money.unpaid.text'),
      );
    }
    return _box(
      key: const Key('money-paid'),
      back: c.success,
      front: c.onSuccess,
      icon: Icons.check_circle_outline,
      big: tr.t('orders.money.paid'),
      text: tr.t('orders.money.paid.text'),
    );
  }

  Widget _box({
    required Key key,
    required Color back,
    required Color front,
    required IconData icon,
    String? label,
    required String big,
    String? text,
  }) => Semantics(
    container: true,
    child: DecoratedBox(
      key: key,
      decoration: BoxDecoration(
        color: back,
        borderRadius: BorderRadius.circular(RzRadius.card),
      ),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Row(
          children: <Widget>[
            Icon(icon, size: 36, color: front),
            const SizedBox(width: 14),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  if (label != null)
                    Text(label, style: RzType.headline.copyWith(color: front)),
                  Text(big, style: RzType.display.copyWith(color: front)),
                  if (text != null)
                    Text(text, style: RzType.headline.copyWith(color: front)),
                ],
              ),
            ),
          ],
        ),
      ),
    ),
  );
}

/// A white card with an optional small title.
class WorkCard extends StatelessWidget {
  const WorkCard({super.key, this.title, required this.children});

  final String? title;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            if (title != null)
              Padding(
                padding: const EdgeInsets.only(bottom: 4),
                child: Text(
                  title!,
                  style: RzType.body.copyWith(color: c.fgMuted),
                ),
              ),
            ...children,
          ],
        ),
      ),
    );
  }
}

/// What the courier did and the server has not confirmed yet.
class PendingNotice extends StatelessWidget {
  const PendingNotice({super.key, required this.actions});

  final List<QueuedAction> actions;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    return Notice(
      tone: NoticeTone.warning,
      text: tr.t('orders.waiting', <String, Object?>{
        'actions': <String>[
          for (final QueuedAction a in actions) actionText(tr, a),
        ].join(', '),
      }),
    );
  }
}

/// An action the server refused: which one, why, what now. Stays until the courier says they saw it.
class IssueNotice extends StatelessWidget {
  IssueNotice(this.issue, {this.named = true})
    : super(key: Key('issue-${issue.opId}'));

  final QueuedAction issue;

  /// With the order's code (in the list; the order's own screen says it already).
  final bool named;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final Widget text = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: <Widget>[
        Text(
          tr.t('orders.issue.title', <String, Object?>{
            'action': actionText(tr, issue),
          }),
          style: RzType.headline.copyWith(color: c.dangerSoftFg),
        ),
        if (named && issue.orderCode != null)
          Text(
            tr.t('orders.code', <String, Object?>{'code': issue.orderCode}),
            style: RzType.body.copyWith(color: c.dangerSoftFg),
          ),
        const SizedBox(height: 4),
        Text(
          refusalText(
            tr,
            issue.outcome!,
            // A part may have been paid since
            due: CourierScope.of(context).session.store
                ?.cashDue(issue.deliveryUuid),
          ),
          style: RzType.body.copyWith(color: c.dangerSoftFg),
        ),
      ],
    );
    return Semantics(
      liveRegion: true,
      container: true,
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: c.dangerSoft,
          borderRadius: BorderRadius.circular(RzRadius.card),
        ),
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 14, 16, 4),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              text,
              Align(
                alignment: AlignmentDirectional.centerEnd,
                child: TextButton(
                  key: Key('issue-ok-${issue.opId}'),
                  onPressed: () =>
                      CourierScope.of(context).store
                          .acknowledgeIssue(issue.opId)
                          // not written: it is shown again after the next start
                          .ignore(),
                  style: TextButton.styleFrom(
                    foregroundColor: c.dangerSoftFg,
                    minimumSize: const Size(64, 48),
                    textStyle: RzType.headline,
                  ),
                  child: Text(tr.t('common.understood')),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// A question before something that is hard to take back. `true`: yes.
Future<bool> askSure(
  BuildContext context, {
  required String title,
  required String text,
  required String yes,
  Key yesKey = const Key('sure'),
  bool danger = false,
}) async {
  final AppL10n tr = context.tr;
  final RzColors c = context.rz;
  final bool? sure = await showDialog<bool>(
    context: context,
    builder: (BuildContext context) => AlertDialog(
      scrollable: true,
      title: Text(title),
      content: Text(text, style: RzType.headline.copyWith(color: c.fg)),
      actionsOverflowButtonSpacing: 8,
      actions: <Widget>[
        TextButton(
          key: const Key('sure-no'),
          onPressed: () => Navigator.of(context).pop(false),
          style: TextButton.styleFrom(minimumSize: const Size(64, 52)),
          child: Text(tr.t('orders.sure.no')),
        ),
        FilledButton(
          key: yesKey,
          onPressed: () => Navigator.of(context).pop(true),
          style: FilledButton.styleFrom(
            minimumSize: const Size(96, 56),
            textStyle: RzType.headline,
            backgroundColor: danger ? c.danger : null,
            foregroundColor: danger ? c.onDanger : null,
          ),
          child: Text(yes, textAlign: TextAlign.center),
        ),
      ],
    ),
  );
  return sure ?? false;
}

/// Writes an action to the journal. `null`: it was not written, and the courier has been told why: nothing was done (no
/// space on the phone, the session ended), or the same step with other content is on its way already.
Future<QueuedAction?> act(
  BuildContext context,
  Future<QueuedAction> Function(CourierStore store) press,
) async {
  final ScaffoldMessengerState messenger = ScaffoldMessenger.of(context);
  final AppL10n tr = context.tr;
  final CourierStore? store = CourierScope.of(context).session.store;
  if (store == null) return null;
  void tell(String key) => messenger
    ..clearSnackBars()
    ..showSnackBar(SnackBar(content: Text(tr.t(key))));
  try {
    return await press(store);
  } on ActionAlreadySentException {
    tell('orders.alreadySent');
  } on Object {
    tell('orders.notSaved');
  }
  return null;
}

/// An earlier refusal of the same step is answered by pressing again: it need not be confirmed by hand.
void forgetIssues(CourierStore store, String uuid, CourierOpType type) {
  for (final QueuedAction a in store.issues.toList()) {
    if (a.deliveryUuid == uuid && a.type == type) {
      store.acknowledgeIssue(a.opId).ignore();
    }
  }
}

final Expando<Map<String, int>> _calls = Expando<Map<String, int>>();

/// How often the courier called the customer of a delivery from this app (`call_attempts` of a failure). In memory
/// only: a number for the store, not a proof.
int callsOf(CourierStore store, String uuid) => _calls[store]?[uuid] ?? 0;

void countCall(CourierStore store, String uuid) {
  final Map<String, int> all = _calls[store] ??= <String, int>{};
  all[uuid] = (all[uuid] ?? 0) + 1;
}
