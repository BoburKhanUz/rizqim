import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';

import '../features/alert/alarm_controller.dart';
import '../features/alert/alarm_host.dart';
import '../features/alert_settings/routes.dart';
import '../features/onboarding/turn_on.dart';
import '../l10n/l10n.dart';
import '../platform/alert_platform.dart';
import '../registry.dart';
import '../services.dart';
import 'error_text.dart';
import 'notice.dart';
import 'session_builder.dart';
import 'store_time.dart';
import 'update_page.dart';

/// What the whole app has to say above any section, the worst first: this phone hears nothing (no connection), the server
/// cannot ring it while the app is closed (it has no push token), the phone itself is silent (the alarm is off, Do Not
/// Disturb, the alarm volume at zero), a branch whose order rings on no phone, "not at work" that is still on, an app
/// too old. Nothing when all is well.
/// A pushed screen may put it under its title bar too.
class ShellNotices extends StatefulWidget {
  const ShellNotices({super.key});

  @override
  State<ShellNotices> createState() => _ShellNoticesState();
}

class _ShellNoticesState extends State<ShellNotices> {
  bool _busy = false;

  Future<void> _back() async {
    final PartnerData data = PartnerScope.of(context).data;
    setState(() => _busy = true);
    try {
      await data.alertSettings.back();
      await data.refresh();
    } on PartnerException catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(alarmErrorText(context.tr, e))));
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => ListenableBuilder(
    listenable: PartnerScope.of(context).tokens,
    builder: (BuildContext context, Widget? _) => _build(context),
  );

  Widget _build(BuildContext context) => SessionBuilder(
    builder: (BuildContext context, SessionRepository session) {
      final Bootstrap? b = session.bootstrap;
      if (b == null) return const SizedBox.shrink();
      final AppL10n tr = context.tr;
      final PartnerServices services = PartnerScope.of(context);
      final DateTime now = services.data.clock.now();
      final PartnerException? problem = session.problem;
      final bool unreachable =
          problem?.failure == ApiFailure.network ||
          problem?.failure == ApiFailure.unexpected;
      final DateTime? away = b.awayUntil;
      final AlarmController alarm = AlarmScope.of(context);
      final AlertStatus phone = alarm.desk.status;
      // Off work nothing has to ring here; a phone that does not answer says nothing of itself
      final bool matters = phone.known && !alarm.isAway;
      final bool off = matters && !phone.canRing;
      final List<Widget> notices = <Widget>[
        ?_unanswered(tr, problem),
        // Without a connection it is already said that nothing comes at all
        if (services.tokens.missing && !unreachable)
          Notice(
            key: const Key('notice-no-token'),
            tone: NoticeTone.danger,
            text: tr.t('common.noToken'),
          ),
        if (off)
          Notice(
            key: const Key('notice-alarm-off'),
            tone: NoticeTone.danger,
            text: tr.t('onboarding.notice.off'),
            actionKey: const Key('notice-alarm-off-fix'),
            actionLabel: tr.t('onboarding.turnOn'),
            onAction: () => unawaited(turnAlarmOn(services.alerts, alarm.desk)),
          ),
        if (matters && phone.dnd && phone.dndCheck)
          Notice(
            key: const Key('notice-dnd'),
            tone: NoticeTone.danger,
            text: tr.t('onboarding.notice.dnd'),
            actionKey: const Key('notice-dnd-open'),
            actionLabel: tr.t('onboarding.openSettings'),
            onAction: () => unawaited(services.alerts.openDndSettings()),
          ),
        if (matters && phone.alarmVolume == 0)
          Notice(
            key: const Key('notice-volume'),
            tone: NoticeTone.danger,
            text: tr.t('onboarding.notice.volume'),
            actionKey: const Key('notice-volume-open'),
            actionLabel: tr.t('onboarding.openSettings'),
            onAction: () => unawaited(services.alerts.openSoundSettings()),
          ),
        if (b.silentBranches.isNotEmpty)
          _silent(context, b)
        // While the alarm is off, a test is not what is missing
        else if (!b.alertReady && !off)
          Notice(
            key: const Key('notice-not-tested'),
            tone: NoticeTone.warning,
            text: tr.t('onboarding.notice'),
            actionKey: const Key('notice-not-tested-open'),
            actionLabel: tr.t('common.noPhone.open'),
            onAction: () =>
                Navigator.of(context).pushNamed<Object?>(onboardingHome),
          ),
        if (services.data.alertSettings.unsure)
          Notice(
            key: const Key('notice-unsure'),
            tone: NoticeTone.warning,
            text: tr.t('common.unsure'),
          )
        else if (away != null && away.isAfter(now))
          Notice(
            key: const Key('notice-away'),
            tone: NoticeTone.warning,
            text: tr.t('common.away', <String, Object?>{
              'time': momentLabel(tr, away, now: now, timezone: b.timezone),
            }),
            actionKey: const Key('notice-away-back'),
            actionLabel: tr.t('common.away.back'),
            onAction: _busy ? null : () => unawaited(_back()),
          ),
        if (session.update == UpdateNeed.required)
          Notice(
            key: const Key('notice-update'),
            tone: NoticeTone.warning,
            text: tr.t('common.update.required'),
            actionKey: const Key('notice-update-open'),
            actionLabel: tr.t('common.update.open'),
            onAction: () => openUpdate(context, b.app.updateUrl),
          ),
      ];
      if (notices.isEmpty) return const SizedBox.shrink();
      return Padding(
        padding: const EdgeInsets.fromLTRB(12, 8, 12, 0),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 8,
          children: notices,
        ),
      );
    },
  );

  /// No connection, a Wi-Fi sign-in page, a server that does not answer (5xx, 429), one that takes the app's request for
  /// a mistake (any 4xx but 403): the person looks for the fault in another place.
  static Widget? _unanswered(AppL10n tr, PartnerException? problem) {
    final (String, String)? said = switch (problem?.failure) {
      ApiFailure.network => ('notice-offline', 'common.offline'),
      ApiFailure.unexpected => ('notice-wifi', 'common.wifiPage.alarm'),
      ApiFailure.server ||
      ApiFailure.rateLimited => ('notice-silent-server', 'common.serverSilent'),
      // 403 takes the section away; that is said there
      ApiFailure.refused when !problem!.isForbidden => (
        'notice-server-error',
        'common.serverError',
      ),
      _ => null,
    };
    if (said == null) return null;
    return Notice(
      key: Key(said.$1),
      tone: NoticeTone.danger,
      text: tr.t(said.$2, <String, Object?>{'code': problem!.statusCode ?? ''}),
    );
  }

  /// The red warning of 4.4: no phone of the branch's own people where the test alarm was heard. A phone signed in to
  /// another store may ring all the same (a linked one), but nobody can accept on it: the words speak of accepting.
  static Widget _silent(BuildContext context, Bootstrap b) {
    final AppL10n tr = context.tr;
    final bool all = b.branches.length == 1;
    // The checks of the alarm on this phone (H1-A4); until they are registered, the alarm's own settings
    final String route = findRoute(onboardingHome) == null
        ? alertSettingsRoute
        : onboardingHome;
    return Notice(
      key: const Key('notice-no-phone'),
      tone: NoticeTone.danger,
      text: all
          ? tr.t('common.noPhone.one')
          : tr.t('common.noPhone', <String, Object?>{
              'branches': b.silentBranches
                  .map((PartnerBranch x) => x.name)
                  .join(', '),
            }),
      actionKey: const Key('notice-no-phone-open'),
      actionLabel: tr.t('common.noPhone.open'),
      onAction: () => Navigator.of(context).pushNamed<Object?>(route),
    );
  }
}

/// Where A4 puts the checks of the alarm: `features/onboarding/routes.dart`.
const String onboardingHome = '/onboarding';
