import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_hardware/pos_hardware.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../hardware/cashier_hardware.dart';
import '../../lan/lan_settings_card.dart';
import '../../printing/printing_service.dart';
import '../../shell/limited_mode.dart';
import '../../shell/pos_scope.dart';
import '../../shell/routes.dart';
import '../../shell/unpair_dialog.dart';
import '../../shell/update_notice.dart';
import '../billing/cashier_ui.dart';
import '../billing/receipts.dart';
import 'cashier_prefs.dart';
import 'paper_look_card.dart';
import 'printer_discovery_page.dart';
import 'zaxira_card.dart';

/// Sozlamalar (13-ekran 17; P3-31: menejerga "Tekshiriladigan yozuvlar"): bootstrap'dagi printerlar (holati, sinov chop etish, xato ishlarni qayta yuborish; shu
/// qurilmada qog'oz eni va "matnni rasm sifatida"), cheklar ko'rinishi, yangi onlayn buyurtma ovozi, qurilma ma'lumoti va terminalni uzish.
class SettingsPage extends StatefulWidget {
  const SettingsPage({super.key});

  @override
  State<SettingsPage> createState() => _SettingsPageState();
}

class _SettingsPageState extends State<SettingsPage> {
  final Map<int, PrinterStatus> _status = <int, PrinterStatus>{};
  final Set<int> _checking = <int>{};
  StreamSubscription<PrinterQueueState>? _states;
  bool _started = false;

