import 'dart:async';

import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_hardware/pos_hardware.dart' show BarcodeScan;
import 'package:pos_ui/pos_ui.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../shell/approval_dialog.dart';
import '../../shell/cashier_shortcuts.dart';
import '../../shell/destinations.dart';
import '../../shell/limited_mode.dart';
import '../../shell/plan_gate.dart';
import '../../shell/pos_scope.dart';
import '../../counter/counter_format.dart';
import '../accounts/account_form.dart';
import 'billing_page.dart';
import 'cashier_ui.dart';
import 'corporate_tender.dart';
import 'fiscal_words.dart';
import 'payment_activity.dart';
import 'payment_messages.dart';
import 'qr_payment_panel.dart';
import 'receipts.dart';
import 'tender_form.dart';
import 'voucher_tender.dart';

/// To'lov natijasi ([PaymentPage] dan qaytadi).
class PaymentOutcome {
  const PaymentOutcome({
    required this.bill,
    required this.order,
    this.change = PosMoney.zero,
  });

  final PosBill bill;

  /// The order as the payment's answer told it: closed, or what is still owed (another bill, dishes on no bill).
  final PosBillingOrder order;

  /// The change of what was paid on this page, as the server counted it: shown once more after the page closes.
  final PosMoney change;
  bool get orderClosed => order.isClosed;
}

/// The change of the payments this till sent ([sent]) and has not told, found on the bill as the server has it.
/// The server does not say which request a payment came with: it is known by its sum and the cash given. Any other new
/// payment was taken elsewhere (the bill's page, another till), and its change was told there. Of two alike the newer
/// one is ours.
PosMoney lostChange(PosBill bill, Set<String> told, Iterable<CashGiven> sent) {
  final List<CashGiven> left = sent.toList();
  return PosMoney.sum(<PosMoney>[
    for (final PosPayment p in bill.payments.reversed)
      if (p.tenderKind == PosTender.cash &&
          p.tenderedAmount != null &&
          !told.contains(p.uuid) &&
          left.remove((amount: p.amount, given: p.tenderedAmount!)))
        p.changeAmount ?? PosMoney.zero,
  ]);
}

/// Qo'shilgan to'lov qatori (aralash to'lov uchun).
class _Part {
  _Part(this.input, this.label);

  final PosTenderInput input;
  final String label;
}

/// Bitta schyotni to'lash (POS_SPEC 2.9): naqd (berilgan pul, qaytim, tez summalar), karta (turi va tranzaksiya
/// raqami majburiy), QR, bron avansidan, nasiyaga (hisob tanlash yoki ochish, limit, menejer tasdig'i); bir nechta tur
/// birga (aralash). To'langach sotuv cheki chop etiladi, naqdda kassa qutisi ochiladi; chek kutilsa — "fiskal
/// kutmoqda" va qayta urinish.
///
/// To'lqin 4 (B): QR — `qr_payments` yoqilgan va internet bor bo'lsa dinamik QR ([QrPaymentPanel]: provayder
/// tasdiqlaydi, kassir bosmaydi), aks holda statik QR qo'lda; "Sertifikat" (P6-43, kod → qoldiq → summa); "Nasiya"
/// ichida "Korxona" (P6-44, talon kodi yoki telefon → limitlar → xodim kodi bilan yozish). Skaner kodi ochiq maydonga
/// tushadi (sertifikat ko'rinishidagi kod — "Sertifikat", qolgani korxona taloni).
class PaymentPage extends StatefulWidget {
  const PaymentPage({
    super.key,
    required this.bill,
    this.order,
    this.booking,
    this.depositAvailable = PosMoney.zero,
    this.billsCount = 1,
    this.told,
    this.onSignedOut,
  });

  static const String paidOffline =
      "To'lov olindi (internetsiz). Fiskal chek internet tiklangach chiqadi va chop etiladi.";

  final PosBill bill;
  final PosOrder? order;

  /// Buyurtma ochilgan bron (ismi va vaqti ko'rsatiladi; bo'lmasa ham avans ishlaydi).
  final PosBooking? booking;

  /// Bron avanslaridan qolgan summa (`GET /pos/orders/{uuid}/bills` `order.deposit_available`, P3-26).
  final PosMoney depositAvailable;
  final int billsCount;

  /// The payments whose change is already said, for a caller that reads the bill back itself when the page closes with
  /// no result (a lost answer): the page adds those it tells. `null`: the ones [bill] came with.
  final Set<String>? told;

  /// The page was closed by a sign-out (the idle lock, an expired session) with the money taken and the receipt still
  /// awaited: the page returns `null` then, this is what it would have returned.
  final ValueChanged<PaymentOutcome>? onSignedOut;

  @override
  State<PaymentPage> createState() => _PaymentPageState();
}

class _PaymentPageState extends State<PaymentPage> {
  late PosBill _bill = widget.bill;

  /// Payments whose change is not this page's news: made before it, or a part whose change was already said.
  late final Set<String> _told =
      widget.told ??
      <String>{for (final PosPayment p in widget.bill.payments) p.uuid};

  /// The change to hand over for the last answer: fixed when it comes ([_changeOf]).
  PosMoney _change = PosMoney.zero;

  /// The change of what this till was paid. Another till may have taken a part of the bill while the page was open, and
  /// told its change there: only the payments [sent] from here count. [own] is the cash of the payment answered now;
  /// if it is not on the bill as it was sent, whose change is whose is not known: all the new change is told, never
  /// less than this payment's.
  PosMoney _changeOf(
    PosBill bill,
    List<PosTenderInput> own,
    List<CashGiven> sent,
  ) {
    final List<PosPayment> fresh = <PosPayment>[
      for (final PosPayment p in bill.payments)
        if (!_told.contains(p.uuid)) p,
    ];
    final List<PosPayment> left = fresh.toList();
    for (final PosTenderInput t in own) {
      if (t.tender != PosTender.cash) continue;
      final int i = left.indexWhere(
        (PosPayment p) =>
            p.tenderKind == PosTender.cash &&
            p.amount == t.amount &&
            p.tenderedAmount == t.tendered,
      );
      if (i < 0) {
        return PosMoney.sum(<PosMoney>[
          for (final PosPayment p in fresh) p.changeAmount ?? PosMoney.zero,
        ]);
      }
      left.removeAt(i);
    }
    return lostChange(bill, _told, sent);
  }

  final List<_Part> _parts = <_Part>[];
  PosTender _tab = PosTender.cash;
  late TenderDraft _draft = TenderDraft(amount: _remaining);
  String? _formError;
  bool _busy = false;

  /// Javob kelmagan to'lov: aynan shu to'lovlar bilan qayta yuborishda o'sha `Idempotency-Key`.
  /// Javobsiz qolgan to'lov: aynan o'zi (kalit, tasdiq) qayta yuboriladi.
  /// Audit F7: kept per bill by the app (`CashierServices.lostRequests`): leaving the page and coming back sends the
  /// same tender with the same key.
  late final LostRequest _lost = LostRequest(
    memory: _scope.services.lostRequests,
    scope: LostRequest.billPayScope(widget.bill.uuid),
  );

  /// To'landi, chek kutilmoqda.
  PosBillResult? _pending;

  /// The bill is settled and its receipt/close flow ran ([_afterPayment] once per bill).
  bool _finished = false;
  PosException? _blocking;

  // P6-22: choy puli (shu formadagi to'lov ustiga) va kimga (shaxsiy rejim)
  late final TextEditingController _tip = TextEditingController();
  int? _tipStaffId;

  /// Review P6 wave 2 (S5): the manager's approval for giving the tip to [_tipApprovalFor] (not the order's waiter).
  String? _tipApproval;
  int? _tipApprovalFor;

  // Avans
  late final TextEditingController _prepay = TextEditingController();

  // P6-43 sertifikat, P6-44 korxona, P6-41 QR
  final VoucherTenderController _voucher = VoucherTenderController();
  final CorporateTenderController _corporate = CorporateTenderController();
  late bool _corporateMode = _hasCorporate && !_hasCustomerAccounts;
  bool _manualQr = false;
  bool _qrActive = false;
  final GlobalKey _qrPanel = GlobalKey();
  StreamSubscription<BarcodeScan>? _scans;

