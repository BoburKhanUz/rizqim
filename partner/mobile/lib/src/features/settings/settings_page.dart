import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/language_choice.dart';
import '../../shell/load_view.dart';
import '../../shell/privacy.dart';
import '../../shell/session_builder.dart';
import '../../shell/sign_out.dart';
import '../../shell/store_time.dart';
import '../../shell/update_page.dart';
import '../alert_settings/routes.dart';
import '../field_test/routes.dart';
import '../hours/routes.dart';
import '../onboarding/routes.dart';
import 'routes.dart';

/// Who is signed in, the person's alarm and phones, the language, the version, and the way out.
class SettingsPage extends StatelessWidget {
  const SettingsPage({super.key});

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final PartnerServices services = PartnerScope.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(tr.t('settings.title'))),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
          child: SessionBuilder(
            builder: (BuildContext context, SessionRepository session) {
              final Bootstrap? me = session.bootstrap;
              return Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: <Widget>[
                  if (me != null) _Profile(me),
                  SectionHeading(tr.t('settings.alarm')),
                  if (me != null) _Alarm(me),
                  // Always there: a phone that passed the test is tested again after an update of the system or a silent
                  // order
                  if (session.can(PartnerPermission.ordersManage))
                    ListTile(
                      key: const Key('settings-checks'),
                      contentPadding: EdgeInsets.zero,
                      leading: const Icon(Icons.health_and_safety_outlined),
                      title: Text(tr.t('onboarding.title')),
                      subtitle: Text(tr.t('settings.checks.hint')),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () =>
                          Navigator.of(context)
                              .pushNamed<Object?>(onboardingRoute),
                    ),
                  if (session.can(PartnerPermission.ordersManage))
                    ListTile(
                      key: const Key('settings-sms'),
                      contentPadding: EdgeInsets.zero,
                      leading: const Icon(Icons.sms_outlined),
                      title: Text(tr.t('alertSettings.sms.title')),
                      subtitle: Text(tr.t('alertSettings.sms.hint')),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () =>
                          Navigator.of(context).pushNamed<Object?>(smsRoute),
                    ),
                  ListTile(
                    key: const Key('settings-phones'),
                    contentPadding: EdgeInsets.zero,
                    leading: const Icon(Icons.phone_android),
                    title: Text(tr.t('settings.phones.title')),
                    subtitle: Text(tr.t('settings.phones.hint')),
                    trailing: const Icon(Icons.chevron_right),
                    onTap: () =>
                        Navigator.of(context).pushNamed<Object?>(phonesRoute),
                  ),
                  if (!services.push.enabled)
                    ListTile(
                      key: const Key('settings-push-off'),
                      contentPadding: EdgeInsets.zero,
                      leading: Icon(
                        Icons.notifications_off_outlined,
                        color: context.rz.danger,
                      ),
                      title: Text(tr.t('settings.pushOff')),
                      subtitle: Text(tr.t('settings.pushOff.text')),
                    ),
                  if (session.can(PartnerPermission.branchesManage))
                    ListTile(
                      key: const Key('settings-hours'),
                      contentPadding: EdgeInsets.zero,
                      leading: const Icon(Icons.schedule),
                      title: Text(tr.t('hours.title')),
                      subtitle: Text(tr.t('hours.hint')),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () =>
                          Navigator.of(context).pushNamed<Object?>(hoursRoute),
                    ),
                  SectionHeading(tr.t('settings.language')),
                  const LanguageChoice(),
                  SectionHeading(tr.t('settings.app')),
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
                  _version(context, session),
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

  Widget _version(BuildContext context, SessionRepository session) {
    final AppL10n tr = context.tr;
    final bool newer = session.update != UpdateNeed.none;
    return ListTile(
      key: const Key('settings-version'),
      contentPadding: EdgeInsets.zero,
      leading: const Icon(Icons.info_outline),
      title: Text(
        tr.t('common.version', <String, Object?>{
          'version': PartnerScope.of(context).buildName,
        }),
      ),
      subtitle: newer ? Text(tr.t('settings.newVersion')) : null,
      trailing: newer ? const Icon(Icons.system_update) : null,
      onTap: newer
          ? () => openUpdate(context, session.bootstrap?.app.updateUrl)
          : null,
    );
  }
}

/// Will this phone ring? "Yes" only when everything the app knows of says so: the test was heard on it, the person may
/// handle orders and is at work, the alarm is on for a branch of theirs, and the server has the push token.
class _Alarm extends StatefulWidget {
  const _Alarm(this.me);

  final Bootstrap me;

  @override
  State<_Alarm> createState() => _AlarmState();
}

class _AlarmState extends State<_Alarm> {
  /// `null`: not read, or the read failed.
  AlertPreferences? _preferences;
  int _reads = 0;

  AlertSettingsRepository get _settings =>
      PartnerScope.of(context).data.alertSettings;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_reads == 0) unawaited(_read());
  }

  @override
  void didUpdateWidget(_Alarm old) {
    super.didUpdateWidget(old);
    if (!identical(old.me, widget.me)) unawaited(_read());
  }

  Future<void> _read() async {
    final int mine = ++_reads;
    AlertPreferences? now;
    try {
      now = await _settings.load();
    } on PartnerException {
      // Nothing is promised then
    }
    if (mounted && mine == _reads) setState(() => _preferences = now);
  }

  /// The row of the branch, else the one of all branches, else the default of the role, which always rings.
  bool _ringsSomewhere(AlertPreferences p) {
    final Map<int?, String?> modes = <int?, String?>{
      for (final AlertSubscription s in p.subscriptions) s.branchId: s.mode,
    };
    final Iterable<int?> mine = widget.me.branchId != null
        ? <int?>[widget.me.branchId]
        : widget.me.branches.isEmpty
        ? const <int?>[null]
        : widget.me.branches.map((PartnerBranch b) => b.id);
    return mine.any((int? id) => (modes[id] ?? modes[null]) != 'off');
  }

  (bool, String) _state(AppL10n tr, PartnerServices services) {
    final Bootstrap me = widget.me;
    final DateTime now = services.data.clock.now();
    final DateTime? away = me.awayUntil;
    final AlertPreferences? p = _preferences;
    if (_settings.unsure) return (false, tr.t('settings.alarm.unsure'));
    if (!me.can(PartnerPermission.ordersManage)) {
      return (false, tr.t('settings.alarm.noRight'));
    }
    if (away != null && away.isAfter(now)) {
      return (
        false,
        tr.t('settings.alarm.away', <String, Object?>{
          'time': momentLabel(tr, away, now: now, timezone: me.timezone),
        }),
      );
    }
    if (p != null && !_ringsSomewhere(p)) {
      return (false, tr.t('settings.alarm.off'));
    }
    if (services.tokens.missing) {
      return (false, tr.t('settings.alarm.noToken'));
    }
    if (!me.alertReady) return (false, tr.t('settings.alarm.notReady'));
    return (
      true,
      tr.t(
        p != null && services.tokens.sent
            ? 'settings.alarm.ready'
            : 'settings.alarm.tested',
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final PartnerServices services = PartnerScope.of(context);
    return ListenableBuilder(
      listenable: services.tokens,
      builder: (BuildContext context, Widget? _) {
        final (bool good, String text) = _state(tr, services);
        return ListTile(
          key: const Key('settings-alarm'),
          contentPadding: EdgeInsets.zero,
          leading: Icon(
            good
                ? Icons.notifications_active_outlined
                : Icons.notification_important_outlined,
            color: good ? null : context.rz.danger,
          ),
          title: Text(tr.t('alertSettings.title')),
          subtitle: Text(text),
          trailing: const Icon(Icons.chevron_right),
          onTap: () => unawaited(_open()),
        );
      },
    );
  }

  Future<void> _open() async {
    await Navigator.of(context).pushNamed<Object?>(alertSettingsRoute);
    if (mounted) await _read();
  }
}

class _Profile extends StatelessWidget {
  const _Profile(this.me);

  final Bootstrap me;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final AppL10n tr = context.tr;
    final String roleKey = 'login.role.${me.roleCode}';
    String? branch;
    for (final PartnerBranch b in me.branches) {
      if (b.id == me.branchId) branch = b.name;
    }
    return Card(
      key: const Key('settings-profile'),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: <Widget>[
            Text(me.userName, style: RzType.headline.copyWith(color: c.fg)),
            const SizedBox(height: 4),
            Text(
              <String>[
                if (tr.has(roleKey)) tr.t(roleKey),
                me.storeName,
                ?branch,
              ].where((String s) => s.isNotEmpty).join(' · '),
              style: RzType.body.copyWith(color: c.fgMuted),
            ),
          ],
        ),
      ),
    );
  }
}
