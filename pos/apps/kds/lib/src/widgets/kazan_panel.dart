import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart' show newIdempotencyKey;
import 'package:rizqim_api/rizqim_api.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import 'kds_type.dart';
import 'line_marks.dart';

/// Qozon paneli (`batches.manage`): filialning ochiq qozonlari va qolgan porsiyalar; qayta sanash, "Tugadi" va yangi qozon
/// ochish (docs/MENU.md §4). Bitta qozon — bitta pishirish: bir taomning bir nechta qozoni ochiq bo'lishi mumkin. Qoldiq buyurtmalar bilan o'zgaradi: panel `menu.availability_changed` hodisasida
/// va har [pollEvery] da yangilanadi.
class KazanPanel extends StatefulWidget {
  const KazanPanel({
    super.key,
    required this.service,
    this.branchId,
    this.events,
    this.pollEvery = const Duration(seconds: 15),
  });

  final KitchenSetupService service;
  final int? branchId;

  /// Filial kanali hodisalari (`menu.availability_changed` da yangilanadi).
  final Stream<RealtimeEvent>? events;
  final Duration pollEvery;

  @override
  State<KazanPanel> createState() => _KazanPanelState();
}

class _KazanPanelState extends State<KazanPanel> {
  KitchenBatches _data = const KitchenBatches();
  bool _loaded = false;
  ApiException? _error;
  final Set<int> _busy = <int>{};
  bool _opening = false;
  Timer? _poll;
  Timer? _debounce;
  StreamSubscription<RealtimeEvent>? _sub;
  bool _disposed = false;

  @override
  void initState() {
    super.initState();
    unawaited(_load());
    _poll = Timer.periodic(widget.pollEvery, (_) => unawaited(_load()));
    _sub = widget.events?.listen((RealtimeEvent e) {
      if (e.event != 'menu.availability_changed') return;
      _debounce?.cancel();
      _debounce = Timer(
        const Duration(milliseconds: 300),
        () => unawaited(_load()),
      );
    });
  }

