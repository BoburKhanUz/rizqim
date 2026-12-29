import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../orders/order_news.dart';
import '../orders/order_widgets.dart';
import '../orders/order_words.dart';
import 'choice_row.dart';
import 'hold_button.dart';

/// Rejects a new order or cancels an accepted one. The server says first what that does with the customer's money
/// ([CancelPreview]); when money goes back, or the order is paid at all, the button has to be held. No sum is worked
/// out or typed here.
class CancelPage extends StatefulWidget {
  const CancelPage({super.key, required this.data, required this.uuid});

  final PartnerData data;
  final String uuid;

  @override
  State<CancelPage> createState() => _CancelPageState();
}

class _CancelPageState extends State<CancelPage> {
  static const String _other = 'other';
  static const int _maxNote = 500;

  late final OrderWatch _watch;
  late final StreamSubscription<void> _sub;
  static const double _maxPinnedText = 1.3;

  final ScrollController _scroll = ScrollController();
  final TextEditingController _note = TextEditingController();

  CancelPreview? _preview;

  /// The status and the payment of the order, as this phone knew them when [_preview] was asked for.
  (String, bool)? _basis;

  /// What this phone still knew of the order when a refusal brought a newer [_preview]: older than that, no news.
  (String, bool)? _outdated;
  int _asked = 0;
  PartnerException? _previewProblem;
  String? _reason;

  /// Set before anything is awaited: a second press finds it.
  bool _sending = false;
  bool _done = false;
  bool _changedMeanwhile = false;
  PartnerException? _error;

  /// Of this page: the person may have left it, or something may lie over it, when the answer comes.
  ModalRoute<Object?>? _route;

  OrdersRepository get _orders => widget.data.orders;

  @override
  void initState() {
    super.initState();
    _watch = _orders.watch(widget.uuid);
    _sub = _watch.changes.listen((_) => _changed());
    unawaited(_read());
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _route = ModalRoute.of(context);
  }

