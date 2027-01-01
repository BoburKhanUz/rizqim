import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

/// Chegirma oynasi natijasi: tur, API qiymati (`"10"`, `"50000"`) va sabab.
class DiscountInput {
  const DiscountInput({
    required this.kind,
    required this.value,
    required this.reason,
  });

  final PosDiscountKind kind;
  final String value;
  final String reason;
}

/// Yuzdan birlar → API satri: 1000 → `"10.00"`, 1250 → `"12.50"`.
String hundredthsText(int h) =>
    '${h ~/ 100}.${(h % 100).toString().padLeft(2, '0')}';

/// Tez sabablar (egasi qarori, 24.10.2026).
const List<String> discountReasons = <String>[
  'Doimiy mijoz',
  'Biznes egasi ruxsati',
  'Kechikish uchun uzr',
];

/// Tez foizlar.
const List<int> discountQuickPercents = <int>[5, 10, 15];

/// Kassirning chegirma chegarasi haqida bitta jumla: `orders.discount` egasi — "istalgan", aks holda filial
/// sozlamasi (`cashier_discount_max_percent`); sozlanmagan — har chegirma menejer PIN bilan.
String discountLimitText({
  required bool unlimited,
  required int limitHundredths,
}) {
  if (unlimited) return "Siz istalgan chegirmani o'zingiz bera olasiz.";
  if (limitHundredths <= 0) {
    return "Chegirma menejer PIN'i bilan beriladi.";
  }
  return "Siz ${formatPercent(hundredthsText(limitHundredths))}% gacha o'zingiz bera olasiz. Ko'prog'i — menejer PIN'i bilan.";
}

/// Buyurtmaga chegirma (P3-37): foiz yoki so'm, tez tugmalar (5%, 10%, 15%), o'z qiymati, majburiy sabab (tez sabablar
/// yoki matn) va kassirning chegarasi. Chegaradan ko'pi — server menejer tasdig'ini so'raydi (oynadan keyin
/// `withApproval`). Yopilsa — `null`.
Future<DiscountInput?> showDiscountDialog(
  BuildContext context, {
  required PosOrder order,
  required bool unlimited,
  required int limitHundredths,
  PosOffline? offline,
}) => showDialog<DiscountInput>(
  context: context,
  builder: (BuildContext context) => DiscountDialog(
    order: order,
    unlimited: unlimited,
    limitHundredths: limitHundredths,
    offline: offline,
  ),
);

class DiscountDialog extends StatefulWidget {
  const DiscountDialog({
    super.key,
    required this.order,
    required this.unlimited,
    required this.limitHundredths,
    this.offline,
  });

  final PosOrder order;

  /// M5 S2: kassa internetsiz va server `order.discount` ni qabul qiladi — chegirma navbatga yoziladi: menejer PIN'i
  /// yo'q, qiymat kassadagi nusxa qoidasi ([PosOffline.discountRefusal]) bilan tekshiriladi. `null` — onlayn.
  final PosOffline? offline;

  /// Xodimda `orders.discount` bor: chegara yo'q.
  final bool unlimited;

  /// Kassir o'zi beradigan eng katta foiz (yuzdan birlarda; 0 — har chegirma tasdiq bilan).
  final int limitHundredths;

  @override
  State<DiscountDialog> createState() => _DiscountDialogState();
}

class _DiscountDialogState extends State<DiscountDialog> {
  late PosDiscountKind _kind;
  final TextEditingController _value = TextEditingController();
  final TextEditingController _reason = TextEditingController();

  @override
  void initState() {
    super.initState();
    final PosOrder o = widget.order;
    _kind = o.discountKind ?? PosDiscountKind.percent;
    final String? v = o.discountValue;
    if (v != null) _value.text = _plain(v);
    _reason.text = o.discountReason ?? '';
    _value.addListener(_changed);
    _reason.addListener(_changed);
  }

  void _changed() => setState(() {});

  @override
  void dispose() {
    _value.dispose();
    _reason.dispose();
    super.dispose();
  }

  /// `"10.00"` → `"10"`, `"50000.00"` → `"50000"`.
  static String _plain(String raw) {
    try {
      return formatPercent(raw);
    } on FormatException {
      return raw;
    }
  }

  /// Taomlar jami (chegirma shundan olinadi).
  PosMoney get _items {
    final PosMoney s = widget.order.charges.itemsSubtotal;
    return s.isZero ? widget.order.subtotal : s;
  }

  /// Kiritilgan qiymat yuzdan birlarda (foiz) yoki tiyinda (summa); noto'g'ri — `null`.
  int? get _entered {
    final String text = _value.text
        .trim()
        .replaceAll(' ', '')
        .replaceAll(',', '.');
    if (text.isEmpty) return null;
    try {
      return percentHundredths(text);
    } on FormatException {
      return null;
    }
  }