  // Nasiya
  final TextEditingController _accountQuery = TextEditingController();
  final TextEditingController _accountAmount = TextEditingController();
  List<PosCustomerAccount>? _accounts;
  PosCustomerAccount? _account;
  bool _searching = false;

  PosScope get _scope => PosScope.of(context);

  PosMoney get _added => PosMoney.sum(_parts.map((_Part p) => p.input.amount));

  /// P6-22: choy puli olinadimi (`tips` moduli, bootstrap `tips.enabled`).
  PosTipSettings get _tips {
    final PosSession session = _scope.session;
    final PosTipSettings t = session.bootstrap?.tips ?? const PosTipSettings();
    return t.enabled && session.hasModule(PosModule.tips)
        ? t
        : const PosTipSettings();
  }

  /// Qo'shilgan to'lovlar va joriy formadagi choy puli (chekka kirmaydi).
  PosMoney get _tipsTotal => PosMoney.sum(<PosMoney>[
    for (final _Part p in _parts) p.input.tip ?? PosMoney.zero,
    if (_tabTakesTip) _draft.effectiveTip,
  ]);

  bool get _tabTakesTip =>
      _tips.enabled &&
      (_tab == PosTender.cash ||
          _tab == PosTender.card ||
          _tab == PosTender.qr && !_dynamicQr);

  /// P6-41: dinamik QR (modul, bootstrap `qr_payments.enabled`, internet bor) — kassir statikni tanlamagan bo'lsa.
  bool get _dynamicQr =>
      !_manualQr &&
      !limitedMode(context) &&
      _scope.session.hasModule(PosModule.qrPayments) &&
      (_scope.session.bootstrap?.qrPayments.enabled ?? false);

  bool get _hasCustomerAccounts =>
      _scope.session.hasModule(PosModule.customerAccounts);

  bool get _hasCorporate =>
      _scope.session.hasModule(PosModule.corporateAccounts);

  /// P6-43: sertifikat bilan to'lash (modul yoqilgan filial).
  bool get _hasVouchers => _scope.session.hasModule(PosModule.vouchers);

  PosMoney get _remaining {
    final PosMoney r = _bill.dueAmount - _added;
    return r.isNegative ? PosMoney.zero : r;
  }

  PosMoney get _depositAvailable => widget.depositAvailable;

  bool get _prepaymentUsed =>
      _parts.any((_Part p) => p.input.tender == PosTender.prepayment);

  /// Review P6 wave 4 (C3): the dynamic QR this bill is waiting for (as the till last saw it).
  PosQrPayment? get _waitingQr =>
      _scope.services.qrGuard?.pendingFor(_bill.uuid);

  bool get _accountUsed =>
      _parts.any((_Part p) => p.input.tender == PosTender.account);

  @override
  void initState() {
    super.initState();
    _tipStaffId = widget.order?.waiter?.id;
    if (_depositAvailable.isPositive) {
      // Avans bo'lsa birinchi taklif qilinadi (POS_SPEC 2.9)
      _tab = PosTender.prepayment;
      _prepay.text = moneyText(_min(_depositAvailable, _remaining));
    }
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    // The scanner: a certificate or a talon code goes into the open field (keyboard scanners type into a focused
    // field themselves; this is for the scan heard elsewhere and the broadcast scanners)
    _scans ??= _scope.services.hardware.scans.stream.listen(_onScan);
    // M5 S5 (review M1): an open payment page is a payment in progress ("Yangilash" waits for it)
    _paying ??= _scope.services.payments.begin();
  }

  PaymentHold? _paying;

  void _onScan(BarcodeScan scan) {
    if (!mounted || _busy || limitedMode(context)) return;
    final String code = scan.code.trim();
    if (code.isEmpty) return;
    final bool voucherLike = looksLikeVoucherCode(code);
    if (_tab == PosTender.voucher || voucherLike && _hasVouchers) {
      // Review P6 wave 4 (C11): a certificate-shaped code that is no certificate (404) is tried as a talon
      final bool fallback = _tab != PosTender.voucher && _hasCorporate;
      if (_tab != PosTender.voucher) _selectTab(PosTender.voucher);
      unawaited(_scanVoucher(code, fallback: fallback));
    } else if (_hasCorporate) {
      _scanTalon(code);
    }
  }

  Future<void> _scanVoucher(String code, {required bool fallback}) async {
    await _voucher.lookup(_scope.data, _remaining, scanned: code);
    if (!mounted || !fallback || !_voucher.notFound) return;
    _voucher.clear();
    _scanTalon(code);
  }

  void _scanTalon(String code) {
    if (_tab != PosTender.account) _selectTab(PosTender.account);
    setState(() => _corporateMode = true);
    scanIntoCorporate(_corporate, _scope.data, _remaining, code);
  }

  @override
  void dispose() {
    _paying?.release();
    unawaited(_scans?.cancel());
    _voucher.dispose();
    _corporate.dispose();
    _tip.dispose();
    _prepay.dispose();
    _accountQuery.dispose();
    _accountAmount.dispose();
    super.dispose();
  }

  static PosMoney _min(PosMoney a, PosMoney b) => a < b ? a : b;

  void _selectTab(PosTender t) {
    setState(() {
      _tab = t;
      _formError = null;
      switch (t) {
        case PosTender.cash || PosTender.card || PosTender.qr:
          _draft = TenderDraft(
            tender: t,
            amount: _remaining,
            tip: parseMoney(_tip.text),
          );
        case PosTender.prepayment:
          _prepay.text = moneyText(_min(_depositAvailable, _remaining));
        case PosTender.account:
          _accountAmount.text = moneyText(_accountDefault());
          if (_accounts == null && _hasCustomerAccounts) {
            unawaited(_searchAccounts());
          }
        case PosTender.voucher:
          if (_voucher.voucher != null) {
            final PosMoney b = _voucher.voucher!.balance;
            _voucher.amount.text = moneyText(_min(b, _remaining));
          }
      }
    });
  }

  PosMoney _accountDefault() {
    final PosMoney? available = _account?.availableCredit;
    return available == null ? _remaining : _min(available, _remaining);
  }

  /// Joriy formadagi to'lov (xato bo'lsa — `null` va [_formError]).
  _Part? _currentPart() {
    final PosMoney remaining = _remaining;
    switch (_tab) {
      case PosTender.qr when _dynamicQr:
        _formError = "To'lovni Click yoki Payme o'zi tasdiqlaydi: QR yarating va mijoz to'lashini kuting (yoki doimiy QR'ni tanlang).";
        return null;
      case PosTender.cash || PosTender.card || PosTender.qr:
        final String? error = _draft.validate(max: remaining);
        if (error != null) {
          _formError = error;
          return null;
        }
        final String label = switch (_tab) {
          PosTender.card =>
            'Karta (${cardTypes[_draft.cardType] ?? _draft.cardType}) · ${_draft.transactionId.trim()}${_draft.cardLast4.trim().isEmpty ? '' : ' · ••••${_draft.cardLast4.trim()}'}',
          PosTender.cash when _draft.tendered != null =>
            'Naqd · berildi ${_draft.tendered!.formatAmount()}, qaytim ${_draft.change.formatAmount()}',
          _ => _tab.label,
        };
        final PosMoney tip = _draft.effectiveTip;
        return _Part(
          _draft.toInput(),
          tip.isPositive ? '$label · choy puli ${tip.formatAmount()}' : label,
        );
      case PosTender.prepayment:
        final PosMoney? amount = parseMoney(_prepay.text);
        if (amount == null || !amount.isPositive) {
          _formError = 'Summani kiriting.';
          return null;
        }
        if (amount > _depositAvailable) {
          _formError =
              "Zaklad yetarli emas: mavjud ${_depositAvailable.format()}.";
          return null;
        }
        if (amount > remaining) {
          _formError = "Summa qoldiqdan ko'p: ${remaining.format()}.";
          return null;
        }
        return _Part(PosTenderInput.prepayment(amount), 'Zaklad hisobidan');
      case PosTender.account when _corporateMode:
        final ({PosTenderInput? input, String? label, String? error}) c =
            corporatePart(_corporate, remaining);
        if (c.input == null) {
          _formError = c.error;
          return null;
        }
        return _Part(c.input!, c.label!);
      case PosTender.account:
        final PosCustomerAccount? a = _account;
        if (a == null) {
          _formError = 'Nasiya hisobini tanlang.';
          return null;
        }
        if (a.isBlocked) {
          _formError = "Bu hisobga yangi nasiya to'xtatilgan.";
          return null;
        }
        final PosMoney? amount = parseMoney(_accountAmount.text);
        if (amount == null || !amount.isPositive) {
          _formError = 'Summani kiriting.';
          return null;
        }
        if (a.availableCredit != null && amount > a.availableCredit!) {
          _formError =
              'Limit yetmaydi: yana ${a.availableCredit!.format()} nasiya mumkin.';
          return null;
        }
        if (amount > remaining) {
          _formError = "Summa qoldiqdan ko'p: ${remaining.format()}.";
          return null;
        }
        return _Part(
          PosTenderInput.account(amount, accountUuid: a.uuid),
          'Nasiyaga · ${a.name}',
        );
      case PosTender.voucher:
        final ({PosTenderInput? input, String? label, String? error}) v =
            voucherPart(_voucher, remaining);
        if (v.input == null) {
          _formError = v.error;
          return null;
        }
        return _Part(v.input!, v.label!);
    }
  }

