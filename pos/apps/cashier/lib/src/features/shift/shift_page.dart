import 'dart:async';

import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_api/rizqim_api.dart' show PairedTerminal;
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../menu_day/write_off_dialog.dart';
import '../../shell/approval_dialog.dart';
import '../../shell/limited_mode.dart';
import '../../shell/pos_scope.dart';
import '../../shell/routes.dart';
import '../../shell/update_notice.dart';
import '../../terminal/bank_terminal_view.dart';
import '../billing/cashier_ui.dart';
import '../billing/old_receipt_page.dart';
import '../courier_cash/courier_cash_attempt.dart';
import '../courier_cash/courier_cash_page.dart';
import '../order_refunds/order_refunds_card.dart';
import '../settings/cashier_prefs.dart';
import 'cash_movement_dialog.dart';
import 'opening_check.dart';
import '../../counter/counter_format.dart';
import 'shift_report_mapping.dart';
import '../vouchers/voucher_sell_dialog.dart';
import 'tip_payout_dialog.dart';
import 'x_report_view.dart';
import 'z_close_page.dart';

/// Smena (POS_SPEC 2.3; 13-ekranlar 3, 11, 12): boshlang'ich naqd bilan ochish, joriy smena xulosasi (tushum, to'lov
/// turlari, kassadagi naqd), kassaga kirim va chiqim (bozorlik, ish haqi, boshqa), X hisobot (ko'rish va chop etish),
/// Z — kupyura bo'yicha sanab yopish.
class ShiftPage extends StatefulWidget {
  const ShiftPage({super.key});

  @override
  State<ShiftPage> createState() => _ShiftPageState();
}

class _ShiftPageState extends State<ShiftPage> with RefreshingState {
  PosShiftWithReport? _current;
  PosException? _error;
  PosShift? _lastClosed;
  bool _started = false;
  bool _busy = false;
  bool _openNoticeShown = false;

  /// L wave: the cash to give back to customers; `null`: the server does not know of it (an older one), not asked again.
  List<PosOrderRefund>? _refunds = const <PosOrderRefund>[];
  final TextEditingController _opening = TextEditingController();
  final TextEditingController _note = TextEditingController();

  /// Wave L: why the opening cash differs from the last count, and whether the till has asked for it already (it asks
  /// once and never refuses).
  PosOpeningReason? _reason;
  bool _reasonAsked = false;