  CashierPrefs get _prefs => CashierPrefs.instance;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_started) {
      _started = true;
      unawaited(_prefs.load());
      _prefs.addListener(_rebuild);
      _states = PosScope.of(context).printing.printers.queue.stateChanges
          .listen((_) => _rebuild());
    }
  }

  @override
  void dispose() {
    _prefs.removeListener(_rebuild);
    unawaited(_states?.cancel());
    super.dispose();
  }

  void _rebuild() {
    if (mounted) setState(() {});
  }

  Future<void> _test(PrinterConfig config, PosPrinterInfo info) async {
    final PosScope scope = PosScope.of(context);
    try {
      // P6-32: a label (TSPL) printer gets a sample cup sticker, not the receipt test page
      final PrintJob job = config.language == PrinterLanguage.tspl
          ? await scope.printing.printers.printLabel(
              config,
              layoutCupSticker(
                CupSticker(
                  number: '1',
                  itemName: 'Sinov stikeri',
                  variantName: info.name,
                  modifiers: const <String>['Printer ishlayapti'],
                  printedAt: scope.services.now().toStoreTime(),
                ),
                scope.session.bootstrap?.labelSettings?.size ??
                    LabelSize.mm40x30,
              ),
              options: LabelPrintOptions(textMode: config.textMode),
            )
          : await scope.printing.printers.testPrint(
              _prefs.apply(config),
              now: scope.services.now().toStoreTime(),
            );
      if (mounted) {
        showPosMessage(context, 'Sinov sahifasi yuborildi: ${info.name}.');
      }
      final PrintJob done = await scope.printing.printers.queue
          .whenSettledOrFailed(job);
      if (mounted && done.status == PrintJobStatus.failed) {
        showPosMessage(
          context,
          '${info.name}: chop etilmadi — ${done.lastError ?? done.status.label}',
        );
      }
    } on Object catch (e) {
      if (mounted) showPosMessage(context, 'Chop etilmadi: $e');
    }
  }

  Future<void> _check(PrinterConfig config, PosPrinterInfo info) async {
    setState(() => _checking.add(info.id));
    try {
      final PrinterStatus s = await PosScope.of(context).printing.printers
          .status(config);
      if (mounted) setState(() => _status[info.id] = s);
    } on Object {
      if (mounted) setState(() => _status[info.id] = PrinterStatus.offline);
    } finally {
      if (mounted) setState(() => _checking.remove(info.id));
    }
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final PosScope scope = PosScope.of(context);
    final PosBootstrap? boot = scope.session.bootstrap;
    final List<PosPrinterInfo> printers =
        boot?.printers ?? const <PosPrinterInfo>[];
    return Material(
      color: c.page,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: <Widget>[
          // M5 S5: a quiet line when a newer version exists
          UpdateSettingsLine(services: scope.services),
          // P3-31: offline operations the server rejected or applied with a difference (managers settle them)
          if (scope.data.offline != null &&
              scope.session.can('orders.cancel')) ...<Widget>[
            const SyncErrorsCard(),
            const SizedBox(height: 16),
          ],
          PosCard(
            title: 'Printerlar',
            // P6 hardware: find a LAN/Bluetooth/USB printer and test it before adding it in the panel
            trailing: TextButton.icon(
              key: const ValueKey<String>('open-printer-discovery'),
              onPressed: () => unawaited(
                CashierRoutes.push<void>(context, const PrinterDiscoveryPage()),
              ),
              icon: const Icon(Icons.search_rounded),
              label: const Text('Printerni qidirish'),
            ),
            child: printers.isEmpty
                ? Text(
                    "Bu kassa uchun printer sozlanmagan. Hamkor panelida Sozlamalar → Printerlar bo'limidan qo'shing.",
                    style: RzType.body.copyWith(color: c.fgMuted),
                  )
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: <Widget>[
                      for (final PosPrinterInfo p in printers) ...<Widget>[
                        _printer(c, scope.printing, boot!, p),
                        if (p != printers.last) const Divider(height: 28),
                      ],
                    ],
                  ),
          ),
          const SizedBox(height: 16),
          _paperLook(scope, boot),
          const SizedBox(height: 16),
          PosCard(
            title: 'Ovoz',
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: <Widget>[
                SwitchListTile(
                  key: const ValueKey<String>('sound-switch'),
                  contentPadding: EdgeInsets.zero,
                  value: _prefs.sound,
                  title: const Text('Yangi onlayn buyurtma ovozi'),
                  subtitle: const Text(
                    'Telegram yoki ilovadan buyurtma kelganda signal',
                  ),
                  onChanged: (bool v) => unawaited(_prefs.setSound(v)),
                ),
                Align(
                  alignment: Alignment.centerLeft,
                  child: TextButton.icon(
                    onPressed: () =>
                        unawaited(SystemSound.play(SystemSoundType.alert)),
                    icon: const Icon(Icons.volume_up_outlined),
                    label: const Text('Sinab eshitish'),
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),
          // M5 S4: the backup folder and "Yozuvlarni faylga saqlash" (hidden unless the server takes such files)
          ZaxiraCard(services: scope.services),
          _device(c, scope, boot),
          const SizedBox(height: 16),
          // P6 stage B: the local bridge (hub state, devices, the manual IP/QR)
          LanSettingsCard(hub: scope.services.lan),
          const SizedBox(height: 16),
          ScannerCard(scans: scope.services.hardware.scans),
        ],
      ),
    );
  }

  Widget _paperLook(PosScope scope, PosBootstrap? boot) {
    PaperWidth paperOf(PrinterConfig? config) =>
        config == null ? PaperWidth.mm80 : _prefs.apply(config).paper;
    PrinterConfig? kitchen;
    for (final PosPrinterInfo p in boot?.printers ?? const <PosPrinterInfo>[]) {
      if (p.isKitchen) kitchen ??= scope.printing.configFor(p.id);
    }
    return PaperLookCard(
      header: ReceiptPrinter(scope).header,
      now: scope.services.now().toStoreTime(),
      receiptPaper: paperOf(scope.printing.receiptPrinter),
      kitchenPaper: paperOf(kitchen),
      fiscalMode:
          boot != null && (_prefs.fiscalModeOf('${boot.store.id}') ?? false),
    );
  }

  Widget _printer(
    RzColors c,
    CashierPrinting printing,
    PosBootstrap boot,
    PosPrinterInfo p,
  ) {
    final PrinterConfig? config = printing.configFor(p.id);
    final String purpose = switch (p.purpose) {
      'receipt' => 'Chek va schyot',
      'kitchen' =>
        'Oshxona cheki${boot.station(p.stationId) == null ? '' : ': ${boot.station(p.stationId)!.name}'}',
      'label' => 'Yorliq',
      _ => p.purpose,
    };
    final String connection = switch (p.connection) {
      'lan' => 'LAN ${p.address ?? ''}${p.port == null ? '' : ':${p.port}'}',
      'usb' => 'USB (Windows)',
      'builtin' => 'Ichki printer (Sunmi)',
      'bluetooth' => 'Bluetooth',
      _ => p.connection,
    };
    String? unsupported;
    for (final UnsupportedPrinter u in printing.unsupported) {
      if (u.info.id == p.id) unsupported = u.reason;
    }
    final PrinterQueueState? state = config == null
        ? null
        : printing.printers.queue.stateOf(config.id);
    final PrinterStatus? status =
        _status[p.id] ??
        (state?.status == PrinterStatus.unknown ? null : state?.status);
    final StatusTone tone = switch (status) {
      PrinterStatus.ready => StatusTone.success,
      PrinterStatus.paperNearEnd => StatusTone.warning,
      null || PrinterStatus.unknown => StatusTone.neutral,
      _ => StatusTone.danger,
    };
    final int paper = config == null
        ? p.paperWidth
        : (_prefs.paperOf(config.id) ?? p.paperWidth);
    // "Chiroyli" harflarda har qog'oz rasm bo'lib ketadi: bu tanlov faqat "Oddiy" harflarda va yorliq printerida
    final bool canChoose = _prefs.printerLetters || p.isLabel;
    final bool image =
        canChoose &&
        config != null &&
        (_prefs.imageOf(config.id) ?? p.printAsImage);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        Row(
          children: <Widget>[
            Icon(
              p.isKitchen ? Icons.soup_kitchen_outlined : Icons.print_outlined,
              color: c.fgMuted,
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Text(p.name, style: RzType.headline.copyWith(color: c.fg)),
                  Text(
                    '$purpose · $connection · $paper mm',
                    style: RzType.footnote.copyWith(color: c.fgMuted),
                  ),
                ],
              ),
            ),
            if (unsupported == null)
              TonePill(
                label: status?.label ?? 'Tekshirilmagan',
                tone: tone,
                icon: status == PrinterStatus.ready
                    ? Icons.check_circle_outline_rounded
                    : Icons.print_outlined,
              ),
          ],
        ),
        if (unsupported != null) ...<Widget>[
          const SizedBox(height: 8),
          NoticeBanner(message: unsupported, tone: StatusTone.danger),
        ],
        if (state != null &&
            (state.failed > 0 || state.pending > 0)) ...<Widget>[
          const SizedBox(height: 8),
          NoticeBanner(
            message: state.failed > 0
                ? 'Chop etilmadi: ${state.failed} ta${state.message == null ? '' : ' (${state.message})'}'
                : 'Navbatda: ${state.pending} ta',
            tone: state.failed > 0 ? StatusTone.danger : StatusTone.info,
            action: state.failed > 0
                ? TextButton(
                    onPressed: () => printing.printers.queue.resume(config!.id),
                    child: const Text('Qayta yuborish'),
                  )
                : null,
          ),
        ],
        if (config != null) ...<Widget>[
          const SizedBox(height: 12),
          Wrap(
            spacing: 12,
            runSpacing: 12,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: <Widget>[
              SegmentedButton<int>(
                segments: const <ButtonSegment<int>>[
                  ButtonSegment<int>(value: 58, label: Text('58 mm')),
                  ButtonSegment<int>(value: 80, label: Text('80 mm')),
                ],
                selected: <int>{paper},
                showSelectedIcon: false,
                style: SegmentedButton.styleFrom(
                  minimumSize: const Size(0, 48),
                ),
                onSelectionChanged: (Set<int> s) =>
                    unawaited(_prefs.setPaper(config.id, s.first)),
              ),
              if (canChoose)
                FilterChip(
                  key: ValueKey<String>('image-${p.id}'),
                  label: const Text('Matnni rasm sifatida'),
                  selected: image,
                  materialTapTargetSize: MaterialTapTargetSize.padded,
                  onSelected: (bool v) =>
                      unawaited(_prefs.setImage(config.id, v)),
                ),
              RzButton(
                key: ValueKey<String>('test-print-${p.id}'),
                label: 'Sinov chop etish',
                icon: Icons.print_rounded,
                variant: RzButtonVariant.secondary,
                onPressed: () => _test(config, p),
              ),
              RzButton(
                label: 'Holatini tekshirish',
                icon: Icons.sensors_rounded,
                variant: RzButtonVariant.ghost,
                loading: _checking.contains(p.id),
                onPressed: () => _check(config, p),
              ),
            ],
          ),
          if (image)
            Padding(
              padding: const EdgeInsets.only(top: 6),
              child: Text(
                "Rasm rejimi: oʻ, gʻ va kirill harflari printer shriftisiz to'g'ri chiqadi (biroz sekinroq).",
                style: RzType.footnote.copyWith(color: c.fgMuted),
              ),
            ),
        ],
      ],
    );
  }

  Widget _device(RzColors c, PosScope scope, PosBootstrap? boot) {
    final PosSession session = scope.session;
    final PairedTerminal? terminal = session.terminal;
    final PosDeviceInfo? device = boot?.device;
    Widget row(String label, String? value) => value == null
        ? const SizedBox.shrink()
        : Padding(
            padding: const EdgeInsets.symmetric(vertical: 4),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                SizedBox(
                  width: 180,
                  child: Text(
                    label,
                    style: RzType.body.copyWith(color: c.fgMuted),
                  ),
                ),
                Expanded(
                  child: SelectableText(
                    value,
                    style: RzType.body.copyWith(color: c.fg),
                  ),
                ),
              ],
            ),
          );
    return PosCard(
      title: 'Qurilma',
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          row('Nomi', device?.name ?? terminal?.device.name),
          row("Restoran", session.storeName),
          row('Filial', session.branchName),
          row('Qurilma raqami (ID)', device?.uuid ?? terminal?.device.uuid),
          row('Oshxona cheklari', _kitchenOutput(boot, device)),
          row(
            'Kirgan xodim',
            '${session.staffName ?? ''} · ${StaffRole.labelOf(session.staffRole ?? '')}',
          ),
          const SizedBox(height: 12),
          Align(
            alignment: Alignment.centerLeft,
            child: RzButton(
              label: 'Kassani uzish',
              icon: Icons.link_off_rounded,
              variant: RzButtonVariant.danger,
              onPressed: session.canUnpair
                  ? () => unawaited(confirmUnpair(context, session))
                  : null,
            ),
          ),
          if (!session.canUnpair)
            Padding(
              padding: const EdgeInsets.only(top: 6),
              child: Text(
                'Kassani faqat menejer yoki biznes egasi uza oladi.',
                style: RzType.footnote.copyWith(color: c.fgMuted),
              ),
            ),
        ],
      ),
    );
  }
}

