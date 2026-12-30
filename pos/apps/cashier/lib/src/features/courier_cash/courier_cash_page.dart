import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../shell/approval_dialog.dart';
import '../../shell/limited_mode.dart';
import '../../shell/pos_scope.dart';
import '../billing/cashier_ui.dart';
import '../billing/receipts.dart';
import 'courier_cash_attempt.dart';

/// The courier's money must not be rung up as a sale (docs/PHASE7_K2_PLAN.md: an online order has no payment at the
/// till; a sale instead of a receive makes the Z short).
const String courierCashNotASale =
    "Kuryer topshirgan pulni sotuv qilib urmang va kirim qilib yozmang: u faqat shu yerda kiritiladi. Aks holda pul "
    "ikki marta hisoblanadi va kassa kam chiqadi.";

const String _courierPayoutNote =
    "Kuryerga qaytarilgan pulni chiqim qilib yozmang: u faqat shu yerda yoziladi.";

/// Whose couriers: a movement kept on the device is only ever shown and sent in its own store.
int courierCashStore(PosSession session) =>
    session.bootstrap?.store.id ?? session.terminal?.store?.id ?? 0;

/// K2-P: "Kuryerdan pul qabul qilish" and "Kuryerga qaytarish": choose the courier, see the sum, count, confirm. The
/// money goes into (or out of) the open shift's drawer; [CourierCashAttempt] sees that it does so once.
class CourierCashPage extends StatefulWidget {
  const CourierCashPage({super.key, required this.direction, this.onDone});

  final CourierCashDirection direction;

  /// Money was written: the shift behind this page reads its numbers again.
  final VoidCallback? onDone;

  @override
  State<CourierCashPage> createState() => _CourierCashPageState();
}