  /// Taxminiy chegirma summasi (server aniq hisoblaydi).
  PosMoney? get _estimate {
    final int? v = _entered;
    if (v == null) return null;
    return _kind == PosDiscountKind.percent
        ? _items.percent(hundredthsText(v)).roundToSom()
        : PosMoney(v);
  }

  String? get _valueError {
    final int? v = _entered;
    if (_value.text.trim().isEmpty) return null;
    if (v == null || v <= 0) return "Qiymatni to'g'ri kiriting.";
    if (_kind == PosDiscountKind.percent && v > 10000) {
      return '100% dan oshmaydi.';
    }
    if (_kind == PosDiscountKind.amount && v > _items.tiyin) {
      return 'Taomlar summasidan (${_items.format()}) oshmaydi.';
    }
    return null;
  }

  /// Kiritilgan chegirma kassir chegarasidan ko'p (menejer PIN'i kerak bo'ladi).
  bool get _aboveLimit {
    if (widget.unlimited) return false;
    final int? v = _entered;
    if (v == null) return false;
    final int limit = widget.limitHundredths;
    if (limit <= 0) return true;
    return _kind == PosDiscountKind.percent
        ? v > limit
        : v * 10000 > limit * _items.tiyin;
  }

  /// Internetsiz: shu qiymatni berib bo'lmasa — sababi (o'zbekcha), aks holda `null`. Sabab yozilmaguncha faqat
  /// qiymatga bog'liq sabablar ko'rsatiladi (sabab matni tugmani baribir to'sadi).
  String? get _offlineRefusal {
    final PosOffline? off = widget.offline;
    final int? v = _entered;
    if (off == null || v == null || v <= 0 || _valueError != null) return null;
    final String value = v % 100 == 0 ? '${v ~/ 100}' : hundredthsText(v);
    final String reason = _reason.text.trim();
    final String? refusal = off.discountRefusal(
      widget.order.uuid,
      kind: _kind,
      value: value,
      reason: reason.isEmpty ? discountOfflineProbeReason : reason,
    );
    return refusal;
  }

  /// Internetsiz: chegara haqida jumla. Egasining qarori (20.11.2026): internetsiz hamma — menejer ham — ko'pi bilan
  /// filialning kassir chegarasigacha beradi; chegara belgilanmagan — internetsiz chegirma yo'q.
  String get _offlineLimitText {
    final String? limit = widget.offline!.discountLimitPercent;
    return limit == null ? discountOfflineNoLimit : discountOfflineLimit(limit);
  }

  bool get _valid =>
      _entered != null &&
      _offlineRefusal == null &&
      _entered! > 0 &&
      _valueError == null &&
      _reason.text.trim().isNotEmpty;

  void _setKind(PosDiscountKind k) {
    if (k == _kind) return;
    setState(() {
      _kind = k;
      _value.clear();
    });
  }

