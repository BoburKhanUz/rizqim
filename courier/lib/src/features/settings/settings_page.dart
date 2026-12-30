import 'dart:async';

import 'package:courier_data/courier_data.dart';
import 'package:flutter/material.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../app_config.dart';
import '../../l10n/l10n.dart';
import '../../platform/courier_platform.dart';
import '../../platform/links.dart';
import '../../platform/permission_flow.dart';
import '../../services.dart';
import '../../shell/language_choice.dart';
import '../../shell/privacy.dart';
import '../../shell/sign_out.dart';
import '../../shell/update_page.dart';
import '../field_test/routes.dart';
import '../login/phone_input.dart';
import '../onboarding/routes.dart';

/// Who is signed in, the language, what the phone allows, the navigator, the version, and the way out.
class SettingsPage extends StatelessWidget {
  const SettingsPage({super.key});

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final CourierServices services = CourierScope.of(context);
    final CourierPlatform platform = PlatformScope.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(tr.t('settings.title'))),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
          child: ListenableBuilder(
            listenable: Listenable.merge(<Listenable>[
              services.session,
              platform.permissions,
            ]),
            builder: (BuildContext context, Widget? _) {
              final CourierMe? me = services.session.store?.me;
              return Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: <Widget>[
                  if (me != null) _Profile(courier: me.courier),
                  _Heading(tr.t('settings.language')),
                  const LanguageChoice(),
                  _Heading(tr.t('settings.phone')),
                  _permissions(context, platform.permissions),
                  const _NavigatorTile(),
                  if (!services.push.enabled)
                    ListTile(
                      key: const Key('settings-push-off'),
                      contentPadding: EdgeInsets.zero,
                      leading: const Icon(Icons.notifications_off_outlined),
                      title: Text(tr.t('settings.pushOff')),
                      subtitle: Text(tr.t('settings.pushOff.text')),
                    ),
                  _Heading(tr.t('settings.app')),
                  ListTile(
                    key: const Key('settings-field-test'),
                    contentPadding: EdgeInsets.zero,
                    leading: const Icon(Icons.speed),
                    title: Text(tr.t('fieldTest.title')),
                    subtitle: Text(tr.t('fieldTest.homeHint')),
                    trailing: const Icon(Icons.chevron_right),
                    onTap: () =>
                        Navigator.of(context)
                            .pushNamed<Object?>(fieldTestRoute),
                  ),
                  ListTile(
                    key: const Key('settings-privacy'),
                    contentPadding: EdgeInsets.zero,
                    leading: const Icon(Icons.privacy_tip_outlined),
                    title: Text(tr.t('common.privacy')),
                    trailing: const Icon(Icons.open_in_new),
                    onTap: () => unawaited(openPrivacy(context)),
                  ),
                  _version(context, me?.release),
                  const SizedBox(height: 24),
                  OutlinedButton.icon(
                    key: const Key('settings-sign-out'),
                    onPressed: () => unawaited(signOutByHand(context)),
                    icon: const Icon(Icons.logout),
                    label: Text(tr.t('common.signOut')),
                  ),
                ],
              );
            },
          ),
        ),
      ),
    );
  }

  Widget _permissions(BuildContext context, PermissionFlow flow) {
    final AppL10n tr = context.tr;
    final int missing = <PermissionKind>[
      for (final PermissionKind kind in flow.kinds)
        if (flow.loaded && flow.phase(kind) != PermissionPhase.granted) kind,
    ].length;
    return ListTile(
      key: const Key('settings-permissions'),
      contentPadding: EdgeInsets.zero,
      leading: Icon(
        missing == 0 ? Icons.verified_user_outlined : Icons.gpp_maybe_outlined,
        color: missing == 0 ? null : context.rz.danger,
      ),
      title: Text(tr.t('onboarding.title')),
      subtitle: Text(
        missing == 0
            ? tr.t('settings.permissions.all')
            : tr.t('settings.permissions.missing', <String, Object?>{
                'count': missing,
              }),
      ),
      trailing: const Icon(Icons.chevron_right),
      onTap: () => Navigator.of(context).pushNamed<Object?>(onboardingRoute),
    );
  }

  Widget _version(BuildContext context, ReleaseInfo? release) {
    final AppL10n tr = context.tr;
    final bool newer =
        release?.state == ReleaseState.updateAvailable ||
        release?.state == ReleaseState.updateRequired;
    return ListTile(
      key: const Key('settings-version'),
      contentPadding: EdgeInsets.zero,
      leading: const Icon(Icons.info_outline),
      title: Text(
        tr.t('common.version', <String, Object?>{
          'version': AppConfig.buildName,
        }),
      ),
      subtitle: newer
          ? Text(
              tr.t('settings.newVersion', <String, Object?>{
                'version': release!.latest ?? '',
              }).trim(),
            )
          : null,
      trailing: newer ? const Icon(Icons.system_update) : null,
      onTap: newer ? () => openUpdate(context, release!.url) : null,
    );
  }
}