class _CourierCashPageState extends State<CourierCashPage>
    with RefreshingState {
  final TextEditingController _amount = TextEditingController();
  final TextEditingController _note = TextEditingController();
  final Map<int, CourierCashAttempt> _attempts = <int, CourierCashAttempt>{};
  List<PosCourierAccount>? _accounts;
  PosException? _error;
  PosCourierAccount? _picked;
  String? _refusal;
  bool _started = false;
  bool _sending = false;

  /// [_sending] is an unanswered request going again.
  bool _resending = false;

  /// [_sending] waits for a person (the question, the manager's PIN), not for the server.
  bool _asking = false;

  /// What the disk kept from an earlier run has been read (or given up on): nothing is offered before.
  bool _keptRead = false;

  /// The server has no such courier or shift: only a person can end this one.
  bool _notFound = false;

  UnansweredCourierCash get _kept => _scope.services.courierCash;

  /// The person changes only with this page gone.
  late final int _store = courierCashStore(_scope.session);

  CourierCashSlot _slotOf(PosCourierAccount a) =>
      CourierCashSlot(_store, widget.direction, a.courierId);

  PosScope get _scope => PosScope.of(context);
  bool get _receive => widget.direction == CourierCashDirection.receive;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    startRefreshing(
      _scope.realtime,
      filter: (PosEvent e) => e is PosCourierCashChanged,
      pollInterval: const Duration(seconds: 30),
    );
    unawaited(refresh());
    unawaited(
      _kept.load().then((_) {
        if (mounted) setState(() => _keptRead = true);
      }),
    );
  }

  @override
  void dispose() {
    _amount.dispose();
    _note.dispose();
    super.dispose();
  }

  @override
  Future<void> refresh() async {
    try {
      final List<PosCourierAccount> list = await _scope.data.courierCash
          .accounts();
      if (!mounted) return;
      setState(() {
        _accounts = list;
        _error = null;
        final PosCourierAccount? picked = _picked;
        if (picked != null) {
          // Off the list: nothing on the account any more
          _picked =
              list
                  .where(
                    (PosCourierAccount a) => a.courierId == picked.courierId,
                  )
                  .firstOrNull ??
              PosCourierAccount(
                courierId: picked.courierId,
                name: picked.name,
                active: picked.active,
              );
        }
      });
    } on PosException catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  PosMoney _most(PosCourierAccount a) =>
      _receive ? a.maxReceivable : a.maxPayout;

  /// What the courier has to hand over, or what there is to give back: named and offered, never filled in.
  PosMoney _expected(PosCourierAccount a) =>
      _receive ? a.toHandOver : a.maxPayout;

  CourierCashAttempt _attemptOf(PosCourierAccount a) =>
      _attempts[a.courierId] ??= () {
        final PosScope scope = _scope;
        final PosCourierCashRepository cash = scope.data.courierCash;
        return CourierCashAttempt(
          slot: _slotOf(a),
          staffId: scope.session.staffId,
          kept: _kept,
          newKey: scope.data.http.newKey,
          send: (CourierCashRequest r, String key, String? token) =>
              (_receive ? cash.receive : cash.payout)(
                a.courierId,
                amount: r.amount,
                shiftUuid: r.shiftUuid,
                note: r.note,
                idempotencyKey: key,
                approvalToken: token,
              ),
        );
      }();

  void _pick(PosCourierAccount? a) => setState(() {
    _picked = a;
    _refusal = null;
    _notFound = false;
    _amount.clear();
    _note.clear();
  });

  Future<ApprovalToken?> _approve(String permission, PosException cause) async {
    if (!mounted) return null;
    setState(() => _asking = true);
    final ApprovalToken? token = await showManagerApproval(
      context,
      permission: permission,
      approvals: _scope.data.approvals,
      reason: cause is PosApprovalRejected ? cause.message : null,
    );
    if (mounted) setState(() => _asking = false);
    return token;
  }

  /// The button under the counted sum.
  Future<void> _confirm(PosCourierAccount a) async {
    final PosMoney? amount = parseMoney(_amount.text);
    final String? shift = _scope.session.shift?.uuid;
    if (_sending || amount == null || !amount.isPositive || shift == null) {
      return;
    }
    // Before the question: a second press finds the first one
    setState(() {
      _sending = true;
      _asking = true;
      _refusal = null;
    });
    final String note = _note.text.trim();
    final bool sure = await confirmAction(
      context,
      title: _receive ? 'Kuryerdan pul qabul qilish' : 'Kuryerga qaytarish',
      message: _receive
          ? "${a.name}: ${amount.format()} qabul qilinadi. Pulni sanadingizmi?"
          : "${a.name}: kassadan ${amount.format()} qaytariladi. Davom etamizmi?",
      confirmLabel: _receive ? 'Ha, sanadim' : 'Ha, qaytarish',
    );
    if (!mounted) return;
    setState(() {
      _asking = false;
      _sending = sure;
    });
    if (!sure) return;
    await _send(
      a,
      () => _attemptOf(a).run(
        CourierCashRequest(
          amount: amount,
          shiftUuid: shift,
          courierName: a.name,
          note: note.isEmpty ? null : note,
        ),
        approve: _approve,
      ),
    );
  }

  /// "Qayta yuborish" under an unanswered request.
  Future<void> _resend(PosCourierAccount a) async {
    if (_sending) return;
    setState(() {
      _sending = true;
      _resending = true;
      _refusal = null;
      _notFound = false;
    });
    // The lost answer has put the till into the limited mode: this read finds the connection back
    await refresh();
    if (!mounted) return;
    if (limitedMode(context)) {
      setState(() {
        _sending = false;
        _resending = false;
        _refusal = offlineOnlyReason;
      });
      return;
    }
    await _send(a, () => _attemptOf(a).resend(approve: _approve));
  }

  Future<void> _send(
    PosCourierAccount a,
    Future<CourierCashDone?> Function() send,
  ) async {
    final PosScope scope = _scope;
    try {
      final CourierCashDone? done = await send();
      if (done != null) {
        ReceiptPrinter(scope).openDrawer();
        widget.onDone?.call();
      }
      if (!mounted) return;
      showPosMessage(
        context,
        done == null
            ? "Bu amal yakunlangan: ro'yxat yangilandi."
            : _receive
            ? '${a.name}: ${done.request.amount.format()} qabul qilindi.'
            : '${a.name}: ${done.request.amount.format()} qaytarildi.',
      );
      _pick(null);
    } on PosApprovalCancelled {
      // The window was closed: nothing was written, the form stays
      if (mounted && _resending) {
        setState(
          () => _refusal = _receive
              ? "Server javob berdi: bu pul yozilmagan. Pul kassada bo'lsa, uni qaytadan kiriting."
              : 'Server javob berdi: bu pul yozilmagan. Pul kuryerga berilgan bo\'lsa, uni qaytadan kiriting.',
        );
      }
    } on PosException catch (e) {
      if (!mounted) return;
      setState(() {
        _refusal = _wordsOf(e, a);
        _notFound = e is PosNotFound && _attemptOf(a).pending != null;
      });
      if (e.reason == PosReasons.shiftClosed) {
        await reloadShift(scope);
        widget.onDone?.call();
      }
    } finally {
      if (mounted) {
        setState(() {
          _sending = false;
          _resending = false;
        });
      }
    }
    if (mounted) await refresh();
  }

  /// What to tell the cashier; `null`: the notice about the unanswered request says it.
  String? _wordsOf(PosException e, PosCourierAccount a) {
    if (_attemptOf(a).pending != null) return _whyStillOpen(e);
    final PosMoney? cash = PosMoney.tryParse(e.data['expected_cash']);
    return switch (e) {
      final PosValidationException v => v.firstError,
      _ when e.reason == PosReasons.busy =>
        '${e.message} Pul hali yozilmadi: shu tugmani yana bosing.',
      _ when e.reason == 'not_enough_cash' && cash != null =>
        '${e.message} Kassada ${cash.format()} bor.',
      _ => e.message,
    };
  }

  /// The server answered, but not whether the money was written: what to do about it.
  static String? _whyStillOpen(PosException e) => switch (e) {
    _ when e.reason == PosReasons.busy => 'Kuryer hisobi hozir band. Birozdan keyin yana «Qayta yuborish»ni bosing.',
    _ when e.reason == PosReasons.selfReceive =>
      "Bu o'zingizning pulingiz: boshqa xodim o'z PIN'i bilan kirib yuborsin.",
    _ when e.reason == PosReasons.courierAppOff => e.message,
    PosForbidden() => "Sizda bu amal uchun ruxsat yo'q: ruxsati bor xodim o'z PIN'i bilan kirib yuborsin.",
    PosNotFound() =>
      '${e.message} Kuryer hisobini tekshiring: pul yozilgan yoki yozilmagani serverdan bilinmadi.',
    PosConflict() => "Server bu amalni hali tugatmagan. Birozdan keyin yana bosing yoki boshqa xodim o'z PIN'i bilan kirib yuborsin.",
    _ => null,
  };

  /// "Tekshirdim": a person has looked, the movement is not offered any more.
  Future<void> _dismiss(PosCourierAccount a) async {
    final bool sure = await confirmAction(
      context,
      title: 'Tekshirdingizmi?',
      message:
          "${a.name}: smenadagi «Kuryer puli» harakatlarini va kuryer hisobini ko'rdingizmi? Pul yozilgan bo'lsa, uni "
          'qaytadan kiritmang.',
      confirmLabel: 'Ha, tekshirdim',
    );
    if (!sure || !mounted) return;
    _kept.dismiss(_slotOf(a));
    setState(() {
      _refusal = null;
      _notFound = false;
    });
    await refresh();
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final PosCourierAccount? picked = _picked;
    return Scaffold(
      backgroundColor: c.page,
      appBar: AppBar(
        title: Text(
          _receive ? 'Kuryerdan pul qabul qilish' : 'Kuryerga qaytarish',
        ),
      ),
      body: OfflineStatusBuilder(
        builder: (BuildContext context, OfflineStatus _) => ListView(
          padding: const EdgeInsets.all(16),
          children: <Widget>[
            Center(
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 640),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: <Widget>[
                    NoticeBanner(
                      key: const ValueKey<String>('courier-not-a-sale'),
                      message: _receive
                          ? courierCashNotASale
                          : _courierPayoutNote,
                    ),
                    const SizedBox(height: 16),
                    if (_keptRead && _kept.loadFailed) ...<Widget>[
                      const NoticeBanner(
                        key: ValueKey<String>('courier-kept-unread'),
                        icon: Icons.sd_card_alert_outlined,
                        message:
                            "Qurilma diski o'qilmadi: oldin yuborilgan, javobi kelmagan kuryer puli bo'lishi mumkin. "
                            "Avval smenadagi «Kuryer puli» harakatlarini tekshiring.",
                      ),
                      const SizedBox(height: 16),
                    ],
                    if (!_keptRead)
                      const LoadingBox()
                    else if (picked == null)
                      _list(c)
                    else
                      _form(c, picked),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _list(RzColors c) {
    final List<PosCourierAccount>? known = _accounts;
    final Map<int, CourierCashSending> unanswered = _kept.of(
      _store,
      widget.direction,
    );
    final Set<int> damaged = _kept.damagedOf(_store, widget.direction);
    final Set<int> open = <int>{...unanswered.keys, ...damaged};
    if (known == null && open.isEmpty) {
      return _error == null
          ? const LoadingBox()
          : InlineError(
              message: _error!.isNetworkError
                  ? "Aloqa yo'q: kuryerlar ro'yxatini yuklab bo'lmadi."
                  : _error!.message,
              onRetry: () => unawaited(refresh()),
            );
    }
    final List<PosCourierAccount> list = <PosCourierAccount>[
      for (final int id in open)
        if (!(known ?? const <PosCourierAccount>[]).any(
          (PosCourierAccount a) => a.courierId == id,
        ))
          PosCourierAccount(
            courierId: id,
            name: unanswered[id]?.request.courierName ?? 'Kuryer №$id',
          ),
      ...?known,
    ];
    int rank(PosCourierAccount a) => open.contains(a.courierId)
        ? 0
        : _expected(a).isPositive
        ? 1
        : _most(a).isPositive
        ? 2
        : 3;
    final List<PosCourierAccount> rows = <PosCourierAccount>[
      for (var r = 0; r < 4; r++) ...list.where((a) => rank(a) == r),
    ];
    if (rows.every((PosCourierAccount a) => rank(a) == 3)) {
      return PosCard(
        child: Text(
          _receive
              ? "Hozir kuryerlarda topshiradigan pul yo'q."
              : "Hozir kuryerlarga qaytariladigan pul yo'q.",
          key: const ValueKey<String>('courier-none'),
          style: RzType.body.copyWith(color: c.fgMuted),
        ),
      );
    }
    return PosCard(
      title: 'Kuryerni tanlang',
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          for (final PosCourierAccount a in rows)
            _row(
              c,
              a,
              unanswered[a.courierId]?.request,
              damaged: damaged.contains(a.courierId),
            ),
        ],
      ),
    );
  }

  Widget _row(
    RzColors c,
    PosCourierAccount a,
    CourierCashRequest? unanswered, {
    required bool damaged,
  }) {
    final PosMoney expected = _expected(a);
    final PosMoney most = _most(a);
    final bool stuck = unanswered != null || damaged;
    final bool open = stuck || most.isPositive;
    return ListTile(
      contentPadding: EdgeInsets.zero,
      key: ValueKey<String>('courier-${a.courierId}'),
      minTileHeight: 64,
      enabled: open,
      title: Text(a.active ? a.name : '${a.name} (ishlamayapti)'),
      subtitle: Text(
        unanswered != null
            ? 'Javobi kelmagan: ${unanswered.amount.format()}'
            : damaged
            ? "Javobi kelmagan amal bor, uni tekshirish kerak"
            : !expected.isPositive
            ? (!_receive
                  ? "Qaytariladigan puli yo'q"
                  : open
                  ? "Topshiradigan puli yo'q, oldindan to'lashi mumkin"
                  : "Topshiradigan puli yo'q")
            : _receive && a.dueOrders.isNotEmpty
            ? 'Buyurtma: ${a.dueOrders.map((PosCourierDueOrder o) => o.orderCode).join(', ')}'
            : (_receive ? "Restoran puli kuryerda" : 'Kuryerga tegishli'),
      ),
      trailing: stuck
          ? Icon(Icons.help_outline_rounded, color: c.warningSoftFg)
          : expected.isPositive
          ? Text(
              expected.format(),
              style: RzType.headline.copyWith(
                color: c.fg,
                fontWeight: FontWeight.w700,
              ),
            )
          : null,
      onTap: open ? () => _pick(a) : null,
    );
  }

  Widget _form(RzColors c, PosCourierAccount a) {
    // While a new request is on its way the form stays as it is
    final CourierCashRequest? unanswered = _sending && !_resending
        ? null
        : _attemptOf(a).pending;
    return PosCard(
      title: a.active ? a.name : '${a.name} (ishlamayapti)',
      trailing: TextButton(
        key: const ValueKey<String>('courier-other'),
        onPressed: _sending ? null : () => _pick(null),
        child: const Text('Boshqa kuryer'),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          if (unanswered != null)
            ..._unansweredView(c, a, unanswered)
          else if (_kept
              .damagedOf(_store, widget.direction)
              .contains(a.courierId))
            ..._damagedView(a)
          else
            ..._countView(c, a),
        ],
      ),
    );
  }

  List<Widget> _unansweredView(
    RzColors c,
    PosCourierAccount a,
    CourierCashRequest r,
  ) => <Widget>[
    NoticeBanner(
      key: const ValueKey<String>('courier-unanswered'),
      icon: Icons.help_outline_rounded,
      message: _receive
          ? "${r.amount.format()} qabul qilish yuborildi, lekin serverdan javob kelmadi. «Qayta yuborish»ni bosing: "
                "pul ikki marta yozilmaydi. Kuryerdan pulni qaytadan olmang."
          : "${r.amount.format()} qaytarish yuborildi, lekin serverdan javob kelmadi. «Qayta yuborish»ni bosing: pul "
                "ikki marta yozilmaydi. Kuryerga pulni qaytadan bermang.",
    ),
    if (!_kept.onDisk(_slotOf(a))) ...<Widget>[
      const SizedBox(height: 12),
      const NoticeBanner(
        key: ValueKey<String>('courier-not-on-disk'),
        icon: Icons.sd_card_alert_outlined,
        message: "Qurilma diski yozmayapti: javob kelguncha ilovani yopmang.",
      ),
    ],
    if (_refusal != null) ...<Widget>[const SizedBox(height: 12), _refused()],
    const SizedBox(height: 16),
    RzButton(
      key: const ValueKey<String>('courier-resend'),
      label: 'Qayta yuborish',
      icon: Icons.refresh_rounded,
      size: RzButtonSize.lg,
      fullWidth: true,
      loading: _resending && !_asking,
      onPressed: _asking ? null : () => unawaited(_resend(a)),
    ),
    if (_notFound) ...<Widget>[const SizedBox(height: 12), _dismissButton(a)],
  ];

  Widget _dismissButton(PosCourierAccount a) => RzButton(
    key: const ValueKey<String>('courier-dismiss'),
    label: 'Tekshirdim',
    icon: Icons.fact_check_outlined,
    size: RzButtonSize.lg,
    variant: RzButtonVariant.secondary,
    fullWidth: true,
    onPressed: _sending ? null : () => unawaited(_dismiss(a)),
  );

  List<Widget> _damagedView(PosCourierAccount a) => <Widget>[
    NoticeBanner(
      key: const ValueKey<String>('courier-damaged'),
      icon: Icons.help_outline_rounded,
      message: _receive
          ? "Bu kuryerdan oldin pul qabul qilingan, lekin serverdan javob kelmagan. Qurilmadagi yozuv buzilgan, uni "
                "qayta yuborib bo'lmaydi. Smenadagi «Kuryer puli» harakatlarini va kuryer hisobini tekshiring: pul "
                "yozilgan bo'lsa, uni qaytadan olmang."
          : "Bu kuryerga oldin pul qaytarilgan, lekin serverdan javob kelmagan. Qurilmadagi yozuv buzilgan, uni qayta "
                "yuborib bo'lmaydi. Smenadagi «Kuryer puli» harakatlarini va kuryer hisobini tekshiring: pul "
                "yozilgan bo'lsa, uni qaytadan bermang.",
    ),
    const SizedBox(height: 16),
    _dismissButton(a),
  ];

  List<Widget> _countView(RzColors c, PosCourierAccount a) {
    final PosMoney expected = _expected(a);
    final PosMoney most = _most(a);
    final PosMoney? amount = parseMoney(_amount.text);
    final bool over = amount != null && amount > most;
    final bool limited = limitedMode(context);
    final bool closed = _scope.session.shift == null;
    return <Widget>[
      if (_receive) ...<Widget>[
        if (a.balance.isPositive)
          AmountRow(label: "Kuryerdagi restoran puli", amount: a.balance),
        for (final PosCourierDueOrder o in a.dueOrders)
          AmountRow(
            label: 'Buyurtma ${o.orderCode} (olib ketishdan oldin)',
            amount: a.dueBeyondDebt(o),
          ),
      ] else if (a.balance.isNegative && a.balance.abs() > most)
        AmountRow(
          label: "Kuryer to'lagan (bir qismi yo'ldagi buyurtma uchun)",
          amount: a.balance.abs(),
          muted: true,
        ),
      if (!_receive)
        AmountRow(
          key: const ValueKey<String>('courier-most'),
          label: 'Qaytarish mumkin',
          amount: most,
          bold: true,
          large: true,
        )
      else ...<Widget>[
        if (expected.isPositive)
          AmountRow(
            key: const ValueKey<String>('courier-due'),
            label: 'Topshirishi kerak',
            amount: expected,
            bold: true,
            large: true,
          ),
        if (most.isPositive)
          AmountRow(
            key: const ValueKey<String>('courier-most'),
            label: "Eng ko'pi",
            amount: most,
            muted: true,
          ),
      ],
      if (!expected.isPositive)
        Padding(
          padding: const EdgeInsets.only(top: 8),
          child: Text(
            !_receive
                ? "Kuryerga qaytariladigan pul yo'q."
                : most.isPositive
                ? "Kuryerda topshiradigan pul yo'q. Qo'lidagi yoki olib ketadigan ovqat uchun oldindan to'lashi mumkin."
                : "Kuryerda topshiradigan pul yo'q.",
            style: RzType.body.copyWith(color: c.fgMuted),
          ),
        ),
      const SizedBox(height: 16),
      MoneyField(
        fieldKey: const ValueKey<String>('courier-amount'),
        controller: _amount,
        enabled: !_sending,
        label: _receive ? 'Sanalgan pul' : 'Qaytariladigan pul',
        errorText: over
            ? (_receive
                  ? "Bundan ko'p qabul qilib bo'lmaydi: eng ko'pi ${most.format()}"
                  : "Qaytarish mumkin bo'lgandan ko'p: eng ko'pi ${most.format()}")
            : null,
        onChanged: (_) => setState(() => _refusal = null),
      ),
      if (expected.isPositive) ...<Widget>[
        const SizedBox(height: 8),
        Align(
          alignment: Alignment.centerLeft,
          child: ActionChip(
            key: const ValueKey<String>('courier-all'),
            label: Text('Hammasi: ${expected.format()}'),
            materialTapTargetSize: MaterialTapTargetSize.padded,
            onPressed: _sending
                ? null
                : () => setState(() {
                    _amount.text = moneyText(expected);
                    _refusal = null;
                  }),
          ),
        ),
      ],
      const SizedBox(height: 12),
      TextField(
        key: const ValueKey<String>('courier-note'),
        controller: _note,
        enabled: !_sending,
        inputFormatters: <TextInputFormatter>[
          LengthLimitingTextInputFormatter(255),
        ],
        decoration: const InputDecoration(labelText: 'Izoh (ixtiyoriy)'),
      ),
      if (_refusal != null) ...<Widget>[const SizedBox(height: 12), _refused()],
      if (closed || limited) ...<Widget>[
        const SizedBox(height: 12),
        NoticeBanner(
          key: const ValueKey<String>('courier-blocked'),
          icon: closed ? Icons.lock_outline_rounded : Icons.cloud_off_rounded,
          tone: StatusTone.danger,
          message: closed
              ? "Smena yopiq: kuryer puli faqat ochiq smenada olinadi va qaytariladi. «Smena» bo'limida yangi smena oching."
              : offlineOnlyReason,
        ),
      ],
      const SizedBox(height: 16),
      RzButton(
        key: const ValueKey<String>('courier-confirm'),
        label: _receive ? 'Qabul qilish' : 'Qaytarish',
        icon: _receive ? Icons.south_west_rounded : Icons.north_east_rounded,
        size: RzButtonSize.lg,
        fullWidth: true,
        loading: _sending && !_asking,
        onPressed:
            _asking ||
                amount == null ||
                !amount.isPositive ||
                over ||
                closed ||
                limited
            ? null
            : () => unawaited(_confirm(a)),
      ),
    ];
  }

  Widget _refused() => NoticeBanner(
    key: const ValueKey<String>('courier-refusal'),
    icon: Icons.error_outline_rounded,
    tone: StatusTone.danger,
    message: _refusal!,
  );
}