  void _submit() {
    if (!_valid) return;
    final int v = _entered!;
    final String value = v % 100 == 0 ? '${v ~/ 100}' : hundredthsText(v);
    Navigator.of(context).pop(
      DiscountInput(kind: _kind, value: value, reason: _reason.text.trim()),
    );
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final String reason = _reason.text.trim();
    final PosMoney? estimate = _estimate;
    final String? error = _valueError;
    final String? offlineRefusal = _offlineRefusal;
    return AlertDialog(
      title: const Text('Chegirma'),
      content: SizedBox(
        width: 480,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              if (widget.offline != null) ...<Widget>[
                Text(
                  discountOfflineNote,
                  key: const ValueKey<String>('discount-offline-note'),
                  style: RzType.body.copyWith(color: c.warningSoftFg),
                ),
                const SizedBox(height: 4),
              ],
              Text(
                widget.offline != null
                    ? _offlineLimitText
                    : discountLimitText(
                        unlimited: widget.unlimited,
                        limitHundredths: widget.limitHundredths,
                      ),
                key: const ValueKey<String>('discount-limit'),
                style: RzType.body.copyWith(color: c.fgMuted),
              ),
              const SizedBox(height: 12),
              SegmentedButton<PosDiscountKind>(
                showSelectedIcon: false,
                segments: const <ButtonSegment<PosDiscountKind>>[
                  ButtonSegment<PosDiscountKind>(
                    value: PosDiscountKind.percent,
                    label: Text('Foiz (%)'),
                    icon: Icon(Icons.percent_rounded),
                  ),
                  ButtonSegment<PosDiscountKind>(
                    value: PosDiscountKind.amount,
                    label: Text("Summa (so'm)"),
                    icon: Icon(Icons.payments_outlined),
                  ),
                ],
                selected: <PosDiscountKind>{_kind},
                onSelectionChanged: (Set<PosDiscountKind> s) =>
                    _setKind(s.first),
              ),
              const SizedBox(height: 12),
              if (_kind == PosDiscountKind.percent) ...<Widget>[
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: <Widget>[
                    for (final int p in discountQuickPercents)
                      ChoiceChip(
                        key: ValueKey<String>('discount-quick-$p'),
                        label: Text('$p%'),
                        labelStyle: RzType.headline,
                        selected: _entered == p * 100,
                        materialTapTargetSize: MaterialTapTargetSize.padded,
                        onSelected: (_) => _value.text = '$p',
                      ),
                  ],
                ),
                const SizedBox(height: 12),
              ],
              TextField(
                key: const ValueKey<String>('discount-value'),
                controller: _value,
                keyboardType: const TextInputType.numberWithOptions(
                  decimal: true,
                ),
                inputFormatters: <TextInputFormatter>[
                  FilteringTextInputFormatter.allow(RegExp(r'[0-9., ]')),
                ],
                decoration: InputDecoration(
                  labelText: _kind == PosDiscountKind.percent
                      ? 'Boshqa foiz'
                      : "Summa (so'm)",
                  suffixText: _kind == PosDiscountKind.percent ? '%' : "so'm",
                  errorText: error,
                  border: const OutlineInputBorder(),
                ),
              ),
              if (estimate != null && error == null) ...<Widget>[
                const SizedBox(height: 8),
                Text(
                  'Chegirma: ${estimate.format()} (taomlar ${_items.format()} dan)',
                  style: RzType.body.copyWith(color: c.fg),
                ),
              ],
              if (offlineRefusal != null && error == null) ...<Widget>[
                const SizedBox(height: 8),
                Semantics(
                  liveRegion: true,
                  child: Text(
                    offlineRefusal,
                    key: const ValueKey<String>('discount-offline-refusal'),
                    style: RzType.body.copyWith(color: c.dangerSoftFg),
                  ),
                ),
              ],
              if (widget.offline == null &&
                  _aboveLimit &&
                  error == null) ...<Widget>[
                const SizedBox(height: 8),
                Semantics(
                  liveRegion: true,
                  child: Text(
                    "Bu chegaradan ko'p: menejer PIN'i so'raladi.",
                    key: const ValueKey<String>('discount-above-limit'),
                    style: RzType.body.copyWith(color: c.warningSoftFg),
                  ),
                ),
              ],
              const SizedBox(height: 16),
              Text('Sabab', style: RzType.headline.copyWith(color: c.fg)),
              const SizedBox(height: 8),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: <Widget>[
                  for (final String r in discountReasons)
                    ChoiceChip(
                      label: Text(r),
                      selected: reason == r,
                      materialTapTargetSize: MaterialTapTargetSize.padded,
                      onSelected: (_) => _reason.text = r,
                    ),
                ],
              ),
              const SizedBox(height: 12),
              TextField(
                key: const ValueKey<String>('discount-reason'),
                controller: _reason,
                maxLength: 200,
                decoration: const InputDecoration(
                  labelText: 'Boshqa sabab',
                  border: OutlineInputBorder(),
                ),
              ),
            ],
          ),
        ),
      ),
      actions: <Widget>[
        RzButton(
          label: 'Bekor qilish',
          variant: RzButtonVariant.ghost,
          onPressed: () => Navigator.of(context).pop(),
        ),
        RzButton(
          key: const ValueKey<String>('discount-submit'),
          label: 'Chegirma berish',
          icon: Icons.check_rounded,
          onPressed: _valid ? _submit : null,
        ),
      ],
    );
  }
}

/// P6-43: buyurtmadagi promo-kod (`discount_reason: promo:<KOD>`), yo'q — `null`.
String? promoCodeOf(PosOrder? order) {
  final String? r = order?.discountReason;
  if (r == null || !r.startsWith('promo:')) return null;
  final String code = r.substring(6).trim();
  return code.isEmpty ? null : code;
}

/// Chegirma qatorining yorlig'i: "Chegirma 10%", "Chegirma" yoki (P6-43) "Promo-kod BAHOR10".
String discountLabel(PosOrder? order) {
  final String? promo = promoCodeOf(order);
  if (promo != null) return 'Promo-kod $promo';
  final String? p = order?.discountPercent;
  if (p == null) return 'Chegirma';
  try {
    return 'Chegirma ${formatPercent(p)}%';
  } on FormatException {
    return 'Chegirma';
  }
}

/// Kassirning chegirma qoidasi (P3-37) joriy xodim va filial sozlamasidan.
class DiscountRules {
  const DiscountRules({
    required this.allowed,
    required this.unlimited,
    required this.limitHundredths,
  });

