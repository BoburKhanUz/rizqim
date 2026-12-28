import 'dart:async';

import 'package:flutter/material.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../platform/courier_platform.dart';
import '../../platform/location_tracker.dart';
import '../../services.dart';

/// Whose phones stop apps to save the battery, and how it is switched off there. The menus were written down from the
/// field test's instructions (docs/COURIER_FIELD_TEST.md, section 6): their names differ a little between versions.
enum PhoneMaker {
  xiaomi(<String>{'xiaomi', 'redmi', 'poco'}, steps: 3, autostart: true),
  samsung(<String>{'samsung'}, steps: 2),
  tecno(<String>{'tecno', 'infinix', 'itel'}, steps: 3, autostart: true),
  huawei(<String>{'huawei', 'honor'}, steps: 3, autostart: true);

  const PhoneMaker(this.names, {required this.steps, this.autostart = false});

  /// `Build.MANUFACTURER`, in small letters.
  final Set<String> names;

  /// `onboarding.phone.<name>.1` …
  final int steps;

  /// There is a page of apps that may start by themselves (`DeviceRules.autostartPages`).
  final bool autostart;

  static PhoneMaker? of(String manufacturer) {
    final String name = manufacturer.trim().toLowerCase();
    for (final PhoneMaker maker in values) {
      if (maker.names.contains(name)) return maker;
    }
    return null;
  }
}

/// So that the phone does not stop the app during a shift: this phone's steps first, with the buttons that open the
/// pages; the other makers below.
class PhonePage extends StatefulWidget {
  const PhonePage({super.key});

  @override
  State<PhonePage> createState() => _PhonePageState();
}

class _PhonePageState extends State<PhonePage> {
  bool _asked = false;
  DeviceFacts? _phone;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_asked) return;
    _asked = true;
    unawaited(_read(CourierScope.of(context).tracker));
  }

  Future<void> _read(LocationTracker tracker) async {
    final DeviceFacts phone = await tracker.device();
    if (mounted) setState(() => _phone = phone);
  }

  Future<void> _open(Future<bool> Function() page) async {
    final bool opened = await page();
    if (!mounted || opened) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text(context.tr.t('onboarding.settingsFailed'))),
    );
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final DeviceFacts? phone = _phone;
    return Scaffold(
      appBar: AppBar(title: Text(tr.t('onboarding.phone.title'))),
      body: SafeArea(
        child: phone == null
            ? const Center(child: CircularProgressIndicator())
            : _content(tr, phone),
      ),
    );
  }

  Widget _content(AppL10n tr, DeviceFacts phone) {
    final RzColors c = context.rz;
    final PhoneMaker? own = PhoneMaker.of(phone.manufacturer);
    final CourierPlatform platform = PlatformScope.of(context);
    return SingleChildScrollView(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: <Widget>[
          Text(tr.t('onboarding.phone.why'), style: RzType.body),
          Card(
            key: const Key('phone-own'),
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 10,
                children: <Widget>[
                  Text(
                    own == null
                        ? tr.t('onboarding.phone.any')
                        : tr.t('onboarding.phone.${own.name}'),
                    style: RzType.headline,
                  ),
                  if (own == null)
                    _Steps(texts: <String>[tr.t('onboarding.battery.how')])
                  else
                    _Steps(texts: _stepsOf(tr, own)),
                  if (own?.autostart ?? false)
                    FilledButton(
                      key: const Key('phone-autostart'),
                      onPressed: () => unawaited(
                        _open(platform.device.openAutostartSettings),
                      ),
                      child: Text(
                        tr.t('onboarding.phone.openAutostart'),
                        textAlign: TextAlign.center,
                      ),
                    ),
                  OutlinedButton(
                    key: const Key('phone-battery'),
                    onPressed: () =>
                        unawaited(_open(platform.device.openBatterySettings)),
                    child: Text(
                      tr.t('onboarding.phone.openBattery'),
                      textAlign: TextAlign.center,
                    ),
                  ),
                ],
              ),
            ),
          ),
          Text(
            tr.t('onboarding.phone.names'),
            style: RzType.body.copyWith(color: c.fgMuted),
          ),
          for (final PhoneMaker maker in PhoneMaker.values)
            if (maker != own)
              Card(
                clipBehavior: Clip.antiAlias,
                child: ExpansionTile(
                  key: Key('phone-${maker.name}'),
                  shape: const Border(),
                  title: Text(
                    tr.t('onboarding.phone.${maker.name}'),
                    style: RzType.headline,
                  ),
                  childrenPadding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                  children: <Widget>[_Steps(texts: _stepsOf(tr, maker))],
                ),
              ),
        ],
      ),
    );
  }

  static List<String> _stepsOf(AppL10n tr, PhoneMaker maker) => <String>[
    for (var i = 1; i <= maker.steps; i++)
      tr.t('onboarding.phone.${maker.name}.$i'),
  ];
}

class _Steps extends StatelessWidget {
  const _Steps({required this.texts});

  final List<String> texts;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: 8,
    children: <Widget>[
      for (final (int i, String text) in texts.indexed)
        Text(texts.length == 1 ? text : '${i + 1}. $text', style: RzType.body),
    ],
  );
}