  @override
  void dispose() {
    unawaited(_sub.cancel());
    _watch.close();
    _note.dispose();
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _read() async {
    final int asked = ++_asked;
    setState(() {
      _preview = null;
      _previewProblem = null;
    });
    CancelPreview? preview;
    PartnerException? problem;
    final (String, bool)? before = _orderNow;
    try {
      preview = await _orders.cancelPreview(widget.uuid);
    } on PartnerException catch (e) {
      problem = e;
    }
    if (!mounted || asked != _asked) return;
    setState(() {
      _preview = preview;
      _previewProblem = problem;
      _basis = before ?? _orderNow;
      _outdated = null;
      // An answer without reasons ("not allowed") is not a choice taken back: the next one may have them again
      if (preview != null &&
          preview.allowed &&
          !preview.reasons.any((CancelReasonOption r) => r.value == _reason)) {
        _reason = null;
      }
    });
    _changed();
  }

  (String, bool)? get _orderNow {
    final PartnerOrder? o = _watch.order;
    return o == null ? null : (o.statusCode, o.isPaid);
  }

  /// What the server said is about one status and one state of the payment. The order has another one now: what was
  /// said does not hold any more, so it is asked again before anything can be pressed.
  void _changed() {
    if (!mounted) return;
    final PartnerOrder? order = _watch.order;
    final CancelPreview? preview = _preview;
    if (!_sending &&
        !_done &&
        order != null &&
        !order.isFinished &&
        preview != null &&
        _orderNow != _basis &&
        _orderNow != _outdated) {
      _changedMeanwhile = true;
      unawaited(_read());
      return;
    }
    setState(() {});
  }

  bool get _noteMissing => _reason == _other && _note.text.trim().isEmpty;

  bool get _ready =>
      !_sending &&
      !_done &&
      (_preview?.allowed ?? false) &&
      _reason != null &&
      !_noteMissing;

  Future<void> _ask({required bool accessible}) async {
    final CancelPreview? preview = _preview;
    if (!_ready || preview == null) return;
    final AppL10n tr = context.tr;
    final bool sure = await askSure(
      context,
      title: tr.t(
        preview.rejecting ? 'cancel.reject.ask' : 'cancel.cancel.ask',
      ),
      text: _moneyText(tr, preview),
      yes: tr.t(preview.rejecting ? 'cancel.reject.yes' : 'cancel.cancel.yes'),
      no: tr.t('cancel.no'),
      danger: true,
    );
    // Another preview while the question was open: it was not about this one
    if (!sure || !mounted || !identical(preview, _preview)) return;
    await _send(held: accessible);
  }

  Future<void> _send({required bool held}) async {
    final CancelPreview? preview = _preview;
    if (!_ready || preview == null) return;
    final OrderNews news = OrderNews.of(widget.data);
    final String code = _watch.order?.shortCode ?? '';
    void tell(NoticeTone tone, String Function(AppL10n tr) text) => news.tell(
      OrderNote(uuid: widget.uuid, code: code, tone: tone, text: text),
    );
    _sending = true;
    setState(() {
      _error = null;
      _changedMeanwhile = false;
    });
    try {
      await _orders.cancel(
        preview,
        reason: _reason!,
        note: _note.text,
        held: held,
      );
      _done = true;
      closeRoute(_route);
      tell(
        NoticeTone.success,
        (AppL10n tr) => tr.t(
          preview.rejecting ? 'cancel.reject.done' : 'cancel.cancel.done',
        ),
      );
    } on PartnerException catch (e) {
      // Left before the answer: whoever pressed it must not believe that it was done
      if (!(_route?.isActive ?? false)) {
        tell(
          NoticeTone.warning,
          (AppL10n tr) => tr.t(
            preview.rejecting ? 'cancel.reject.failed' : 'cancel.cancel.failed',
            <String, Object?>{'text': changeErrorText(tr, e)},
          ),
        );
      }
      if (!mounted) return;
      final CancelPreview? renewed = preview.renewedBy(e.data);
      setState(() {
        _sending = false;
        _error = e;
        // The money is another one: what the server says now is on the screen before the button works again
        if (renewed != null) _take(renewed);
      });
      // What went wrong stands at the top of the form
      if (_scroll.hasClients) _scroll.jumpTo(0);
      // The answer it was built on is spent: ask again what cancelling does now
      if (renewed == null) unawaited(_read());
    }
  }

  void _take(CancelPreview preview) {
    _preview = preview;
    // The order itself is read again right now: with this money it is nothing new
    _outdated = _orderNow;
    _basis = (
      preview.statusCode,
      isSomeMoney(preview.paidAmount) || (_watch.order?.isPaid ?? false),
    );
    if (preview.allowed &&
        !preview.reasons.any((CancelReasonOption r) => r.value == _reason)) {
      _reason = null;
    }
  }

  /// Where the money goes. The server words it in Uzbek, which is shown as it is; in the other languages the same is
  /// said from its codes and amounts, over the server's own sentence.
  String _moneyText(AppL10n tr, CancelPreview p) {
    if (tr.language == AppLanguage.uz || !p.allowed) return p.text;
    final List<String> parts = <String>[
      for (final RefundPart r in p.refunds)
        if (r.route != RefundRoute.none)
          tr.t('cancel.refund.${_routeKey(r.route)}', <String, Object?>{
            'sum': moneyWord(tr, r.amount),
          }),
    ];
    if (parts.isEmpty) {
      return p.refund == RefundRoute.none && !p.holdRequired
          ? tr.t('cancel.refund.none')
          : p.text;
    }
    return parts.join('\n');
  }

  static String _routeKey(RefundRoute r) => switch (r) {
    RefundRoute.balance => 'balance',
    RefundRoute.providerAuto => 'auto',
    RefundRoute.storeOwn => 'store',
    _ => 'manual',
  };

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final PartnerOrder? order = _watch.order;
    final bool rejecting =
        _preview?.rejecting ?? order?.status == OrderStatus.newOrder;
    return Scaffold(
      appBar: AppBar(
        toolbarHeight: OrderTitle.barHeight(context),
        title: OrderTitle(
          title: tr.t(
            rejecting ? 'cancel.reject.title' : 'cancel.cancel.title',
          ),
          code: order?.shortCode,
        ),
      ),
      body: _body(tr, order),
    );
  }

