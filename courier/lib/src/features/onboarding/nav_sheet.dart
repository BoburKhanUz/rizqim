import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../platform/courier_platform.dart';
import '../../platform/links.dart';

/// Opens [target] in a navigator app: the remembered one, the only installed one, or the one picked in a sheet
/// ([ask] shows the sheet even when a choice is remembered). False when nothing opened; the address is then on the
/// screen to be read or copied, or the person closed the sheet themselves.
Future<bool> openNavigation(
  BuildContext context,
  NavTarget target, {
  bool ask = false,
}) async {
  final LinkOpener links = PlatformScope.of(context).links;
  if (!target.usable) {
    _say(context, 'onboarding.nav.noAddress');
    return false;
  }
  final NavApp? remembered = await links.remembered();
  if (!ask && remembered != null && await links.navigate(target, remembered)) {
    return true;
  }
  final List<NavApp> apps = await links.navApps();
  if (!context.mounted) return false;
  if (apps.isEmpty) {
    _showToRead(context, title: 'onboarding.nav.none', text: _written(target));
    return false;
  }
  NavApp? app = apps.length == 1 ? apps.single : null;
  final bool picked = app == null;
  app ??= await showModalBottomSheet<NavApp>(
    context: context,
    isScrollControlled: true,
    useSafeArea: true,
    showDragHandle: true,
    builder: (BuildContext context) =>
        _NavSheet(target: target, apps: apps, remembered: remembered),
  );
  if (app == null) return false;
  if (await links.navigate(target, app, remember: picked)) return true;
  if (context.mounted) {
    _showToRead(
      context,
      title: 'onboarding.nav.failed',
      text: _written(target),
    );
  }
  return false;
}

/// Opens the dialer with [phone] typed in. False when it did not open; the number is then on the screen to be read
/// or copied.
Future<bool> openCall(BuildContext context, String phone) async {
  if (telUri(phone) == null) {
    _say(context, 'onboarding.call.noNumber');
    return false;
  }
  if (await PlatformScope.of(context).links.call(phone)) return true;
  if (context.mounted) {
    _showToRead(context, title: 'onboarding.call.failed', text: phone);
  }
  return false;
}

/// The address as written; the coordinates when there is no address.
String _written(NavTarget target) => target.address.trim().isNotEmpty
    ? target.address.trim()
    : '${target.lat}, ${target.lng}';

void _say(BuildContext context, String key) =>
    ScaffoldMessenger.of(context)
        .showSnackBar(SnackBar(content: Text(context.tr.t(key))));

/// What could not be opened, as text the person can read out or copy. Does not hold up the caller.
void _showToRead(
  BuildContext context, {
  required String title,
  required String text,
}) => unawaited(
  showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    useSafeArea: true,
    showDragHandle: true,
    builder: (BuildContext context) => _ReadSheet(title: title, text: text),
  ),
);

class _NavSheet extends StatelessWidget {
  const _NavSheet({
    required this.target,
    required this.apps,
    required this.remembered,
  });

  final NavTarget target;
  final List<NavApp> apps;
  final NavApp? remembered;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final TextStyle muted = RzType.footnote.copyWith(color: context.rz.fgMuted);
    return SingleChildScrollView(
      padding: const EdgeInsets.only(bottom: 16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: <Widget>[
                Text(tr.t('onboarding.nav.title'), style: RzType.title),
                const SizedBox(height: 4),
                Text(_written(target), style: RzType.body),
                const SizedBox(height: 4),
                Text(
                  tr.t(
                    target.hasPoint
                        ? 'onboarding.nav.remembered'
                        : 'onboarding.nav.noPoint',
                  ),
                  style: muted,
                ),
              ],
            ),
          ),
          const SizedBox(height: 8),
          for (final NavApp app in apps)
            ListTile(
              key: Key('nav-${app.name}'),
              minTileHeight: 56,
              leading: Icon(
                app == NavApp.browser
                    ? Icons.public
                    : app == NavApp.otherMap
                    ? Icons.map_outlined
                    : Icons.navigation_outlined,
              ),
              title: Text(tr.t('onboarding.nav.app.${app.name}')),
              selected: app == remembered,
              trailing: app == remembered ? const Icon(Icons.check) : null,
              onTap: () => Navigator.of(context).pop(app),
            ),
        ],
      ),
    );
  }
}

class _ReadSheet extends StatefulWidget {
  const _ReadSheet({required this.title, required this.text});

  final String title;
  final String text;

  @override
  State<_ReadSheet> createState() => _ReadSheetState();
}

class _ReadSheetState extends State<_ReadSheet> {
  bool _copied = false;

  Future<void> _copy() async {
    await Clipboard.setData(ClipboardData(text: widget.text));
    if (mounted) setState(() => _copied = true);
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    return SingleChildScrollView(
      padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          Text(tr.t(widget.title), style: RzType.title),
          const SizedBox(height: 12),
          SelectableText(widget.text, style: RzType.headline),
          const SizedBox(height: 16),
          FilledButton(
            key: const Key('read-copy'),
            onPressed: _copy,
            child: Text(
              tr.t(_copied ? 'onboarding.copied' : 'onboarding.copy'),
              textAlign: TextAlign.center,
            ),
          ),
        ],
      ),
    );
  }
}