  bool get _formHasAmount => switch (_tab) {
    PosTender.prepayment => parseMoney(_prepay.text)?.isPositive ?? false,
    PosTender.account when _corporateMode =>
      _corporate.found != null &&
          (parseMoney(_corporate.amount.text)?.isPositive ?? false),
    PosTender.account =>
      _account != null &&
          (parseMoney(_accountAmount.text)?.isPositive ?? false),
    PosTender.voucher =>
      (_voucher.voucher?.status.canPay ?? false) &&
          (parseMoney(_voucher.amount.text)?.isPositive ?? false),
    // P6-41: the dynamic QR is paid by the provider, never by "To'lash"
    PosTender.qr when _dynamicQr => false,
    _ => _draft.amount?.isPositive ?? false,
  };

  /// Joriy formadagi summa (qoldiqdan oshmaydi).
  PosMoney get _formAmount {
    final PosMoney? m = switch (_tab) {
      PosTender.prepayment => parseMoney(_prepay.text),
      PosTender.account when _corporateMode => parseMoney(
        _corporate.amount.text,
      ),
      PosTender.account => parseMoney(_accountAmount.text),
      PosTender.voucher => parseMoney(_voucher.amount.text),
      _ => _draft.amount,
    };
    if (m == null) return PosMoney.zero;
    return m > _remaining ? _remaining : m;
  }

  void _addPart() {
    setState(() {
      _formError = null;
      final _Part? part = _currentPart();
      if (part == null) return;
      if (part.input.tender == PosTender.prepayment && _prepaymentUsed ||
          part.input.tender == PosTender.account && _accountUsed ||
          part.input.tender == PosTender.voucher &&
              _parts.any((_Part p) => p.label == part.label)) {
        _formError = "Bu turdagi to'lov schyotga bir marta qo'shiladi.";
        return;
      }
      _parts.add(part);
      _resetForms();
      _tip.clear();
    });
  }

  void _resetForms() {
    final bool other =
        _tab == PosTender.prepayment ||
        _tab == PosTender.account ||
        _tab == PosTender.voucher;
    _draft = TenderDraft(
      tender: other ? PosTender.cash : _tab,
      amount: _remaining,
    );
    if (_tab == PosTender.voucher) _voucher.clear();
    if (_tab == PosTender.account && _corporateMode) _corporate.clear();
    if (other) _tab = PosTender.cash;
  }

  /// To'lanadigan qismlar: qo'shilganlar, ular bo'lmasa — joriy forma.
  List<_Part>? _toSubmit() {
    if (_parts.isNotEmpty) {
      // Formada summa bo'lsa — u ham qo'shiladi; bo'sh bo'lsa schyot qisman to'lanadi
      if (!_remaining.isPositive || !_formHasAmount) {
        return List<_Part>.of(_parts);
      }
      final _Part? extra = _currentPart();
      return extra == null ? null : <_Part>[..._parts, extra];
    }
    final _Part? part = _currentPart();
    return part == null ? null : <_Part>[part];
  }