  @override
  void dispose() {
    _disposed = true;
    _poll?.cancel();
    _debounce?.cancel();
    unawaited(_sub?.cancel());
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final KitchenBatches data = await widget.service.batches(
        branchId: widget.branchId,
        includeClosed: true,
      );
      if (_disposed) return;
      setState(() {
        _data = data;
        _loaded = true;
        _error = null;
      });
    } on ApiException catch (e) {
      if (_disposed) return;
      setState(() {
        _loaded = true;
        _error = e;
      });
    }
  }

  /// Amalni bajaradi; xatoda xabar ko'rsatadi. Keyin ro'yxat yangilanadi.
  Future<void> _run(int? id, Future<Object?> Function() action) async {
    setState(() {
      if (id != null) {
        _busy.add(id);
      } else {
        _opening = true;
      }
    });
    try {
      await action();
    } on ApiException catch (e) {
      if (mounted) {
        _toast(e.errors['batch']?.firstOrNull ?? e.message, error: true);
      }
    } finally {
      if (!_disposed) {
        setState(() {
          if (id != null) {
            _busy.remove(id);
          } else {
            _opening = false;
          }
        });
        unawaited(_load());
      }
    }
  }

  void _toast(String message, {bool error = false}) {
    final RzColors c = context.rz;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          backgroundColor: error ? c.danger : null,
          content: Text(
            message,
            style: RzType.headline.copyWith(color: error ? c.onDanger : null),
          ),
        ),
      );
  }

  Future<void> _recount(KitchenBatch b) async {
    final num? left = await showDialog<num>(
      context: context,
      builder: (BuildContext context) => _NumberDialog(
        title: '${b.title}: qoldiqni sanash',
        label: 'Hozir qolgan miqdor (${_unitLabel(b.unit)})',
        confirm: 'Saqlash',
        initial: b.quantityLeft,
      ),
    );
    if (left == null) return;
    await _run(
      b.id,
      () => widget.service.setLeft(b.id, left, reason: 'Oshxonada sanaldi'),
    );
  }

  Future<void> _finish(KitchenBatch b) async {
    final bool? yes = await showDialog<bool>(
      context: context,
      builder: (BuildContext context) => AlertDialog(
        title: const Text("Qozon bo'shadimi?"),
        content: Text(
          _data.hasOtherPot(b)
              ? '"${b.title}" keyingi qozondan sotiladi.'
              : '"${b.title}" sotuvdan olinadi.',
        ),
        actions: <Widget>[
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Bekor'),
          ),
          FilledButton(
            key: const ValueKey<String>('kazan-close-confirm'),
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Tugadi'),
          ),
        ],
      ),
    );
    if (yes != true) return;
    await _run(b.id, () => widget.service.finishBatch(b.id));
  }

  /// Adashib bosilgan "Tugadi": o'sha qozon o'z soni bilan qaytadi. Eski serverda bu yo'l yo'q — unda yangi qozon, soni so'raladi.
  Future<void> _reopen(KitchenBatch b) async {
    bool older = false;
    await _run(b.id, () async {
      try {
        await widget.service.reopenBatch(b.id);
      } on ApiException catch (e) {
        if (e.statusCode != 404 && e.statusCode != 405) rethrow;
        older = true;
      }
      return null;
    });
    if (older && mounted) await _open(like: b);
  }

  /// Javobi kelmagan qozon: 5 daqiqa ichida aynan shuni yana ochish o'sha kalit bilan ketadi (server ikkinchisini ochmaydi).
  ({String form, String key, DateTime at})? _unanswered;

  Future<void> _sendNew(_NewBatch pot) async {
    final String form =
        '${pot.productId}|${pot.variantId}|${pot.quantity}|${pot.label}';
    final ({String form, String key, DateTime at})? last = _unanswered;
    final DateTime now = DateTime.now();
    final String key =
        last != null &&
            last.form == form &&
            now.difference(last.at) < const Duration(minutes: 5)
        ? last.key
        : newIdempotencyKey();
    _unanswered = (form: form, key: key, at: now);
    try {
      await widget.service.openBatch(
        branchId: widget.branchId,
        productId: pot.productId,
        productVariantId: pot.variantId,
        quantity: pot.quantity,
        label: pot.label,
        idempotencyKey: key,
      );
      _unanswered = null;
    } on ApiException catch (e) {
      final int? status = e.statusCode;
      // 409: shu kalitli birinchi so'rov hali bajarilmoqda
      if (status != null && status < 500 && status != 409 && status != 429) {
        _unanswered = null;
      }
      rethrow;
    }
  }

  /// Yangi qozon: ro'yxatdan taom tanlash (eski serverda yopilgan qozondan ham).
  Future<void> _open({KitchenBatch? like}) async {
    List<BatchProduct> products = const <BatchProduct>[];
    if (like == null) {
      if (_opening) return;
      setState(() => _opening = true);
      try {
        products = await widget.service.batchProducts(
          branchId: widget.branchId,
        );
      } on ApiException catch (e) {
        if (mounted) _toast(e.message, error: true);
        return;
      } finally {
        if (!_disposed) setState(() => _opening = false);
      }
      if (!mounted) return;
    }
    final _NewBatch? result = await showDialog<_NewBatch>(
      context: context,
      builder: (BuildContext context) =>
          _OpenBatchDialog(like: like, products: products, data: _data),
    );
    if (result == null) return;
    await _run(null, () => _sendNew(result));
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    if (!_loaded) return const Center(child: CircularProgressIndicator());
    // Bir taomning ochiq qozonlari birga (server eskisini birinchi beradi)
    final Map<String, List<KitchenBatch>> open = <String, List<KitchenBatch>>{};
    for (final KitchenBatch b in _data.batches) {
      if (b.isOpen) (open[b.productKey] ??= <KitchenBatch>[]).add(b);
    }
    final List<KitchenBatch> closed = _data.batches
        .where((KitchenBatch b) => !b.isOpen)
        .take(8)
        .toList();
    return ListView(
      padding: const EdgeInsets.all(12),
      children: <Widget>[
        Row(
          children: <Widget>[
            Expanded(
              child: Text(
                "Qozon qoldig'i",
                style: RzType.title.copyWith(color: c.fg),
              ),
            ),
            IconButton(
              tooltip: 'Yangilash',
              icon: const Icon(Icons.refresh_rounded),
              onPressed: () => unawaited(_load()),
            ),
            const SizedBox(width: 8),
            RzButton(
              key: const ValueKey<String>('kazan-open'),
              label: 'Yangi qozon',
              icon: Icons.add_rounded,
              size: RzButtonSize.lg,
              loading: _opening,
              onPressed: () => unawaited(_open()),
            ),
          ],
        ),
        if (_error != null) ...<Widget>[
          const SizedBox(height: 8),
          InlineError(
            message: _error!.isNetworkError
                ? "Server bilan aloqa yo'q. Qoldiq eskirgan bo'lishi mumkin."
                : _error!.message,
            onRetry: () => unawaited(_load()),
          ),
        ],
        const SizedBox(height: 12),
        if (open.isEmpty)
          const EmptyState(
            icon: Icons.rice_bowl_outlined,
            title: "Ochiq qozon yo'q",
            message: "Qozon bo'yicha sotiladigan taomlar qozon ochilmaguncha menyuda \"tugadi\" turadi. \"Yangi qozon\" tugmasi bilan oching.",
          )
        else
          LayoutBuilder(
            builder: (BuildContext context, BoxConstraints box) {
              // Tor ekranda (telefon) karta butun kenglikni oladi
              final double width = box.maxWidth < 400 ? box.maxWidth : 400;
              return Wrap(
                spacing: 12,
                runSpacing: 12,
                children: <Widget>[
                  for (final List<KitchenBatch> pots in open.values)
                    _BatchCard(
                      width: width,
                      pots: pots,
                      busy: _busy,
                      onRecount: (KitchenBatch b) => unawaited(_recount(b)),
                      onFinish: (KitchenBatch b) => unawaited(_finish(b)),
                    ),
                ],
              );
            },
          ),
        if (closed.isNotEmpty) ...<Widget>[
          const SizedBox(height: 24),
          Text(
            'Yaqinda yopilgan',
            style: RzType.headline.copyWith(color: c.fgMuted),
          ),
          const SizedBox(height: 8),
          for (final KitchenBatch b in closed)
            _ClosedRow(
              batch: b,
              busy: _busy.contains(b.id),
              onReopen: () => unawaited(_reopen(b)),
            ),
        ],
      ],
    );
  }
}