  /// Boshqa amallar kabi: ruxsat bor yoki menejer tasdig'i bilan bo'ladi.
  factory DiscountRules.of(PosSession session) => DiscountRules(
    allowed:
        session.can(PosPermissions.ordersDiscount) ||
        session.needsApproval(PosPermissions.ordersDiscount),
    unlimited: session.can(PosPermissions.ordersDiscount),
    // The own limit is the cashier's (pos.take_payment); anyone else asks a manager
    limitHundredths: session.can(PosPermissions.takePayment)
        ? session.bootstrap?.branch.settings.cashierDiscountMaxHundredths ?? 0
        : 0,
  );

  final bool allowed;
  final bool unlimited;
  final int limitHundredths;
}

/// Internetsiz rejimda chegirma tugmasining izohi.
const String discountOfflineReason = 'Chegirma uchun internet kerak.';

/// M5 S2: internetsiz chegirma oynasidagi izoh.
const String discountOfflineNote =
    'Internetsiz chegirma: aloqa tiklangach serverda tekshiriladi.';

/// M5 S2: internetsiz chegirma chegarasi ([percent] — filialning kassir chegarasi, masalan `10`), hammaga bir xil.
String discountOfflineLimit(String percent) =>
    "Internetsiz chegirma: filial chegarasi $percent% gacha. Kattarog'i internet qaytgach beriladi.";

/// M5 S2: filialda kassir chegarasi belgilanmagan — internetsiz chegirma berilmaydi.
const String discountOfflineNoLimit =
    'Filialda chegirma chegarasi belgilanmagan: internetsiz chegirma berilmaydi.';

/// Sabab hali yozilmaganda qiymatni tekshirish uchun vaqtinchalik matn (faqat qiymatga bog'liq rad sabablari chiqadi).
const String discountOfflineProbeReason = '-';

/// M5 S2: internetsiz chegirma imkoni. `null` — onlayn (oddiy yo'l). Aks holda ([limited]): server `order.discount` ni
/// qabul qilsa va [PosOffline.discountBlock] bo'sh bo'lsa — oynaga beriladigan [PosOffline] ([allowed] `true`); bo'lmasa
/// tugma o'chiq: [reason] — tugma izohi (server eski bo'lsa — [discountOfflineReason]).
({PosOffline? offline, bool allowed, String? reason}) discountOfflineMode({
  required bool limited,
  required PosOffline? offline,
  required String orderUuid,
}) {
  if (!limited) return (offline: null, allowed: true, reason: null);
  if (offline == null || !offline.discountEnabled) {
    return (offline: null, allowed: false, reason: discountOfflineReason);
  }
  final String? block = offline.discountBlock(orderUuid);
  return block == null
      ? (offline: offline, allowed: true, reason: null)
      : (offline: null, allowed: false, reason: block);
}

/// P6-43: promo-kod oynasi (kod; bo'sh bo'lmasa qaytadi). Kod do'konning o'zi bergan chegirma vaucheri: kassir chegirma
/// limiti ishlamaydi, bitta buyurtmaga bitta kod.
Future<String?> showPromoDialog(BuildContext context) => showDialog<String>(
  context: context,
  builder: (BuildContext context) => const _PromoDialog(),
);

class _PromoDialog extends StatefulWidget {
  const _PromoDialog();

  @override
  State<_PromoDialog> createState() => _PromoDialogState();
}

class _PromoDialogState extends State<_PromoDialog> {
  final TextEditingController _code = TextEditingController();

  @override
  void dispose() {
    _code.dispose();
    super.dispose();
  }

  void _submit() {
    final String code = _code.text.trim();
    if (code.isEmpty) return;
    Navigator.pop(context, code);
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
    title: const Text('Promo-kod'),
    content: SizedBox(
      width: 380,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          TextField(
            key: const ValueKey<String>('promo-code'),
            controller: _code,
            autofocus: true,
            textCapitalization: TextCapitalization.characters,
            decoration: const InputDecoration(
              labelText: 'Kod',
              hintText: 'BAHOR10',
              prefixIcon: Icon(Icons.confirmation_number_outlined),
            ),
            onChanged: (_) => setState(() {}),
            onSubmitted: (_) => _submit(),
          ),
          const SizedBox(height: 8),
          Text(
            "Chegirma buyurtmaga qo'shiladi va chekda ko'rinadi. Bitta buyurtmaga bitta kod.",
            style: RzType.footnote.copyWith(color: context.rz.fgMuted),
          ),
        ],
      ),
    ),
    actions: <Widget>[
      RzButton(
        label: 'Bekor qilish',
        variant: RzButtonVariant.ghost,
        onPressed: () => Navigator.pop(context),
      ),
      RzButton(
        key: const ValueKey<String>('promo-submit'),
        label: "Qo'llash",
        icon: Icons.check_rounded,
        onPressed: _code.text.trim().isEmpty ? null : _submit,
      ),
    ],
  );
}