class _Heading extends StatelessWidget {
  const _Heading(this.text);

  final String text;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: 20, bottom: 8),
    child: Semantics(
      header: true,
      child: Text(
        text,
        style: RzType.footnote.copyWith(color: context.rz.fgMuted),
      ),
    ),
  );
}

class _Profile extends StatelessWidget {
  const _Profile({required this.courier});

  final CourierProfile courier;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final String? phone = courier.phone;
    return Card(
      key: const Key('settings-profile'),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: <Widget>[
            Text(courier.name, style: RzType.headline.copyWith(color: c.fg)),
            const SizedBox(height: 4),
            Text(
              courier.isFleet
                  ? context.tr.t('login.role.fleet_courier')
                  : <String>[
                      courier.store.name,
                      ?courier.branch?.name,
                    ].where((String s) => s.isNotEmpty).join(' · '),
              style: RzType.body.copyWith(color: c.fgMuted),
            ),
            if (phone != null)
              Text(
                '${PhoneInput.countryCode} ${PhoneInput.format(phone)}',
                style: RzType.body.copyWith(color: c.fgMuted),
              ),
          ],
        ),
      ),
    );
  }
}

/// The navigator the routes open in; the choice made with the first route can be changed or forgotten here.
class _NavigatorTile extends StatefulWidget {
  const _NavigatorTile();

  @override
  State<_NavigatorTile> createState() => _NavigatorTileState();
}

class _NavigatorTileState extends State<_NavigatorTile> {
  LinkOpener? _links;
  NavApp? _chosen;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final LinkOpener links = PlatformScope.of(context).links;
    if (links == _links) return;
    _links = links;
    unawaited(_read());
  }

  Future<void> _read() async {
    final NavApp? chosen = await _links!.remembered();
    if (mounted) setState(() => _chosen = chosen);
  }

  Future<void> _choose() async {
    final AppL10n tr = context.tr;
    final List<NavApp> apps = await _links!.navApps();
    if (!mounted) return;
    final (NavApp?,)? answer = await showDialog<(NavApp?,)>(
      context: context,
      builder: (BuildContext context) => SimpleDialog(
        title: Text(tr.t('onboarding.nav.title')),
        children: <Widget>[
          for (final NavApp? app in <NavApp?>[null, ...apps])
            ListTile(
              key: Key('settings-navigator-${app?.name ?? 'ask'}'),
              contentPadding: const EdgeInsets.symmetric(horizontal: 24),
              title: Text(_name(tr, app)),
              trailing: app == _chosen ? const Icon(Icons.check) : null,
              onTap: () => Navigator.of(context).pop((app,)),
            ),
        ],
      ),
    );
    if (answer == null) return;
    await _links!.remember(answer.$1);
    await _read();
  }

  static String _name(AppL10n tr, NavApp? app) => app == null
      ? tr.t('settings.navigator.ask')
      : tr.t('onboarding.nav.app.${app.name}');

  @override
  Widget build(BuildContext context) => ListTile(
    key: const Key('settings-navigator'),
    contentPadding: EdgeInsets.zero,
    leading: const Icon(Icons.navigation_outlined),
    title: Text(context.tr.t('settings.navigator')),
    subtitle: Text(_name(context.tr, _chosen)),
    trailing: const Icon(Icons.chevron_right),
    onTap: _choose,
  );
}