String _unitLabel(String? unit) => switch (unit) {
  'kg' => 'kg',
  'l' => 'l',
  _ => 'porsiya',
};

String _qty(num? v) => v == null ? '—' : formatCount(v);

num _sum(Iterable<num?> values) {
  final num total = values.fold<num>(0, (num a, num? b) => a + (b ?? 0));
  return (total * 1000).round() / 1000;
}

/// Bitta taom: bitta ochiq qozon yoki bir nechtasi — jami katta, har qozonning o'z soni va tugmalari pastda.
class _BatchCard extends StatelessWidget {
  const _BatchCard({
    required this.width,
    required this.pots,
    required this.busy,
    required this.onRecount,
    required this.onFinish,
  });

  final double width;
  final List<KitchenBatch> pots;
  final Set<int> busy;
  final ValueChanged<KitchenBatch> onRecount;
  final ValueChanged<KitchenBatch> onFinish;

  Widget _buttons(KitchenBatch pot) => Wrap(
    spacing: 8,
    runSpacing: 8,
    children: <Widget>[
      RzButton(
        key: ValueKey<String>('kazan-recount-${pot.id}'),
        label: 'Sanash',
        icon: Icons.calculate_outlined,
        variant: RzButtonVariant.secondary,
        loading: busy.contains(pot.id),
        onPressed: () => onRecount(pot),
      ),
      RzButton(
        key: ValueKey<String>('kazan-close-${pot.id}'),
        label: 'Tugadi',
        icon: Icons.lock_outline_rounded,
        variant: RzButtonVariant.ghost,
        onPressed: busy.contains(pot.id) ? null : () => onFinish(pot),
      ),
    ],
  );