  PosScope get _scope => PosScope.of(context);

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_started) {
      _started = true;
      _opening.addListener(_changed);
      CashierPrefs.instance.addListener(_changed);
      unawaited(CashierPrefs.instance.load());
      startRefreshing(
        _scope.realtime,
        filter: (PosEvent e) =>
            e is PosShiftChanged ||
            e is PosCourierCashChanged ||
            e is PosOrderBillChanged ||
            e is PosBookingChanged,
        pollInterval: const Duration(seconds: 30),
      );
      unawaited(refresh());
    }
  }

  @override
  void dispose() {
    CashierPrefs.instance.removeListener(_changed);
    _opening.dispose();
    _note.dispose();
    super.dispose();
  }

  void _changed() {
    if (mounted) setState(() {});
  }

  /// The drawer whose last count this till remembers: this terminal in this branch.
  String? get _drawer {
    final PairedTerminal? t = _scope.session.terminal;
    return t == null ? null : '${t.device.uuid}.${t.branch?.id ?? 0}';
  }

  /// The last count of the drawer: the server's word, else (no internet, an older server) what the till remembers.
  ({PosLastClose close, bool remembered})? get _lastCount {
    final PosShiftWithReport? cur = _current;
    final bool told = cur != null && cur.lastCloseKnown;
    final PosLastClose? close = told
        ? cur.lastClose
        : _drawer == null
        ? null
        : CashierPrefs.instance.lastCountOf(_drawer!);
    return close == null
        ? null
        : (close: close, remembered: !told || _error != null);
  }

  void _remember(PosLastClose? close) {
    if (close == null || _drawer == null) return;
    unawaited(CashierPrefs.instance.setLastCount(_drawer!, close));
  }

  /// What is typed less the last count; `null`: nothing to compare with.
  PosMoney? get _openingDifference {
    final PosLastClose? last = _lastCount?.close;
    return last == null
        ? null
        : (parseMoney(_opening.text) ?? PosMoney.zero) - last.countedCash;
  }

  @override
  Future<void> refresh() async {
    // K2: once from the till's own disk; nothing here waits for it
    if (_courierApp) unawaited(_scope.services.courierCash.load());
    try {
      final PosShiftWithReport current = await _scope.data.shifts.current();
      if (!mounted) return;
      setState(() {
        _current = current;
        _error = null;
      });
      _remember(current.lastClose);
      // M5 S5: the shift-open screen shows the full `update_required` notice once per visit
      if (current.shift != null) {
        _openNoticeShown = false;
      } else if (!_openNoticeShown) {
        _openNoticeShown = true;
        WidgetsBinding.instance.addPostFrameCallback((_) {
          if (mounted) {
            unawaited(showUpdateRequiredNotice(context, _scope.services));
          }
        });
      }
      if (current.shift != null) unawaited(_loadRefunds());
      final PosShiftSummary? now = current.shift?.toSummary();
      if (_scope.session.shift?.uuid != now?.uuid) {
        _scope.session.updateShift(now);
      }
    } on PosException catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  /// Nothing on this page waits for it, and its failure says nothing.
  Future<void> _loadRefunds() async {
    if (_refunds == null || _drawerReason(limited: false) != null) return;
    try {
      final List<PosOrderRefund> owed = await _scope.data.orderRefunds.owed();
      if (mounted) setState(() => _refunds = owed);
    } on PosNotFound {
      if (mounted) setState(() => _refunds = null);
    } on Object {
      // The list as it was
    }
  }

  Future<void> _open() async {
    final PosMoney opening = parseMoney(_opening.text) ?? PosMoney.zero;
    final bool differs = !(_openingDifference?.isZero ?? true);
    if (differs && !_reasonAsked && !openingExplained(_reason, _note.text)) {
      setState(() => _reasonAsked = true);
      return;
    }
    setState(() => _busy = true);
    final bool ok = await runGuarded(context, () async {
      final PosShift shift = await withApproval<PosShift>(
        context,
        (String? token) => _scope.data.shifts.open(
          openingCash: opening,
          openingReason: differs ? _reason : null,
          note: _note.text.trim().isEmpty ? null : _note.text.trim(),
        ),
      );
      _scope.session.updateShift(shift.toSummary());
    });
    if (!mounted) return;
    setState(() => _busy = false);
    if (ok) {
      _opening.clear();
      _note.clear();
      _reason = null;
      _reasonAsked = false;
      _lastClosed = null;
      showPosMessage(context, 'Smena ochildi.');
      await refresh();
    }
  }

  Future<void> _fixOpening(PosShift shift) async {
    final PosShift? fixed = await showOpeningCorrection(context, shift);
    if (fixed != null && mounted) await refresh();
  }

  Future<void> _movement({required bool incoming}) async {
    final PosShiftWithReport? cur = _current;
    if (cur?.shift == null) return;
    final PosCashMovement? m = await showCashMovementDialog(
      context,
      shiftUuid: cur!.shift!.uuid,
      incoming: incoming,
      expectedCash: cur.report == null
          ? null
          : ShiftReportView(cur.report!).expectedCash,
    );
    if (m != null && mounted) await refresh();
  }

  /// P6-43: sovg'a sertifikati sotish (bo'nak cheki va varaq chop etiladi), keyin hisobot yangilanadi.
  Future<void> _sellVoucher() async {
    final PosVoucher? v = await showVoucherSellDialog(context);
    if (v == null || !mounted) return;
    unawaited(refresh());
    await showVoucherPreview(context, v);
  }

  /// P6-22: kassadagi naqd choy pulini xodimga berish — `tips.manage` yoki menejer PIN'i.
  Future<void> _tipPayout() async {
    final PosShiftWithReport? cur = _current;
    final PosShift? shift = cur?.shift;
    if (shift == null || cur?.report == null) return;
    final PosSession session = _scope.session;
    ApprovalToken? approval;
    if (!session.can(PosPermissions.tipsManage)) {
      approval = await showManagerApproval(
        context,
        permission: PosPermissions.tipsManage,
      );
      if (approval == null || !mounted) return;
    }
    // Review P6 wave 2 (S2): the manager's approval goes with the payout (the server checks and uses it once)
    final PosCashMovement? m = await showTipPayoutDialog(
      context,
      shiftUuid: shift.uuid,
      report: ShiftReportView(cur!.report!),
      approvalToken: approval?.token,
    );
    if (m != null && mounted) await refresh();
  }

  /// K2-P: the courier pays into the drawer, or the drawer pays the courier back; then the shift's numbers are read again.
  Future<void> _courierCash(CourierCashDirection direction) async {
    await CashierRoutes.push<void>(
      context,
      CourierCashPage(
        direction: direction,
        onDone: () {
          if (mounted) unawaited(refresh());
        },
      ),
    );
    if (mounted) await refresh();
  }

  bool get _courierApp =>
      _scope.session.bootstrap?.features.courierApp ?? false;

  /// Why the couriers' or a customer's money cannot be taken or given now; `null`: it can.
  String? _drawerReason({required bool limited}) {
    final PosSession session = _scope.session;
    // As the server's routes: someone who works with the drawer, themselves or with the manager's PIN
    final bool allowed =
        session.can(PosPermissions.cashInOut) ||
        ((session.can(PosPermissions.openShift) ||
                session.can(PosPermissions.closeShift)) &&
            session.needsApproval(PosPermissions.cashInOut));
    return limited
        ? offlineOnlyReason
        : allowed
        ? null
        : "Bu amal uchun ruxsat yo'q: menejerga ayting.";
  }

  /// K2: a courier's movement whose answer never came, kept by the till: whoever is signed in, with a shift open or not.
  /// Nothing else on this page waits for it.
  Widget _courierUnanswered({required bool limited}) {
    final UnansweredCourierCash kept = _scope.services.courierCash;
    return ListenableBuilder(
      listenable: kept,
      builder: (BuildContext context, _) {
        final int store = courierCashStore(_scope.session);
        final List<CourierCashDirection> open = <CourierCashDirection>[
          for (final CourierCashDirection d in CourierCashDirection.values)
            if (kept.of(store, d).isNotEmpty ||
                kept.damagedOf(store, d).isNotEmpty)
              d,
        ];
        if (open.isEmpty) return const SizedBox.shrink();
        final String? reason = _drawerReason(limited: limited);
        return Padding(
          padding: const EdgeInsets.only(bottom: 16),
          child: PosCard(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: <Widget>[
                NoticeBanner(
                  key: const ValueKey<String>('courier-kept'),
                  icon: Icons.help_outline_rounded,
                  message:
                      "Kuryer puli yuborilgan, lekin serverdan javob kelmagan. Uni ochib, qayta yuboring: pul ikki "
                      'marta yozilmaydi.${reason == null ? '' : ' $reason'}',
                ),
                const SizedBox(height: 12),
                Wrap(
                  spacing: 12,
                  runSpacing: 12,
                  children: <Widget>[
                    for (final CourierCashDirection d in open)
                      RzButton(
                        key: ValueKey<String>('courier-kept-${d.name}'),
                        label: d == CourierCashDirection.receive
                            ? "Kuryerdan olingan pulni ko'rish"
                            : "Kuryerga qaytarilgan pulni ko'rish",
                        icon: Icons.refresh_rounded,
                        size: RzButtonSize.lg,
                        variant: RzButtonVariant.secondary,
                        onPressed: reason == null
                            ? () => unawaited(_courierCash(d))
                            : null,
                      ),
                  ],
                ),
              ],
            ),
          ),
        );
      },
    );
  }

  Widget _courierCard(RzColors c, {required bool limited}) {
    final String? reason = _drawerReason(limited: limited);
    return PosCard(
      title: 'Kuryerlar puli',
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          Text(
            courierCashNotASale,
            style: RzType.body.copyWith(color: c.fgMuted),
          ),
          const SizedBox(height: 12),
          Wrap(
            spacing: 12,
            runSpacing: 12,
            children: <Widget>[
              RzButton(
                key: const ValueKey<String>('courier-receive'),
                label: 'Kuryerdan pul qabul qilish',
                icon: Icons.delivery_dining_outlined,
                size: RzButtonSize.lg,
                variant: RzButtonVariant.secondary,
                onPressed: reason == null
                    ? () =>
                          unawaited(_courierCash(CourierCashDirection.receive))
                    : null,
              ),
              RzButton(
                key: const ValueKey<String>('courier-payout'),
                label: 'Kuryerga qaytarish',
                icon: Icons.undo_rounded,
                size: RzButtonSize.lg,
                variant: RzButtonVariant.secondary,
                onPressed: reason == null
                    ? () => unawaited(_courierCash(CourierCashDirection.payout))
                    : null,
              ),
            ],
          ),
          if (reason != null) ...<Widget>[
            const SizedBox(height: 8),
            Text(
              reason,
              key: const ValueKey<String>('courier-off-reason'),
              style: RzType.footnote.copyWith(color: c.fgMuted),
            ),
          ],
        ],
      ),
    );
  }

  Future<void> _xReport() async {
    final PosShift? shift = _current?.shift;
    if (shift == null) return;
    await runGuarded(context, () async {
      final PosShiftWithReport x = await _scope.data.shifts.xReport(shift.uuid);
      if (!mounted || x.report == null) return;
      await showXReport(context, x.shift ?? shift, x.report!);
    });
  }

  Future<void> _zClose() async {
    final PosShift? shift = _current?.shift;
    if (shift == null) return;
    PosShiftReport? report = _current?.report;
    try {
      report = (await _scope.data.shifts.xReport(shift.uuid)).report ?? report;
    } on PosException {
      // Oxirgi X hisobot bilan davom etamiz
    }
    if (!mounted || report == null) return;
    final PosShift? closed = await CashierRoutes.push<PosShift>(
      context,
      ZClosePage(shift: shift, report: report),
    );
    if (closed != null && mounted) {
      // M5 S5: the notice comes once for this close (the shift-open view below does not repeat it)
      _openNoticeShown = true;
      setState(() => _lastClosed = closed);
      _remember(PosLastClose.ofShift(closed));
      showPosMessage(context, 'Smena yopildi. Z-hisobot chop etildi.');
      unawaited(showUpdateRequiredNotice(context, _scope.services));
      await refresh();
    }
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final PosShiftWithReport? cur = _current;
    final Widget body;
    if (cur == null) {
      body = _error == null
          ? const LoadingBox()
          : Padding(
              padding: const EdgeInsets.all(24),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: <Widget>[
                  // Wave L: a shift opens only with internet; the last count can be told and compared meanwhile
                  if (_scope.session.shift == null) ?_lastCountBanner(),
                  Expanded(
                    child: InlineError(
                      message: _error!.isNetworkError
                          ? "Aloqa yo'q: smenani yuklab bo'lmadi."
                          : _error!.message,
                      onRetry: () => unawaited(refresh()),
                    ),
                  ),
                ],
              ),
            );
    } else if (cur.shift == null || !cur.shift!.isOpen) {
      body = _closedView(c);
    } else {
      // P3-31: rebuilt when the limited mode starts or ends (Z waits for the offline queue)
      return Material(
        color: c.page,
        child: OfflineStatusBuilder(
          builder: (BuildContext context, OfflineStatus _) =>
              _openView(c, cur.shift!, cur.report),
        ),
      );
    }
    return Material(color: c.page, child: body);
  }

  Widget? _lastCountBanner() {
    final ({PosLastClose close, bool remembered})? last = _lastCount;
    return last == null
        ? null
        : NoticeBanner(
            key: const ValueKey<String>('last-count'),
            icon: Icons.payments_outlined,
            tone: last.remembered ? StatusTone.warning : StatusTone.neutral,
            message: lastCountText(last.close, remembered: last.remembered),
          );
  }

  Widget _closedView(RzColors c) {
    final PosMoney? difference = _openingDifference;
    final bool differs =
        difference != null &&
        !difference.isZero &&
        (_opening.text.trim().isNotEmpty || _reasonAsked);
    final PosSession session = _scope.session;
    final bool can =
        session.can(PosPermissions.openShift) ||
        session.needsApproval(PosPermissions.openShift);
    final PosShift? z = _lastClosed;
    return ListView(
      padding: const EdgeInsets.all(24),
      children: <Widget>[
        Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 560),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: <Widget>[
                if (z != null) ...<Widget>[
                  PosCard(
                    title:
                        'Smena yopildi${z.zNumber == null ? '' : ' · Z-${z.zNumber}'}',
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: <Widget>[
                        if (z.expectedCash != null)
                          AmountRow(
                            label: 'Kutilgan naqd',
                            amount: z.expectedCash!,
                          ),
                        if (z.countedCash != null)
                          AmountRow(label: 'Sanalgan', amount: z.countedCash!),
                        if (z.difference != null)
                          AmountRow(
                            label: 'Farq',
                            amount: z.difference!,
                            bold: true,
                            tone: z.difference!.isZero
                                ? StatusTone.success
                                : (z.difference!.isNegative
                                      ? StatusTone.danger
                                      : StatusTone.warning),
                          ),
                        BankTerminalSummary(report: z.bankTerminal),
                      ],
                    ),
                  ),
                  const SizedBox(height: 16),
                ],
                if (_courierApp)
                  _courierUnanswered(limited: limitedMode(context)),
                PosCard(
                  title: 'Smenani ochish',
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: <Widget>[
                      Text(
                        "Smena ochilmagan. Smenani oching: to'lov qabul qilish, kassa harakatlari, X va Z hisobot shu "
                        'yerda.',
                        style: RzType.body.copyWith(color: c.fgMuted),
                      ),
                      if (_courierApp)
                        Text(
                          'Kuryerlar puli ham smena ochilgach qabul qilinadi.',
                          key: const ValueKey<String>('courier-shift-closed'),
                          style: RzType.body.copyWith(color: c.fgMuted),
                        ),
                      const SizedBox(height: 16),
                      if (_lastCountBanner()
                          case final Widget last) ...<Widget>[
                        last,
                        const SizedBox(height: 12),
                      ],
                      MoneyField(
                        fieldKey: const ValueKey<String>('opening-cash'),
                        controller: _opening,
                        label: "Kassadagi boshlang'ich naqd",
                        helperText:
                            "Maydalash puli: kassada hozir qancha naqd bor",
                      ),
                      if (differs) ...<Widget>[
                        const SizedBox(height: 12),
                        OpeningDifference(
                          difference: difference,
                          reason: _reason,
                          asked: _reasonAsked,
                          onReason: (PosOpeningReason r) =>
                              setState(() => _reason = r),
                        ),
                      ],
                      const SizedBox(height: 12),
                      TextField(
                        key: const ValueKey<String>('opening-note'),
                        controller: _note,
                        decoration: InputDecoration(
                          labelText:
                              differs && _reason == PosOpeningReason.other
                              ? 'Izoh: sababi nima?'
                              : 'Izoh (ixtiyoriy)',
                        ),
                      ),
                      const SizedBox(height: 16),
                      RzButton(
                        key: const ValueKey<String>('shift-open'),
                        label: 'Smenani ochish',
                        icon: Icons.lock_open_rounded,
                        size: RzButtonSize.lg,
                        onPressed: can && !_busy ? _open : null,
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      ],
    );
  }

  Widget _openView(RzColors c, PosShift shift, PosShiftReport? report) {
    final ShiftReportView? v = report == null ? null : ShiftReportView(report);
    final PosSession session = _scope.session;
    // P3-31: no cash movements and no Z until the offline queue has reached the server (POS_SPEC 5.4)
    final PosOffline? offline = _scope.data.offline;
    final bool limited = offline?.active ?? false;
    final bool cashOps =
        !limited &&
        (session.can(PosPermissions.cashInOut) ||
            session.needsApproval(PosPermissions.cashInOut));
    final bool canClose =
        !limited &&
        (session.can(PosPermissions.closeShift) ||
            session.needsApproval(PosPermissions.closeShift));
    return ListView(
      padding: const EdgeInsets.all(16),
      children: <Widget>[
        PosCard(
          child: Wrap(
            spacing: 16,
            runSpacing: 12,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: <Widget>[
              const TonePill(
                label: 'Smena ochiq',
                tone: StatusTone.success,
                icon: Icons.lock_open_rounded,
              ),
              Text(
                <String>[
                  if (shift.businessDate != null)
                    'Biznes kun ${_day(shift.businessDate!)}',
                  if (shift.openedAt != null)
                    'ochildi ${dm(shift.openedAt!)} ${hm(shift.openedAt!)}',
                  if (shift.openedBy?.name != null) shift.openedBy!.name!,
                  if (shift.deviceName != null) shift.deviceName!,
                ].join(' · '),
                style: RzType.body.copyWith(color: c.fgMuted),
              ),
            ],
          ),
        ),
        const SizedBox(height: 16),
        if (shift.openingCheck?.differs ?? false) ...<Widget>[
          NoticeBanner(
            key: const ValueKey<String>('opening-check'),
            message: openingDifferenceText(shift.openingCheck!),
          ),
          const SizedBox(height: 16),
        ],
        if (v != null)
          Wrap(
            spacing: 12,
            runSpacing: 12,
            children: <Widget>[
              StatTile(label: 'Sof tushum', value: v.net.format()),
              StatTile(label: 'Cheklar', value: '${v.bills}'),
              StatTile(
                label: 'Kassadagi naqd',
                value: v.expectedCash.format(),
                tone: StatusTone.success,
              ),
              if (v.averageBill.isPositive)
                StatTile(label: "O'rtacha chek", value: v.averageBill.format()),
              // S6: payments taken after going on without a PIN during an outage (hidden at 0 / old servers)
              if (v.continued.count > 0)
                StatTile(
                  key: const ValueKey<String>('stat-continued'),
                  label: "PIN'siz davom etilgan (${v.continued.count})",
                  value: v.continued.amount.format(),
                  tone: StatusTone.warning,
                ),
            ],
          ),
        const SizedBox(height: 16),
        Wrap(
          spacing: 12,
          runSpacing: 12,
          children: <Widget>[
            RzButton(
              label: 'Kirim',
              icon: Icons.south_west_rounded,
              size: RzButtonSize.lg,
              variant: RzButtonVariant.secondary,
              onPressed: cashOps ? () => _movement(incoming: true) : null,
            ),
            RzButton(
              key: const ValueKey<String>('cash-out'),
              label: 'Chiqim (bozorlik, ish haqi)',
              icon: Icons.north_east_rounded,
              size: RzButtonSize.lg,
              variant: RzButtonVariant.secondary,
              onPressed: cashOps ? () => _movement(incoming: false) : null,
            ),
            // P6-43: a gift certificate is sold here (money into this shift, an advance receipt)
            if (session.hasModule(PosModule.vouchers))
              RzButton(
                key: const ValueKey<String>('voucher-sell'),
                label: 'Sertifikat sotish',
                icon: Icons.card_giftcard_rounded,
                size: RzButtonSize.lg,
                variant: RzButtonVariant.secondary,
                onPressed: !limited && session.can(PosPermissions.takePayment)
                    ? () => unawaited(_sellVoucher())
                    : null,
              ),
            // P6-22: the cash tips in the drawer go to the staff (wage / tips, apart from wages on the X/Z)
            if (session.hasModule(PosModule.tips) &&
                v != null &&
                (v.cashTips.isPositive || v.tipPayouts.isPositive))
              RzButton(
                key: const ValueKey<String>('tip-payout'),
                label: 'Choy pulini berish',
                icon: Icons.volunteer_activism_outlined,
                size: RzButtonSize.lg,
                variant: RzButtonVariant.secondary,
                onPressed: cashOps && v.cashTipsLeft.isPositive
                    ? () => unawaited(_tipPayout())
                    : null,
              ),
          ],
        ),
        const SizedBox(height: 16),
        OrderRefundsCard(
          refunds: _refunds ?? const <PosOrderRefund>[],
          shiftUuid: shift.uuid,
          reason: _drawerReason(limited: limited),
          onChanged: () {
            if (mounted) unawaited(refresh());
          },
        ),
        if (_courierApp) ...<Widget>[
          _courierUnanswered(limited: limited),
          _courierCard(c, limited: limited),
          const SizedBox(height: 16),
        ],
        PosCard(
          title: 'X va Z hisobot',
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              Text(
                "X — smenani yopmasdan oraliq hisobot. Z — kassadagi naqdni sanab smenani yopish. Ochiq buyurtma yoki "
                'fiskal kutayotgan chek bo\'lsa smena yopilmaydi.',
                style: RzType.body.copyWith(color: c.fgMuted),
              ),
              if (limited) ...<Widget>[
                const SizedBox(height: 12),
                NoticeBanner(
                  key: const ValueKey<String>('z-blocked'),
                  icon: Icons.cloud_off_rounded,
                  tone: StatusTone.danger,
                  message: (offline?.store.pendingCount ?? 0) > 0
                      ? "Internetsiz rejim: navbatda ${offline!.store.pendingCount} ta amal serverga yetmagan. Navbat bo'shaguncha smena yopilmaydi (Z), kirim-chiqim yozilmaydi."
                      : "Internet yo'q: smenani yopish (Z) va kirim-chiqim internet tiklangach.",
                ),
              ],
              const SizedBox(height: 12),
              Wrap(
                spacing: 12,
                runSpacing: 12,
                children: <Widget>[
                  RzButton(
                    key: const ValueKey<String>('x-report'),
                    label: 'X hisobot',
                    icon: Icons.summarize_outlined,
                    size: RzButtonSize.lg,
                    variant: RzButtonVariant.secondary,
                    onPressed: _xReport,
                  ),
                  // P6-15: unsold portions written off with a reason land on this shift's X and Z
                  BatchWriteOffButton(onDone: () => unawaited(refresh())),
                  RzButton(
                    key: const ValueKey<String>('z-open'),
                    label: 'Smenani yopish (Z)',
                    icon: Icons.lock_clock_outlined,
                    size: RzButtonSize.lg,
                    onPressed: canClose ? _zClose : null,
                  ),
                ],
              ),
            ],
          ),
        ),
        const SizedBox(height: 16),
        // Review L (LH 4): a bill of a closed shift, by its number: a copy of the receipt, the money back
        const Align(alignment: Alignment.centerLeft, child: OldReceiptButton()),
        if (report != null &&
            report.batchWriteoffs.items.isNotEmpty) ...<Widget>[
          const SizedBox(height: 16),
          PosCard(
            title: 'Hisobdan chiqarilgan taomlar',
            child: ShiftWriteOffsList(writeOffs: report.batchWriteoffs),
          ),
        ],
        if (v != null) ...<Widget>[
          const SizedBox(height: 16),
          LayoutBuilder(
            builder: (BuildContext context, BoxConstraints box) {
              final Widget tenders = PosCard(
                title: "To'lov turlari",
                child: _tenders(c, v),
              );
              final Widget moves = Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: <Widget>[
                  // Wave L (finding 6): the expected cash, line by line
                  PosCard(
                    key: const ValueKey<String>('shift-drawer'),
                    title: 'Naqd pul hisobi',
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: <Widget>[
                        DrawerLedger(view: v, keyPrefix: 'shift'),
                        // A mistyped opening sum; an older server cannot correct it
                        if (shift.openingCorrectable)
                          Align(
                            alignment: Alignment.centerRight,
                            child: RzButton(
                              key: const ValueKey<String>('opening-fix'),
                              label: "Boshlang'ich naqdni tuzatish",
                              icon: Icons.edit_outlined,
                              variant: RzButtonVariant.ghost,
                              onPressed: limited
                                  ? null
                                  : () => unawaited(_fixOpening(shift)),
                            ),
                          ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 16),
                  PosCard(
                    title: 'Kassa harakatlari',
                    child: _movements(c, report!),
                  ),
                ],
              );
              if (box.maxWidth < 900) {
                return Column(
                  children: <Widget>[
                    tenders,
                    const SizedBox(height: 16),
                    moves,
                  ],
                );
              }
              return Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Expanded(child: tenders),
                  const SizedBox(width: 16),
                  Expanded(child: moves),
                ],
              );
            },
          ),
        ],
      ],
    );
  }

  static String _day(String iso) =>
      iso.length >= 10 ? '${iso.substring(8, 10)}.${iso.substring(5, 7)}' : iso;

  Widget _tenders(RzColors c, ShiftReportView v) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: <Widget>[
      for (final ({String tender, int count, PosMoney amount}) t in v.byTender)
        if (PosTender.fromWire(t.tender)?.isMoneyReceived ?? true)
          AmountRow(
            label: '${tenderLabel(t.tender)} (${t.count})',
            amount: t.amount,
          ),
      const Divider(height: 20),
      Text('Pul emas', style: RzType.footnote.copyWith(color: c.fgMuted)),
      for (final ({String tender, int count, PosMoney amount}) t in v.byTender)
        if (!(PosTender.fromWire(t.tender)?.isMoneyReceived ?? true))
          AmountRow(
            label: '${tenderLabel(t.tender)} (${t.count})',
            amount: t.amount,
            muted: true,
          ),
      // Wave L (finding 6): money of the day that is no sale: debts returned, booking advances taken and given back
      if (v.creditRepayments.isPositive ||
          v.depositsTaken.isPositive ||
          v.depositsRefunded.isPositive) ...<Widget>[
        const Divider(height: 20),
        Text(
          'Olingan pul, lekin tushum emas',
          style: RzType.footnote.copyWith(color: c.fgMuted),
        ),
        if (v.creditRepayments.isPositive)
          AmountRow(label: "Qarz to'lovlari", amount: v.creditRepayments),
        if (v.depositsTaken.isPositive)
          AmountRow(label: 'Olingan avanslar', amount: v.depositsTaken),
        if (v.depositsRefunded.isPositive)
          AmountRow(
            label: 'Qaytarilgan avans',
            amount: v.depositsRefunded,
            negative: true,
          ),
      ],
    ],
  );

  Widget _movements(RzColors c, PosShiftReport report) {
    final List<PosCashMovement> list = report.movements
        .where((PosCashMovement m) => m.type != 'sale')
        .toList();
    if (list.isEmpty) {
      return Text(
        "Hali kassa harakati yo'q.",
        style: RzType.body.copyWith(color: c.fgMuted),
      );
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        for (final PosCashMovement m in list.reversed)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 6),
            child: Row(
              children: <Widget>[
                Icon(
                  movementIn(m)
                      ? Icons.south_west_rounded
                      : Icons.north_east_rounded,
                  color: movementIn(m) ? c.successSoftFg : c.dangerSoftFg,
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: <Widget>[
                      Text(
                        movementLabel(m),
                        style: RzType.body.copyWith(color: c.fg),
                      ),
                      Text(
                        <String>[
                          if (m.createdAt != null) hm(m.createdAt!),
                          if (m.employee?.name != null) m.employee!.name!,
                          ?m.note,
                          if (m.user?.name != null) m.user!.name!,
                        ].join(' · '),
                        style: RzType.footnote.copyWith(color: c.fgMuted),
                      ),
                    ],
                  ),
                ),
                Text(
                  '${movementIn(m) ? '+' : '−'}${m.amount.formatAmount()}',
                  style: RzType.body.copyWith(
                    color: movementIn(m) ? c.successSoftFg : c.dangerSoftFg,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ],
            ),
          ),
      ],
    );
  }
}