  Future<void> _submit() async {
    setState(() => _formError = null);
    final List<_Part>? parts = _toSubmit();
    if (parts == null) {
      setState(() {});
      return;
    }
    final List<PosTenderInput> tenders = <PosTenderInput>[
      for (final _Part p in parts) p.input,
    ];
    // P6-22: whom the tips go to (personal mode: the picked staff member, by default the order's waiter)
    final bool anyTip = tenders.any(
      (PosTenderInput t) => t.tip?.isPositive ?? false,
    );
    int? tipStaff = anyTip && _tips.picksStaff ? _tipStaffId : null;
    // Review P6 wave 2 (S5): someone other than the order's waiter needs tips.manage or a manager's PIN; offline
    // there is no approval — the tip goes to the waiter
    final int? waiterId = widget.order?.waiter?.id;
    String? tipToken;
    if (tipStaff != null &&
        tipStaff != waiterId &&
        !_scope.session.can(PosPermissions.tipsManage)) {
      if (limitedMode(context)) {
        tipStaff = waiterId;
        showPosMessage(
          context,
          "Internetsiz menejer tasdig'i yo'q: choy puli buyurtma ofitsiantiga yoziladi.",
        );
      } else {
        if (_tipApproval == null || _tipApprovalFor != tipStaff) {
          final ApprovalToken? ok = await showManagerApproval(
            context,
            permission: PosPermissions.tipsManage,
            reason: "Choy pulini buyurtma ofitsiantidan boshqa xodimga berish uchun menejer tasdig'i kerak.",
          );
          if (ok == null || !mounted) return;
          _tipApproval = ok.token;
          _tipApprovalFor = tipStaff;
        }
        tipToken = _tipApproval;
      }
    }
    // Review P6 wave 4 (C3): offline, a QR on this bill may still be paid from the customer's phone
    final PosQrPayment? waitingQr = limitedMode(context) ? _waitingQr : null;
    final PosBill billBefore = _bill;
    if (waitingQr != null) {
      final bool sure = await confirmAction(
        context,
        title: 'QR hali kutilmoqda',
        message:
            "Bu schyotga ${waitingQr.providerLabel ?? waitingQr.provider?.label ?? 'QR'} QR (${waitingQr.amount.format()}) "
            "yaratilgan va u hali to'lanishi mumkin. Mijoz QR orqali to'lamaganiga ishonch hosil qiling. Internet "
            "tiklangach kassa QR'ni tekshiradi: to'lanmagan bo'lsa bekor qiladi, to'langan bo'lsa bu pul yuborilmaydi "
            "va uni mijozga qaytarasiz.",
        confirmLabel: "To'lamagan — olaman",
      );
      if (!sure || !mounted) return;
    }
    final PosMoney tipped = PosMoney.sum(<PosMoney>[
      for (final PosTenderInput t in tenders) t.tip ?? PosMoney.zero,
    ]);
    final String signature =
        '${tenders.map((PosTenderInput t) => t.toJson().toString()).join('|')}|$tipStaff|$tipToken';
    setState(() {
      _busy = true;
      _blocking = null;
    });
    final LostRequestMemory memory = _scope.services.lostRequests;
    final String scope = LostRequest.billPayScope(_bill.uuid);
    final bool firstSend = memory.cashSent(scope, signature, <CashGiven>[
      for (final PosTenderInput t in tenders)
        if (t.tender == PosTender.cash && t.tendered != null)
          (amount: t.amount, given: t.tendered!),
    ]);
    try {
      final PosBillResult r = await _lost.run<PosBillResult>(
        context,
        signature,
        (String? token, String? key) => _scope.data.billing.pay(
          _bill.uuid,
          tenders: tenders,
          shiftUuid: _scope.session.shift?.uuid,
          approvalToken: token,
          idempotencyKey: key,
          tipStaffId: tipStaff,
          tipApprovalToken: tipToken,
        ),
      );
      _tipApproval = null;
      _tipApprovalFor = null;
      if (waitingQr != null) {
        // Recorded with who confirmed it: checked against the server before the payment is sent
        await _scope.services.qrGuard?.record(
          billBefore: billBefore,
          qr: waitingQr,
          tenders: tenders,
          staffId: _scope.session.staffId,
          staffName: _scope.session.staffName,
        );
      }
      if (!mounted) return;
      _bill = r.bill;
      _parts.clear();
      _tip.clear();
      if (tipped.isPositive) {
        showPosMessage(
          context,
          "Choy puli ${tipped.format()} yozildi (chekka kirmaydi).",
        );
      }
      final bool cash = tenders.any(
        (PosTenderInput t) => t.tender == PosTender.cash,
      );
      await _afterPayment(r, openDrawer: cash, own: tenders);
    } on PosNetworkException {
      if (mounted) {
        showPosMessage(
          context,
          "Aloqa yo'q: to'lov holati noma'lum. Xuddi shu to'lovni qayta yuborish xavfsiz — ikki marta yozilmaydi.",
        );
      }
    } on PosConflict catch (e) {
      // With no reason: the same request is still being worked on, it may yet be taken
      if (firstSend && e.reason != null) memory.cashRefused(scope, signature);
      if (e.reason == 'shift_not_open' || e.reason == PosReasons.shiftClosed) {
        // P3-35: closed by a Z meanwhile, no money taken: the shift is read again, a new one is needed
        if (e.reason == PosReasons.shiftClosed) unawaited(reloadShift(_scope));
        if (mounted) setState(() => _blocking = e);
      } else if (mounted) {
        _refused(e, tenders);
      }
    } on Object catch (e) {
      final int? status = e is PosException ? e.statusCode : null;
      if (firstSend &&
          (e is PosApprovalCancelled ||
              (status != null && status >= 400 && status < 500))) {
        memory.cashRefused(scope, signature);
      }
      // An expired or used approval is asked for again on the next try
      if (e is PosApprovalRejected) {
        _tipApproval = null;
        _tipApprovalFor = null;
      }
      if (e is PosRejected && e.reason == 'nothing_to_pay') {
        // Wave X: the server's bill has nothing to pay (a 100% discount given meanwhile): no money is taken; the
        // bill is read again and the page offers to close it without a payment
        await _reloadBill(e.message);
      } else if (mounted) {
        _refused(e, tenders);
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  // --- to'lovsiz yopish (100% chegirma) ------------------------------------------------------------------------------

  /// Wave X: nothing is owed on this bill and nothing was paid into it (a 100% discount): it is closed with one
  /// button and no tender (`tenders: []`).
  bool get _nothingToPay =>
      !_bill.total.isPositive &&
      !_bill.isPaid &&
      _bill.status != 'void' &&
      !_bill.isTaken;

  /// The bill as the server has it now (after `nothing_to_pay`); the tenders entered so far are dropped: none of
  /// them was taken.
  Future<void> _reloadBill(String message) async {
    final PosScope scope = _scope;
    PosBill? fresh;
    try {
      final PosBilling billing = await scope.data.billing.bills(
        _bill.orderUuid,
      );
      for (final PosBill b in billing.bills) {
        if (b.uuid == _bill.uuid) fresh = b;
      }
    } on PosException {
      fresh = null;
    }
    if (!mounted) return;
    setState(() {
      if (fresh != null) _bill = fresh;
      _parts.clear();
      _formError = null;
    });
    showPosMessage(context, message);
  }

  Future<void> _closeFree() async {
    if (_busy) return;
    if (limitedMode(context)) {
      showPosMessage(context, _freeNeedsInternet);
      return;
    }
    setState(() {
      _busy = true;
      _blocking = null;
    });
    try {
      // The same lost-request memory as a payment of this bill: an answer that never came is asked again with the
      // same key, so the bill is never closed twice
      final PosBillResult r = await _lost.run<PosBillResult>(
        context,
        'complimentary',
        (String? token, String? key) => _scope.data.billing.pay(
          _bill.uuid,
          tenders: const <PosTenderInput>[],
          shiftUuid: _scope.session.shift?.uuid,
          approvalToken: token,
          idempotencyKey: key,
        ),
      );
      if (!mounted) return;
      _bill = r.bill;
      await _afterPayment(r, openDrawer: false);
    } on PosOfflineUnavailable catch (e) {
      if (mounted) showPosMessage(context, e.message);
    } on PosNetworkException {
      if (mounted) {
        showPosMessage(
          context,
          "Aloqa yo'q: schyot yopilgani noma'lum. Buyurtma saqlanib turibdi: internet tiklangach shu tugmani qayta "
          "bosing — ikki marta yopilmaydi.",
        );
      }
    } on PosConflict catch (e) {
      if (e.reason == 'shift_not_open' || e.reason == PosReasons.shiftClosed) {
        if (e.reason == PosReasons.shiftClosed) unawaited(reloadShift(_scope));
        if (mounted) setState(() => _blocking = e);
      } else if (mounted) {
        showPosError(context, e);
      }
    } on PosApprovalCancelled {
      // The manager's PIN was not given: nothing happened
    } on PosRejected catch (e) {
      if (e.reason == 'tenders_required') {
        // The bill has something to pay after all (the discount was changed meanwhile): the usual form
        await _reloadBill(
          "Schyot o'zgargan: endi to'lanadigan summa bor. To'lov turini tanlang.",
        );
      } else if (mounted) {
        showPosError(context, e);
      }
    } on Object catch (e) {
      if (mounted) showPosError(context, e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  static const String _freeNeedsInternet =
      "To'lovsiz yopish uchun internet kerak. Buyurtma saqlanib turibdi: internet tiklangach shu tugmani bosing.";

  Widget _freeClose(RzColors c) {
    final bool limited = limitedMode(context);
    return Center(
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 560),
        child: ListView(
          shrinkWrap: true,
          padding: const EdgeInsets.all(16),
          children: <Widget>[
            PosCard(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: <Widget>[
                  Icon(Icons.redeem_rounded, size: 56, color: c.fgMuted),
                  const SizedBox(height: 12),
                  Text(
                    "To'lanadigan summa yo'q",
                    key: const ValueKey<String>('payment-free-title'),
                    textAlign: TextAlign.center,
                    style: RzType.title.copyWith(color: c.fg),
                  ),
                  const SizedBox(height: 8),
                  Text(
                    "Bu schyotga 100% chegirma berilgan. Pul olinmaydi va fiskal chek chiqmaydi: schyot to'lovsiz "
                    "yopiladi va smena hisobotida alohida ko'rinadi.",
                    textAlign: TextAlign.center,
                    style: RzType.body.copyWith(color: c.fgMuted),
                  ),
                  const SizedBox(height: 12),
                  AmountRow(
                    label: 'Taomlar',
                    amount: _bill.subtotal,
                    muted: true,
                  ),
                  if (!_bill.discount.isZero)
                    AmountRow(
                      label: 'Chegirma',
                      amount: _bill.discount.abs(),
                      negative: true,
                    ),
                  AmountRow(
                    label: "To'lanadi",
                    amount: _bill.total,
                    bold: true,
                  ),
                  if (limited) ...<Widget>[
                    const SizedBox(height: 12),
                    const NoticeBanner(
                      key: ValueKey<String>('payment-free-offline'),
                      message: _freeNeedsInternet,
                      icon: Icons.wifi_off_rounded,
                    ),
                  ],
                  if (_blocking != null) ...<Widget>[
                    const SizedBox(height: 12),
                    _shiftBanner(),
                  ],
                  const SizedBox(height: 16),
                  // Never focused, as "To'lash": a plain Enter cannot close a bill; Ctrl+Enter does
                  ExcludeFocus(
                    child: RzButton(
                      key: const ValueKey<String>('payment-close-free'),
                      label: "Yopish, to'lov yo'q",
                      icon: Icons.check_rounded,
                      size: RzButtonSize.lg,
                      fullWidth: true,
                      loading: _busy,
                      onPressed: _busy || limited ? null : _closeFree,
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _shiftBanner() => NoticeBanner(
    message: _blocking!.message,
    tone: StatusTone.danger,
    action: RzButton(
      label: 'Smenani ochish',
      variant: RzButtonVariant.secondary,
      onPressed: () {
        final PosScope scope = _scope;
        Navigator.of(context).popUntil((Route<Object?> r) => r.isFirst);
        scope.go(CashierDestination.shift);
      },
    ),
  );

  /// To'lov rad etildi: korxona limiti, sertifikat qoldig'i va boshqalar oddiy matn bilan (naqd/karta taklifi); ochiq
  /// formadagi xodim yoki sertifikat qayta o'qiladi (qoldiq o'zgargan bo'lishi mumkin).
  void _refused(Object e, List<PosTenderInput> tenders) {
    final String? text = paymentRefusalText(e);
    if (text == null) {
      showPosError(context, e);
      return;
    }
    setState(() => _formError = text);
    showPosMessage(context, text);
    if (tenders.any((PosTenderInput t) => t.tender == PosTender.voucher) &&
        _voucher.voucher != null) {
      unawaited(_voucher.lookup(_scope.data, _remaining));
    }
    if (tenders.any((PosTenderInput t) => t.tender == PosTender.account) &&
        _corporate.found != null) {
      unawaited(_corporate.lookup(_scope.data, _remaining));
      // keep the plain message (the lookup may say it in its own words)
    }
  }

  /// P6-41: provayder QR'ni tasdiqladi — schyot qayta o'qilgan; sotuv cheki va yopish odatdagidek (kassir bosmaydi).
  Future<void> _onQrPaid(PosBillResult r) async {
    if (!mounted) return;
    setState(() {
      _bill = r.bill;
      _qrActive = false;
    });
    // A part paid by QR: _afterPayment tells what is left
    if (!r.bill.dueAmount.isPositive) {
      showPosMessage(context, "QR orqali to'landi.");
    }
    await _afterPayment(r, openDrawer: false);
  }

  /// Review wave U (S3): leaves with [outcome] from this page's own route. A plain `Navigator.pop` takes the top
  /// route, which may be a dialog opened from the page (manager approval, "QR hali kutilmoqda", the key list) when a
  /// QR confirmation arrives: the dialog would get the outcome and the page would stay. Whatever stands over the
  /// page is dismissed first (its caller gets `null`).
  void _close(PaymentOutcome outcome) {
    final ModalRoute<Object?>? route = ModalRoute.of(context);
    final NavigatorState navigator = Navigator.of(context);
    if (route == null || !route.isActive) {
      // No route of its own (or already leaving): nothing above it can be told apart
      navigator.pop(outcome);
      return;
    }
    navigator.popUntil((Route<Object?> r) => identical(r, route));
    navigator.pop(outcome);
  }

  PaymentOutcome _outcome(PosBillResult r) =>
      PaymentOutcome(bill: r.bill, order: r.order, change: _change);

  /// Paid, the receipt is still on its way ("Keyinroq", Esc).
  PaymentOutcome get _later => _outcome(_pending!);

  Future<void> _afterPayment(
    PosBillResult r, {
    required bool openDrawer,
    List<PosTenderInput> own = const <PosTenderInput>[],
  }) async {
    // Review P6 wave 4 (C11): once per bill — a QR confirmation and "To'lash" may both answer with the paid bill
    if (_finished) return;
    final LostRequestMemory memory = _scope.services.lostRequests;
    final String scope = LostRequest.billPayScope(r.bill.uuid);
    _change = _changeOf(r.bill, own, memory.cashUntold(scope));
    // Told by this page and its outcome
    if (own.isNotEmpty || _change.isPositive) memory.cashTold(scope);
    final ReceiptPrinter printer = ReceiptPrinter.of(context);
    if (r.bill.fiscal.status == 'issued') {
      // Rebuilt: the back arrow is held too while the receipt is read ([_settling])
      setState(() => _finished = true);
      await printSale(context, r.bill, widget.order, openDrawer: openDrawer);
      if (!mounted) return;
      _close(_outcome(r));
      return;
    }
    if (r.bill.fiscal.status == 'not_required') {
      // Wave X: a bill a 100% discount took whole: paid with no payment, no fiscal receipt is due or awaited. The
      // guest's slip says so; the drawer stays shut
      setState(() => _finished = true);
      await printSale(context, r.bill, widget.order);
      if (!mounted) return;
      _close(_outcome(r));
      return;
    }
    if (r.bill.fiscal.status == 'offline') {
      _finished = true;
      // P3-31: the money is taken offline; the sale receipt is registered and printed once the till is back online
      if (openDrawer) printer.openDrawer();
      showPosMessage(context, PaymentPage.paidOffline);
      _close(_outcome(r));
      return;
    }
    if (r.bill.dueAmount.isPositive) {
      // Qisman to'landi: qolgani keyingi to'lovda
      if (openDrawer) printer.openDrawer();
      setState(() {
        _draft = TenderDraft(amount: _remaining);
        _tab = PosTender.cash;
      });
      showChangeMessage(
        context,
        _change,
        "Qisman to'landi. Qoldi: ${r.bill.dueAmount.format()}",
      );
      _told.addAll(<String>[
        for (final PosPayment p in r.bill.payments) p.uuid,
      ]);
      return;
    }
    // Pul olindi, chek kutilmoqda
    _finished = true;
    if (openDrawer) printer.openDrawer();
    setState(() => _pending = r);
  }

  Future<void> _retryFiscal() async {
    setState(() => _busy = true);
    await runGuarded(context, () async {
      final PosBillResult r = await _scope.data.billing.fiscalRetry(_bill.uuid);
      if (!mounted) return;
      _bill = r.bill;
      if (r.bill.fiscal.status == 'issued') {
        await printSale(context, r.bill, widget.order);
        if (!mounted) return;
        _close(_outcome(r));
      } else {
        setState(() => _pending = r);
        showPosMessage(
          context,
          r.bill.fiscal.isRefused ? refusedReceiptText(r.bill.fiscal) : "Chek hali kutilmoqda. Birozdan keyin qayta urinib ko'ring yoki Navbat bo'limidan kuzating.",
        );
      }
    });
    if (mounted) setState(() => _busy = false);
  }

  Future<void> _searchAccounts() async {
    setState(() => _searching = true);
    try {
      final String q = _accountQuery.text.trim();
      final List<PosCustomerAccount> list = q.isEmpty
          ? (await _scope.data.accounts.debtors()).accounts
          : (await _scope.data.accounts.list(query: q)).accounts;
      if (mounted) setState(() => _accounts = list);
    } on PosException catch (e) {
      if (mounted) showPosError(context, e);
    } finally {
      if (mounted) setState(() => _searching = false);
    }
  }

  Future<void> _createAccount() async {
    if (!ensurePlan(context, PosFeature.customerAccounts)) return;
    final PosCustomerAccount? created = await showAccountForm(
      context,
      initialQuery: _accountQuery.text.trim(),
    );
    if (created == null || !mounted) return;
    setState(() {
      _account = created;
      _accounts = <PosCustomerAccount>[created, ...?_accounts];
      _accountAmount.text = moneyText(_accountDefault());
    });
  }

  // --- klaviatura -----------------------------------------------------------------------------------------------------

  /// "To'lash" and Ctrl+Enter: the same check and the same [_submit].
  bool get _canSubmit => !_busy && (_parts.isNotEmpty || _remaining.isPositive);

  /// Something of this payment would be lost by leaving.
  bool get _started => _parts.isNotEmpty;

  /// The payment's result is known and the page is on its way out (the sale receipt is being read and printed): not
  /// the "chek kutilmoqda" screen, which waits for the cashier.
  bool get _settling => _finished && _pending == null;

  /// A dialog must not be open when a request in flight or a QR confirmation closes this page with its result, and
  /// nothing may leave the page with no result once the payment is known.
  bool get _inFlight => _busy || _qrActive || _settling;

  Future<void> _escape() async {
    if (_pending != null) {
      _close(_later);
      return;
    }
    if (_started) {
      final bool leave = await confirmAction(
        context,
        title: "To'lov boshlangan",
        message: "Qo'shilgan to'lovlar saqlanmaydi. Orqaga qaytilsinmi?",
        confirmLabel: 'Chiqish',
      );
      if (!leave || !mounted) return;
    }
    Navigator.pop(context);
  }

  Map<Type, Action<Intent>> get _pageActions => <Type, Action<Intent>>{
    PosCashTenderIntent: PosShortcutAction<PosCashTenderIntent>(
      (_) => _selectTab(PosTender.cash),
      enabled: () => !_busy && _pending == null,
    ),
    PosCardTenderIntent: PosShortcutAction<PosCardTenderIntent>(
      (_) => _selectTab(PosTender.card),
      enabled: () => !_busy && _pending == null,
    ),
    PosConfirmPaymentIntent: PosShortcutAction<PosConfirmPaymentIntent>(
      (_) => unawaited(_nothingToPay ? _closeFree() : _submit()),
      enabled: () => _pending == null && (_nothingToPay ? !_busy : _canSubmit),
    ),
    PosBackIntent: PosShortcutAction<PosBackIntent>(
      (_) => unawaited(_escape()),
      enabled: () => !_inFlight,
    ),
    PosHelpIntent: PosShortcutAction<PosHelpIntent>(
      (_) => unawaited(showShortcutHelp(context)),
      enabled: () => !_inFlight,
    ),
    // Locking closes the page: never under a payment request, nor while a known payment is closing the page or waits
    // for its receipt (the caller has not shown the change yet)
    PosLockIntent: PosShortcutAction<PosLockIntent>(
      (_) => unawaited(_scope.session.lock()),
      enabled: () => !_busy && !_settling && _pending == null,
    ),
  };

  @override
  Widget build(BuildContext context) => PopScope<Object?>(
    // The back arrow and the system back: the same rule as Esc once the payment is known ([_close] still leaves)
    canPop: !_settling && _pending == null,
    onPopInvokedWithResult: (bool left, Object? result) {
      if (_pending == null) return;
      // Paid, the receipt is late: leaving tells the result (the change with it), as "Keyinroq" does
      if (!left) {
        _close(_later);
      } else if (result == null) {
        widget.onSignedOut?.call(_later);
      }
    },
    child: PosShortcutPage(actions: _pageActions, child: _page(context)),
  );

  /// From this width the sum and the button stand beside the form.
  static const double _wideFrom = 900;

  /// On a phone "To'lash" stays at the bottom, under the thumb: above the form it was out of reach, and out of sight
  /// once the change was read. The page's own bar, so that a message appears over it and never on it; it rises with
  /// the keyboard.
  Widget _submitBar(RzColors c) => Padding(
    padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
    child: DecoratedBox(
      decoration: BoxDecoration(
        color: c.surface,
        border: Border(top: BorderSide(color: c.line)),
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
          child: _submitArea(c),
        ),
      ),
    ),
  );

  Widget _page(BuildContext context) {
    final RzColors c = context.rz;
    final bool bar =
        _pending == null &&
        !_nothingToPay &&
        MediaQuery.sizeOf(context).width < _wideFrom;
    return Scaffold(
      backgroundColor: c.page,
      appBar: AppBar(
        title: Text(
          widget.billsCount > 1 ? "To'lov · ${_bill.number}-schyot" : "To'lov",
        ),
      ),
      bottomNavigationBar: bar
          ? OfflineStatusBuilder(
              builder: (BuildContext context, _) => _submitBar(c),
            )
          : null,
      // Review P6 wave 4 (C3): the page follows the till going offline and back (the QR panel's state)
      body: OfflineStatusBuilder(
        builder: (BuildContext context, _) => _pending != null
            ? _fiscalWaiting(c)
            : (_nothingToPay ? _freeClose(c) : _form(c)),
      ),
    );
  }

  Widget _fiscalWaiting(RzColors c) => Center(
    child: ConstrainedBox(
      constraints: const BoxConstraints(maxWidth: 520),
      child: PosCard(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            Icon(
              _bill.fiscal.isRefused
                  ? Icons.receipt_long_outlined
                  : Icons.hourglass_top_rounded,
              size: 56,
              color: c.warning,
            ),
            const SizedBox(height: 12),
            Text(
              _bill.fiscal.isRefused
                  ? 'Pul olindi: ${_bill.paidAmount.format()}'
                  : 'Fiskal chek kutilmoqda',
              textAlign: TextAlign.center,
              style: RzType.title.copyWith(color: c.fg),
            ),
            const SizedBox(height: 8),
            Text(
              _bill.fiscal.isRefused
                  ? refusedReceiptText(_bill.fiscal)
                  : "Pul olindi (${_bill.paidAmount.format()}), lekin sotuv cheki hali chiqmadi: soliq tizimi javob bermadi. "
                        "Chek chiqmaguncha buyurtma yopilmaydi. Server chekni o'zi qayta so'raydi.",
              key: const ValueKey<String>('fiscal-waiting-text'),
              textAlign: TextAlign.center,
              style: RzType.body.copyWith(color: c.fgMuted),
            ),
            if (_change.isPositive) ...<Widget>[
              const SizedBox(height: 12),
              AmountRow(
                label: 'Qaytim',
                amount: _change,
                bold: true,
                large: true,
                tone: StatusTone.success,
              ),
            ],
            if (_bill.fiscal.error != null &&
                !_bill.fiscal.isRefused) ...<Widget>[
              const SizedBox(height: 8),
              Text(
                _bill.fiscal.error!,
                textAlign: TextAlign.center,
                style: RzType.footnote.copyWith(color: c.dangerSoftFg),
              ),
            ],
            const SizedBox(height: 16),
            RzButton(
              label: 'Qayta urinish',
              icon: Icons.refresh_rounded,
              size: RzButtonSize.lg,
              onPressed: _busy ? null : _retryFiscal,
            ),
            const SizedBox(height: 8),
            RzButton(
              label: 'Keyinroq (Navbatda kuzatish)',
              variant: RzButtonVariant.ghost,
              onPressed: () => _close(_later),
            ),
          ],
        ),
      ),
    ),
  );

  Widget _form(RzColors c) {
    final Widget entry = _entry(c);
    return LayoutBuilder(
      builder: (BuildContext context, BoxConstraints box) {
        if (box.maxWidth < _wideFrom) {
          return ListView(
            padding: const EdgeInsets.all(16),
            children: <Widget>[_summary(c), const SizedBox(height: 16), entry],
          );
        }
        return Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: <Widget>[
            Expanded(
              flex: 4,
              child: ListView(
                padding: const EdgeInsets.all(16),
                children: <Widget>[
                  _summary(c),
                  const SizedBox(height: 12),
                  _submitArea(c),
                ],
              ),
            ),
            Expanded(
              flex: 6,
              child: ListView(
                padding: const EdgeInsets.fromLTRB(0, 16, 16, 16),
                children: <Widget>[entry],
              ),
            ),
          ],
        );
      },
    );
  }

  Widget _summary(RzColors c) {
    final PosMoney remaining = _remaining;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        PosCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              Text("To'lanadi", style: RzType.body.copyWith(color: c.fgMuted)),
              Text(
                _bill.dueAmount.format(),
                key: const ValueKey<String>('payment-due'),
                style: RzType.display.copyWith(
                  color: c.fg,
                  fontWeight: FontWeight.w800,
                ),
              ),
              if (_bill.paidAmount.isPositive)
                AmountRow(
                  label: "Oldin to'langan",
                  amount: _bill.paidAmount,
                  muted: true,
                ),
              AmountRow(label: 'Schyot jami', amount: _bill.total, muted: true),
              // P6-22: tips are on top of the bill and never on the receipt: shown apart
              if (_tipsTotal.isPositive) ...<Widget>[
                AmountRow(
                  label: 'Choy puli (chekka kirmaydi)',
                  amount: _tipsTotal,
                  tone: StatusTone.info,
                ),
                Text(
                  'Chek: ${(_added + (_formHasAmount && remaining.isPositive ? _formAmount : PosMoney.zero)).format()}, '
                  'choy puli: ${_tipsTotal.format()}',
                  key: const ValueKey<String>('payment-tip-summary'),
                  style: RzType.footnote.copyWith(color: c.fgMuted),
                ),
              ],
              if (_parts.isNotEmpty) ...<Widget>[
                const Divider(height: 24),
                for (var i = 0; i < _parts.length; i++)
                  Row(
                    children: <Widget>[
                      Expanded(
                        child: Text(
                          _parts[i].label,
                          style: RzType.body.copyWith(color: c.fg),
                        ),
                      ),
                      Text(
                        _parts[i].input.amount.format(),
                        style: RzType.body.copyWith(color: c.fg),
                      ),
                      IconButton(
                        tooltip: "Olib tashlash",
                        icon: const Icon(Icons.close_rounded),
                        onPressed: () => setState(() => _parts.removeAt(i)),
                      ),
                    ],
                  ),
                AmountRow(
                  label: 'Qoldi',
                  amount: remaining,
                  bold: true,
                  tone: remaining.isZero
                      ? StatusTone.success
                      : StatusTone.warning,
                ),
              ],
            ],
          ),
        ),
      ],
    );
  }

  Widget _submitArea(RzColors c) {
    final PosMoney remaining = _remaining;
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        if (_blocking != null) ...<Widget>[
          _shiftBanner(),
          const SizedBox(height: 12),
        ],
        // Never focused: a plain Enter (a person's or a scanner's) cannot take money; Ctrl+Enter does
        ExcludeFocus(
          child: Tooltip(
            message: "To'lash (Ctrl+Enter)",
            child: RzButton(
              key: const ValueKey<String>('payment-submit'),
              label: _parts.isEmpty
                  ? "To'lash"
                  : "To'lash: ${(_added + (_formHasAmount && remaining.isPositive ? _formAmount : PosMoney.zero)).format()}",
              icon: Icons.check_rounded,
              size: RzButtonSize.lg,
              fullWidth: true,
              onPressed: _canSubmit ? _submit : null,
            ),
          ),
        ),
        if (_parts.isNotEmpty && remaining.isPositive && !_formHasAmount)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: Text(
              "Qoldiq keyingi to'lovda olinadi (schyot qisman to'lanadi).",
              style: RzType.footnote.copyWith(color: c.fgMuted),
            ),
          ),
      ],
    );
  }

  Widget _entry(RzColors c) {
    final bool mixedReady = _remaining.isPositive;
    // P3-31: offline only cash and a separate card terminal (POS_SPEC 5.1)
    final bool limited = limitedMode(context);
    if (limited && _tab != PosTender.cash && _tab != PosTender.card) {
      _tab = PosTender.cash;
      // The form follows (a QR tab open when the network went must not send a QR tender offline)
      _draft = TenderDraft(amount: _remaining);
      _formError = null;
    }
    final bool qrOffline = limited && _waitingQr != null;
    return PosCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          ChoiceRow<PosTender>(
            options: <PosTender, String>{
              PosTender.cash: 'Naqd',
              PosTender.card: 'Karta',
              if (!limited) PosTender.qr: 'QR',
              if (!limited && _depositAvailable.isPositive)
                PosTender.prepayment: 'Zaklad',
              // P6-11: nasiya only where the format has customer accounts; P6-44: or corporate accounts
              if (!limited && (_hasCustomerAccounts || _hasCorporate))
                PosTender.account: _hasCustomerAccounts ? 'Nasiya' : 'Korxona',
              // P6-43: a gift certificate's balance (online only: the balance is on the server)
              if (!limited && _hasVouchers) PosTender.voucher: 'Sertifikat',
            },
            selected: _tab,
            onSelected: _selectTab,
          ),
          if (limited) ...<Widget>[
            const SizedBox(height: 12),
            const NoticeBanner(
              icon: Icons.cloud_off_rounded,
              message: "Internetsiz rejim: faqat naqd va karta. QR (Click, Payme — doimiy QR ham), zaklad, nasiya, korxona va sertifikat internet tiklangach. Fiskal chek internet tiklangach chiqadi.",
            ),
          ],
          const SizedBox(height: 16),
          // P6-41: a QR waiting for the customer stays alive (polling, events) while another tab is open; review P6
          // wave 4 (C3): offline it stays in sight — the provider may still confirm it
          if (_dynamicQr && (_tab == PosTender.qr || _qrActive) || qrOffline)
            Offstage(
              offstage: !qrOffline && _tab != PosTender.qr,
              child: QrPaymentPanel(
                key: _qrPanel,
                bill: _bill,
                amount: _remaining,
                order: widget.order,
                billsCount: widget.billsCount,
                offline: limited,
                onPaid: (PosBillResult r) => unawaited(_onQrPaid(r)),
                onManual: () => setState(() {
                  _manualQr = true;
                  _formError = null;
                  _draft = TenderDraft(
                    tender: PosTender.qr,
                    amount: _remaining,
                  );
                }),
                onActive: (bool active) {
                  if (mounted && active != _qrActive) {
                    setState(() => _qrActive = active);
                  }
                },
              ),
            ),
          switch (_tab) {
            PosTender.qr when _dynamicQr => const SizedBox.shrink(),
            PosTender.cash || PosTender.card || PosTender.qr => TenderForm(
              key: ValueKey<Object>('form-$_tab-${_parts.length}'),
              draft: _draft,
              showTenderChoice: false,
              tenders: <PosTender>[_tab],
              error: _formError,
              onChanged: () => setState(() => _formError = null),
            ),
            PosTender.prepayment => _prepaymentForm(c),
            PosTender.account => _accountForm(c),
            PosTender.voucher => VoucherTenderForm(
              controller: _voucher,
              formError: _formError,
              onLookup: () {
                setState(() => _formError = null);
                unawaited(_voucher.lookup(_scope.data, _remaining));
              },
            ),
          },
          if (_tab == PosTender.qr &&
              _dynamicQr &&
              _formError != null) ...<Widget>[
            const SizedBox(height: 8),
            Text(
              _formError!,
              style: RzType.body.copyWith(color: c.dangerSoftFg),
            ),
          ],
          if (_tabTakesTip) _tipSection(c),
          const SizedBox(height: 16),
          if (mixedReady && !(_tab == PosTender.qr && _dynamicQr))
            RzButton(
              key: const ValueKey<String>('payment-add'),
              label: "Qo'shish (aralash to'lov)",
              icon: Icons.add_rounded,
              variant: RzButtonVariant.secondary,
              onPressed: _busy ? null : _addPart,
            ),
        ],
      ),
    );
  }

  /// P6-22: choy puli — summa, (naqd) "Qaytimni choy puli qilish", shaxsiy rejimda kimga (sukut — buyurtma
  /// ofitsianti). Choy puli schyotdan tashqari: fiskal chekka kirmaydi.
  Widget _tipSection(RzColors c) {
    final PosTipSettings settings = _tips;
    final bool cash = _tab == PosTender.cash;
    final PosMoney tip = _draft.effectiveTip;
    // Review P6 wave 2 (S5): only the branch's tip roles (waiters by default) may take a tip
    final List<PosStaffRef> staff = <PosStaffRef>[
      ...?_scope.session.bootstrap?.staff.where(
        (PosStaffRef s) => s.role == 'waiter' && settings.takes(s.role),
      ),
      ...?_scope.session.bootstrap?.staff.where(
        (PosStaffRef s) =>
            s.role != 'waiter' && s.role != 'owner' && settings.takes(s.role),
      ),
    ];
    final PosRef? waiter = widget.order?.waiter;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        const Divider(height: 32),
        Row(
          children: <Widget>[
            Icon(Icons.volunteer_activism_outlined, color: c.fgMuted),
            const SizedBox(width: 8),
            Expanded(
              child: Text(
                'Choy puli',
                style: RzType.headline.copyWith(color: c.fg),
              ),
            ),
            Flexible(
              child: Text(
                'chekka kirmaydi',
                textAlign: TextAlign.right,
                style: RzType.footnote.copyWith(color: c.fgMuted),
              ),
            ),
          ],
        ),
        const SizedBox(height: 8),
        MoneyField(
          fieldKey: const ValueKey<String>('tip-amount'),
          controller: _tip,
          label: 'Choy puli summasi',
          helperText: cash && _draft.tipFromChange && _draft.tip == null
              ? "Bo'sh — butun qaytim choy puliga"
              : null,
          onChanged: (PosMoney? m) => setState(() {
            _draft.tip = m;
            _formError = null;
          }),
        ),
        if (cash)
          SwitchListTile(
            key: const ValueKey<String>('tip-from-change'),
            contentPadding: EdgeInsets.zero,
            title: const Text('Qaytimni choy puli qilish'),
            subtitle: _draft.tendered == null
                ? const Text('Mijoz bergan pulni kiriting')
                : null,
            value: _draft.tipFromChange,
            onChanged: (bool v) => setState(() {
              _draft.tipFromChange = v;
              _formError = null;
            }),
          ),
        if (tip.isPositive && settings.mode == PosTipMode.pool)
          Text(
            "Umumiy choy puliga: kun (smena) oxirida qoidaga ko'ra bo'linadi.",
            style: RzType.footnote.copyWith(color: c.fgMuted),
          ),
        if (tip.isPositive && settings.picksStaff) ...<Widget>[
          const SizedBox(height: 8),
          Text('Kimga', style: RzType.footnote.copyWith(color: c.fgMuted)),
          const SizedBox(height: 6),
          ChoiceRow<int>(
            key: const ValueKey<String>('tip-staff'),
            options: <int, String>{
              if (waiter != null &&
                  !staff.any((PosStaffRef s) => s.id == waiter.id))
                waiter.id: waiter.name ?? 'Ofitsiant',
              for (final PosStaffRef s in staff) s.id: s.name,
            },
            selected: _tipStaffId,
            onSelected: (int id) => setState(() => _tipStaffId = id),
          ),
          if (_tipStaffId == null)
            Padding(
              padding: const EdgeInsets.only(top: 6),
              child: Text(
                "Xodim tanlanmasa choy puli hech kimga biriktirilmaydi (menejer keyin beradi).",
                style: RzType.footnote.copyWith(color: c.warningSoftFg),
              ),
            )
          else if (_tipStaffId != waiter?.id &&
              !_scope.session.can(PosPermissions.tipsManage))
            Padding(
              key: const ValueKey<String>('tip-staff-approval-hint'),
              padding: const EdgeInsets.only(top: 6),
              child: Text(
                "Buyurtma ofitsiantidan boshqa xodimga — menejer tasdig'i bilan.",
                style: RzType.footnote.copyWith(color: c.fgMuted),
              ),
            ),
        ],
      ],
    );
  }

  Widget _prepaymentForm(RzColors c) {
    final PosBooking? b = widget.booking;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        if (!_depositAvailable.isPositive)
          const NoticeBanner(
            message: "Bu buyurtmaning bron zakladi yo'q.",
            tone: StatusTone.neutral,
          )
        else ...<Widget>[
          AmountRow(
            label: 'Bron zakladi: mavjud',
            amount: _depositAvailable,
            bold: true,
            tone: StatusTone.success,
          ),
          Text(
            '${b == null ? 'Bron' : '${b.contactName ?? 'Bron'} · ${dm(b.startsAt)} ${hm(b.startsAt)}'}. '
            "Sotuv cheki to'liq summaga chiqadi, zaklad undagi oldindan to'langan qism bo'ladi.",
            style: RzType.footnote.copyWith(color: c.fgMuted),
          ),
          const SizedBox(height: 12),
          MoneyField(
            fieldKey: const ValueKey<String>('prepay-amount'),
            controller: _prepay,
            label: 'Zakladdan ayiriladi',
            onChanged: (_) => setState(() => _formError = null),
          ),
        ],
        if (_formError != null) ...<Widget>[
          const SizedBox(height: 12),
          Text(_formError!, style: RzType.body.copyWith(color: c.dangerSoftFg)),
        ],
      ],
    );
  }

  Widget _accountForm(RzColors c) {
    final Widget form = _corporateMode
        ? CorporateTenderForm(
            controller: _corporate,
            formError: _formError,
            onLookup: () {
              setState(() => _formError = null);
              unawaited(_corporate.lookup(_scope.data, _remaining));
            },
          )
        : _customerAccountForm(c);
    if (!(_hasCorporate && _hasCustomerAccounts)) return form;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        ChoiceRow<bool>(
          key: const ValueKey<String>('account-mode'),
          options: const <bool, String>{
            false: 'Mijoz nasiyasi',
            true: 'Korxona',
          },
          selected: _corporateMode,
          onSelected: (bool v) => setState(() {
            _corporateMode = v;
            _formError = null;
            if (!v && _accounts == null) unawaited(_searchAccounts());
          }),
        ),
        const SizedBox(height: 12),
        form,
      ],
    );
  }

  Widget _customerAccountForm(RzColors c) {
    final PosSession session = _scope.session;
    final PosCustomerAccount? selected = _account;
    // Without the permission the account is opened with a manager's PIN
    final bool canCreate =
        session.can(PosPermissions.customerAccountsManage) ||
        session.needsApproval(PosPermissions.customerAccountsManage);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        if (!session.can(PosPermissions.customerAccountsManage))
          const Padding(
            padding: EdgeInsets.only(bottom: 12),
            child: NoticeBanner(
              message: "Nasiyaga yopish menejer tasdig'i bilan: to'lashda menejer PIN teradi.",
              tone: StatusTone.info,
              icon: Icons.verified_user_outlined,
            ),
          ),
        Row(
          children: <Widget>[
            Expanded(
              child: TextField(
                key: const ValueKey<String>('account-search'),
                controller: _accountQuery,
                decoration: const InputDecoration(
                  labelText: 'Telefon yoki ism',
                  prefixIcon: Icon(Icons.search_rounded),
                ),
                onSubmitted: (_) => unawaited(_searchAccounts()),
              ),
            ),
            const SizedBox(width: 8),
            RzButton(
              label: 'Qidirish',
              variant: RzButtonVariant.secondary,
              loading: _searching,
              onPressed: () => unawaited(_searchAccounts()),
            ),
          ],
        ),
        const SizedBox(height: 8),
        if (_accounts != null && _accounts!.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 8),
            child: Text(
              'Hisob topilmadi.',
              style: RzType.body.copyWith(color: c.fgMuted),
            ),
          ),
        for (final PosCustomerAccount a
            in (_accounts ?? const <PosCustomerAccount>[]).take(6))
          ListTile(
            contentPadding: EdgeInsets.zero,
            selected: selected?.uuid == a.uuid,
            leading: Icon(
              selected?.uuid == a.uuid
                  ? Icons.radio_button_checked_rounded
                  : Icons.radio_button_off_rounded,
            ),
            onTap: () => setState(() {
              _account = a;
              _formError = null;
              _accountAmount.text = moneyText(_accountDefault());
            }),
            title: Text(a.name),
            subtitle: Text(
              <String>[
                ?a.phone,
                'qarz ${a.balance.formatAmount()}',
                a.creditLimit == null
                    ? 'limit yo\'q'
                    : 'yana ${a.availableCredit?.formatAmount() ?? '0'} mumkin',
                if (a.isBlocked) "nasiya to'xtatilgan",
              ].join(' · '),
            ),
          ),
        if (canCreate)
          Align(
            alignment: Alignment.centerLeft,
            // P4-21: opening a new account is the plan's customer_accounts; paying the bill to an account that
            // exists goes on whatever the plan
            child: PlanTextButton(
              feature: PosFeature.customerAccounts,
              icon: Icons.person_add_alt_1_rounded,
              label: 'Yangi hisob ochish',
              onPressed: _createAccount,
            ),
          ),
        if (selected != null) ...<Widget>[
          const SizedBox(height: 8),
          MoneyField(
            fieldKey: const ValueKey<String>('account-amount'),
            controller: _accountAmount,
            label: 'Nasiyaga yoziladi',
            helperText: selected.creditLimit == null
                ? 'Limitsiz hisob'
                : 'Limit ${selected.creditLimit!.format()}, yana ${selected.availableCredit?.format() ?? '0'} mumkin',
            onChanged: (_) => setState(() => _formError = null),
          ),
        ],
        if (_formError != null) ...<Widget>[
          const SizedBox(height: 12),
          Text(_formError!, style: RzType.body.copyWith(color: c.dangerSoftFg)),
        ],
      ],
    );
  }
}