  /// Taxmin sotildi, lekin qozonda osh qolgan bo'lishi mumkin: "Tugadi" bosilguncha xodimlar sotaveradi.
  Widget _guessSold(RzColors c) => Padding(
    padding: const EdgeInsets.only(top: 6),
    child: Text(
      "Taxmindagi son sotildi. Qozon bo'shasa, Tugadi ni bosing",
      style: KdsType.meta.copyWith(color: c.fg),
    ),
  );

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final KitchenBatch batch = pots.first;
    final bool several = pots.length > 1;
    final num left = _sum(pots.map((KitchenBatch b) => b.quantityLeft));
    final num produced = _sum(pots.map((KitchenBatch b) => b.quantityProduced));
    final double? fraction = produced <= 0
        ? null
        : (left / produced).clamp(0, 1).toDouble();
    final bool guessSold = left <= 0;
    final bool low = !guessSold && fraction != null && fraction <= 0.2;
    final Color tone = guessSold
        ? c.danger
        : low
        ? c.warning
        : c.success;
    final String unit = _unitLabel(batch.unit);
    return Semantics(
      container: true,
      label: '${batch.title}, qolgan ${_qty(left)} $unit',
      child: SizedBox(
        width: width,
        child: Material(
          color: c.surface,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(RzRadius.card),
            side: BorderSide(
              color: guessSold || low ? tone : c.line,
              width: guessSold || low ? 3 : 1,
            ),
          ),
          child: Padding(
            padding: const EdgeInsets.all(14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: <Widget>[
                Row(
                  children: <Widget>[
                    Expanded(
                      child: Text(
                        batch.title,
                        style: KdsType.line.copyWith(color: c.fg),
                      ),
                    ),
                    if (low)
                      Icon(Icons.warning_amber_rounded, color: c.warning),
                  ],
                ),
                if (!several && (batch.label ?? '').isNotEmpty)
                  Text(
                    batch.label!,
                    style: KdsType.meta.copyWith(color: c.fgMuted),
                  ),
                const SizedBox(height: 8),
                FittedBox(
                  fit: BoxFit.scaleDown,
                  alignment: Alignment.centerLeft,
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.baseline,
                    textBaseline: TextBaseline.alphabetic,
                    children: <Widget>[
                      Text(
                        _qty(left),
                        style: const TextStyle(
                          fontSize: 48,
                          height: 1.1,
                          fontWeight: FontWeight.w800,
                          fontFeatures: <FontFeature>[
                            FontFeature.tabularFigures(),
                          ],
                        ).copyWith(color: tone),
                      ),
                      const SizedBox(width: 8),
                      Text(
                        '/ ${_qty(produced)} $unit',
                        style: KdsType.line.copyWith(color: c.fgMuted),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 6),
                ClipRRect(
                  borderRadius: BorderRadius.circular(6),
                  child: LinearProgressIndicator(
                    value: fraction ?? 0,
                    minHeight: 12,
                    color: tone,
                    backgroundColor: Color.alphaBlend(c.surface2, c.surface),
                  ),
                ),
                if (several)
                  for (final KitchenBatch pot in pots) ...<Widget>[
                    const SizedBox(height: 12),
                    Divider(height: 1, color: c.line),
                    const SizedBox(height: 10),
                    Text(
                      '${_qty(pot.quantityLeft)} / ${_qty(pot.quantityProduced)} $unit',
                      style: KdsType.meta.copyWith(
                        color: c.fg,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    Text(
                      <String>[
                        if ((pot.label ?? '').isNotEmpty) pot.label!,
                        if (pot.startedAt != null)
                          'Ochilgan: ${storeHm(pot.startedAt)}',
                      ].join(' · '),
                      style: RzType.footnote.copyWith(color: c.fgMuted),
                    ),
                    if (pot.isGuessSold) _guessSold(c),
                    const SizedBox(height: 8),
                    _buttons(pot),
                  ]
                else ...<Widget>[
                  if (batch.startedAt != null) ...<Widget>[
                    const SizedBox(height: 6),
                    Text(
                      'Ochilgan: ${storeHm(batch.startedAt)}',
                      style: RzType.footnote.copyWith(color: c.fgMuted),
                    ),
                  ],
                  if (batch.isGuessSold) _guessSold(c),
                  const SizedBox(height: 12),
                  _buttons(batch),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _ClosedRow extends StatelessWidget {
  const _ClosedRow({
    required this.batch,
    required this.busy,
    required this.onReopen,
  });

  final KitchenBatch batch;
  final bool busy;
  final VoidCallback onReopen;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return ConstrainedBox(
      constraints: const BoxConstraints(minHeight: 56),
      child: Row(
        children: <Widget>[
          Icon(Icons.lock_outline_rounded, color: c.fgMuted),
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              '${batch.title} · yopilgan ${storeHm(batch.closedAt)} · qolgan ${_qty(batch.quantityLeft)} ${_unitLabel(batch.unit)}',
              style: KdsType.meta.copyWith(color: c.fgMuted),
            ),
          ),
          RzButton(
            key: ValueKey<String>('kazan-reopen-${batch.id}'),
            label: 'Qayta ochish',
            size: RzButtonSize.lg,
            variant: RzButtonVariant.ghost,
            loading: busy,
            onPressed: onReopen,
          ),
        ],
      ),
    );
  }
}

/// Bitta son so'raydi (miqdor; 0 ham mumkin).
class _NumberDialog extends StatefulWidget {
  const _NumberDialog({
    required this.title,
    required this.label,
    required this.confirm,
    this.initial,
  });

  final String title;
  final String label;
  final String confirm;
  final num? initial;

  @override
  State<_NumberDialog> createState() => _NumberDialogState();
}

class _NumberDialogState extends State<_NumberDialog> {
  late final TextEditingController _text = TextEditingController(
    text: widget.initial == null ? '' : formatCount(widget.initial!),
  );

  num? get _value {
    final num? v = num.tryParse(_text.text.trim().replaceAll(',', '.'));
    return v == null || v < 0 ? null : v;
  }

  @override
  void dispose() {
    _text.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Text(widget.title),
      content: SizedBox(
        width: 360,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: <Widget>[
            TextField(
              key: const ValueKey<String>('kazan-number'),
              controller: _text,
              autofocus: true,
              keyboardType: const TextInputType.numberWithOptions(
                decimal: true,
              ),
              inputFormatters: <TextInputFormatter>[
                FilteringTextInputFormatter.allow(RegExp(r'[0-9.,]')),
              ],
              style: KdsType.line,
              decoration: InputDecoration(labelText: widget.label),
              onChanged: (_) => setState(() {}),
              onSubmitted: (_) {
                final num? v = _value;
                if (v != null) Navigator.pop(context, v);
              },
            ),
          ],
        ),
      ),
      actions: <Widget>[
        TextButton(
          onPressed: () => Navigator.pop(context),
          child: const Text('Bekor'),
        ),
        FilledButton(
          key: const ValueKey<String>('kazan-number-confirm'),
          onPressed: _value == null
              ? null
              : () => Navigator.pop(context, _value),
          child: Text(widget.confirm),
        ),
      ],
    );
  }
}

class _NewBatch {
  const _NewBatch({
    required this.productId,
    required this.variantId,
    required this.quantity,
    this.label,
  });

  final int productId;
  final int? variantId;
  final num quantity;
  final String? label;
}

/// Yangi qozon: taom (yoki yopilgan qozon taomi), miqdor va ixtiyoriy nom.
class _OpenBatchDialog extends StatefulWidget {
  const _OpenBatchDialog({
    required this.like,
    required this.products,
    required this.data,
  });

  final KitchenBatch? like;
  final List<BatchProduct> products;
  final KitchenBatches data;

  @override
  State<_OpenBatchDialog> createState() => _OpenBatchDialogState();
}

class _ProductChoice {
  const _ProductChoice(
    this.productId,
    this.variantId,
    this.title, {
    this.onlyVariant = false,
  });

  final int productId;
  final int? variantId;
  final String title;
  final bool onlyVariant;
}

class _OpenBatchDialogState extends State<_OpenBatchDialog> {
  late final List<_ProductChoice> _choices = <_ProductChoice>[
    if (widget.like case final KitchenBatch b)
      _ProductChoice(b.productId, b.productVariantId, b.title)
    else
      for (final BatchProduct p in widget.products) ...<_ProductChoice>[
        _ProductChoice(
          p.id,
          p.variants.length == 1 ? p.variants.single.id : null,
          p.name,
          onlyVariant: p.variants.length == 1,
        ),
        if (p.variants.length > 1)
          for (final BatchProductVariant v in p.variants)
            _ProductChoice(p.id, v.id, '${p.name} (${v.name})'),
      ],
  ];

  _ProductChoice? _picked;
  final TextEditingController _qty = TextEditingController();

  /// Son qo'lda yozildi (yoki tuzatildi): endi oldingi qozonning soni uni almashtirmaydi.
  bool _typed = false;
  final TextEditingController _label = TextEditingController();

  @override
  void initState() {
    super.initState();
    if (_choices.length == 1) _pick(_choices.single);
  }

  /// Taomning oldingi qozonidan chiqqani; qayta ochishda yo'q: unda qolgan osh yoziladi.
  LastYield? get _last => switch (_picked) {
    final _ProductChoice p when widget.like == null => widget.data.lastOf(
      p.productId,
      p.variantId,
      onlyVariant: p.onlyVariant,
    ),
    _ => null,
  };

  void _pick(_ProductChoice? choice) {
    _picked = choice;
    if (_typed) return;
    final LastYield? last = _last;
    _qty.text = last == null ? '' : formatCount(last.actual);
  }

  String? get _hint {
    final LastYield? last = _last;
    if (last == null) return null;
    return 'Oldingi qozondan ${formatCount(last.actual)} ${_unitLabel(last.unit)} chiqqan';
  }

  @override
  void dispose() {
    _qty.dispose();
    _label.dispose();
    super.dispose();
  }

  num? get _quantity {
    final num? v = num.tryParse(_qty.text.trim().replaceAll(',', '.'));
    return v != null && v > 0 ? v : null;
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return AlertDialog(
      title: Text(
        widget.like == null
            ? 'Yangi qozon'
            : '${widget.like!.title}: qayta ochish',
      ),
      content: SizedBox(
        width: 400,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            if (_choices.isEmpty)
              Text(
                "Qozon bo'yicha sotiladigan taom topilmadi.",
                style: RzType.body.copyWith(color: c.fgMuted),
              )
            else if (widget.like == null)
              DropdownButtonFormField<_ProductChoice>(
                key: const ValueKey<String>('kazan-product'),
                initialValue: _picked,
                isExpanded: true,
                decoration: const InputDecoration(labelText: 'Taom'),
                items: <DropdownMenuItem<_ProductChoice>>[
                  for (final _ProductChoice p in _choices)
                    DropdownMenuItem<_ProductChoice>(
                      value: p,
                      child: Text(p.title),
                    ),
                ],
                onChanged: (_ProductChoice? v) => setState(() => _pick(v)),
              ),
            const SizedBox(height: 12),
            TextField(
              key: const ValueKey<String>('kazan-open-qty'),
              controller: _qty,
              keyboardType: const TextInputType.numberWithOptions(
                decimal: true,
              ),
              inputFormatters: <TextInputFormatter>[
                FilteringTextInputFormatter.allow(RegExp(r'[0-9.,]')),
              ],
              style: KdsType.line,
              decoration: InputDecoration(
                labelText: 'Taxminan nechta porsiya chiqadi',
                helperText: _hint,
                helperMaxLines: 2,
              ),
              // Tayyor son bosilganda belgilanadi: yozilgani uning o'rniga tushadi
              onTap: () {
                if (_typed) return;
                _qty.selection = TextSelection(
                  baseOffset: 0,
                  extentOffset: _qty.text.length,
                );
              },
              onChanged: (String v) => setState(() => _typed = v.isNotEmpty),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _label,
              decoration: const InputDecoration(
                labelText: 'Qozon nomi (ixtiyoriy)',
              ),
            ),
          ],
        ),
      ),
      actions: <Widget>[
        TextButton(
          onPressed: () => Navigator.pop(context),
          child: const Text('Bekor'),
        ),
        FilledButton(
          key: const ValueKey<String>('kazan-open-confirm'),
          onPressed:
              (widget.like != null ? _choices.isNotEmpty : _picked != null) &&
                  _quantity != null
              ? () {
                  final _ProductChoice p = _picked ?? _choices.single;
                  Navigator.pop(
                    context,
                    _NewBatch(
                      productId: p.productId,
                      variantId: p.variantId,
                      quantity: _quantity!,
                      label: _label.text.trim().isEmpty
                          ? null
                          : _label.text.trim(),
                    ),
                  );
                }
              : null,
          child: const Text('Ochish'),
        ),
      ],
    );
  }
}