  Widget _body(AppL10n tr, PartnerOrder? order) {
    if (_watch.missing) {
      return OrderClosedPanel(title: tr.t('orders.error.gone'));
    }
    if (order != null && order.isFinished && !_sending) {
      return OrderClosedPanel(
        key: const Key('cancel-finished'),
        title: tr.t('cancel.finished', <String, Object?>{
          'status': orderStatusWord(tr, order),
        }),
      );
    }
    final PartnerException? problem = _previewProblem;
    if (problem != null) {
      return ReadFailedPanel(
        problem: problem,
        onRetry: () => unawaited(_read()),
      );
    }
    final CancelPreview? preview = _preview;
    if (preview == null) return const LoadingPanel();
    if (!preview.allowed) {
      return OrderClosedPanel(
        key: const Key('cancel-not-allowed'),
        icon: Icons.block,
        title: tr.t('cancel.notAllowed'),
        text: preview.text,
      );
    }
    final bool hold = preview.holdRequired || (order?.isPaid ?? false);
    // Where the money goes stays in sight as long as the button can be held. A keyboard needs the place of both: while
    // it is open there is nothing to hold, only a way to put it away
    final bool typing = MediaQuery.viewInsetsOf(context).bottom > 0;
    final bool pinned = hold && !typing;
    final Widget? notice = _error != null
        ? OrderNotice(
            key: const Key('cancel-error'),
            tone: NoticeTone.danger,
            text: changeErrorText(tr, _error!),
          )
        : _changedMeanwhile
        ? OrderNotice(
            key: const Key('cancel-changed'),
            tone: NoticeTone.warning,
            text: tr.t('cancel.changed'),
          )
        : null;
    return Column(
      children: <Widget>[
        if (pinned)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
            // Both ends of the page together have to leave room for the form, whatever size the phone's text has
            child: MediaQuery.withClampedTextScaling(
              maxScaleFactor: _maxPinnedText,
              child: _money(_moneyText(tr, preview), hold: hold),
            ),
          ),
        Expanded(
          key: const Key('cancel-form'),
          child: SingleChildScrollView(
            controller: _scroll,
            keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: <Widget>[
                // Under the money it is about: on a small phone there is no place for it between that and the button
                if (pinned && notice != null)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 12),
                    child: notice,
                  ),
                _form(tr, preview, order, hold: hold, pinned: pinned),
              ],
            ),
          ),
        ),
        BottomPanel(
          children: <Widget>[
            if (!pinned) ?notice,
            if (hold && typing)
              BusyButton(
                key: const Key('cancel-keyboard-done'),
                label: tr.t('cancel.typed'),
                outlined: true,
                onPressed: () => FocusManager.instance.primaryFocus?.unfocus(),
              )
            else if (hold)
              MediaQuery.withClampedTextScaling(
                maxScaleFactor: _maxPinnedText,
                child: HoldButton(
                  key: const Key('cancel-hold'),
                  label: tr.t(
                    preview.rejecting
                        ? 'cancel.reject.hold'
                        : 'cancel.cancel.hold',
                  ),
                  holdingLabel: tr.t('cancel.holding'),
                  semanticsHint: tr.t('cancel.holdHint'),
                  busy: _sending,
                  onHeld: _ready ? () => unawaited(_send(held: true)) : null,
                  onAccessibleHold: () => unawaited(_ask(accessible: true)),
                ),
              )
            else
              BusyButton(
                key: const Key('cancel-send'),
                label: tr.t(
                  preview.rejecting ? 'cancel.reject.yes' : 'cancel.cancel.yes',
                ),
                danger: true,
                busy: _sending,
                onPressed: _ready
                    ? () => unawaited(_ask(accessible: false))
                    : null,
              ),
          ],
        ),
      ],
    );
  }

  Widget _money(String text, {required bool hold}) => OrderNotice(
    key: const Key('cancel-money'),
    tone: hold ? NoticeTone.warning : NoticeTone.info,
    text: text,
  );

  Widget _form(
    AppL10n tr,
    CancelPreview preview,
    PartnerOrder? order, {
    required bool hold,
    required bool pinned,
  }) {
    final RzColors c = context.rz;
    final String money = _moneyText(tr, preview);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        if (order != null)
          Padding(
            padding: const EdgeInsets.only(bottom: 12),
            child: Text(
              '${order.shortCode} · ${moneyWord(tr, order.total)} · '
              '${paymentStatusWord(tr, order)}',
              style: RzType.headline.copyWith(color: c.fg),
            ),
          ),
        if (!pinned) _money(money, hold: hold),
        if (hold && money != preview.text && preview.text.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: Text(
              preview.text,
              key: const Key('cancel-server-text'),
              style: RzType.footnote.copyWith(color: c.fgMuted),
            ),
          ),
        Padding(
          padding: const EdgeInsets.only(top: 16, bottom: 4),
          child: Semantics(
            header: true,
            child: Text(
              tr.t('cancel.reason'),
              style: RzType.title.copyWith(color: c.fg),
            ),
          ),
        ),
        for (final CancelReasonOption r in preview.reasons)
          ChoiceRow(
            key: Key('cancel-reason-${r.value}'),
            text: cancelReasonWord(tr, r.value, label: r.label),
            chosen: _reason == r.value,
            onTap: _sending ? null : () => setState(() => _reason = r.value),
          ),
        const SizedBox(height: 12),
        TextField(
          key: const Key('cancel-note'),
          controller: _note,
          enabled: !_sending,
          maxLength: _maxNote,
          minLines: 1,
          maxLines: 4,
          textCapitalization: TextCapitalization.sentences,
          decoration: InputDecoration(
            labelText: tr.t(
              _reason == _other ? 'cancel.note.needed' : 'cancel.note',
            ),
          ),
          onChanged: (String _) => setState(() {}),
        ),
      ],
    );
  }
}