/// P6 uskunalar: shtrix-kod skanerini sinash — oxirgi o'qilgan kod va qayerdan keldi (klaviatura skaneri yoki
/// qurilmaning ichki skaneri).
class ScannerCard extends StatelessWidget {
  const ScannerCard({super.key, required this.scans});

  final CashierScans scans;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return PosCard(
      title: 'Skaner',
      child: ListenableBuilder(
        listenable: scans,
        builder: (BuildContext context, _) {
          final BarcodeScan? last = scans.last;
          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              Text(
                last == null
                    ? "Shtrix-kod yoki QR'ni skanerlang: kod shu yerda ko'rinadi (USB/Bluetooth skaner yoki Sunmi ichki skaneri)."
                    : 'Oxirgi kod (${last.source == ScanSource.keyboard ? 'klaviatura skaneri' : 'ichki skaner'}):',
                style: RzType.body.copyWith(color: c.fgMuted),
              ),
              if (last != null) ...<Widget>[
                const SizedBox(height: 6),
                SelectableText(
                  last.code,
                  key: const ValueKey<String>('last-scan'),
                  style: RzType.headline.copyWith(color: c.fg),
                ),
              ],
            ],
          );
        },
      ),
    );
  }
}

/// Ofitsiant va onlayn buyurtmalarning markasi qayerdan chiqadi: har sexning printeri, unga chiqaradigan kassa va
/// ekrani (`kitchen_output`); eski server faqat "chop etuvchi kassa"ni aytadi.
String _kitchenOutput(PosBootstrap? boot, PosDeviceInfo? device) {
  final List<PosStationOutput> outputs =
      boot?.kitchenOutput ?? const <PosStationOutput>[];
  if (outputs.isEmpty) {
    return (device?.isPrintingDevice ?? false)
        ? 'Shu kassa — chop etuvchi kassa'
        : 'Chop etuvchi kassa boshqa yoki tanlanmagan';
  }
  return <String>[
    for (final PosStationOutput o in outputs)
      '${o.label}: ${<String>[if (o.paper) '«${o.printer}» printeri, ${o.tillUuid == device?.uuid ? 'shu kassadan' : '«${o.tillName ?? 'boshqa kassa'}» kassasidan'}', if (o.screen) 'oshxona ekrani', if (o.silent) "ekran ham, printer ham yo'q"].join('; ')}',
  ].join('\n');
}
