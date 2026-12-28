import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../platform/alert_platform.dart';
import '../../services.dart';
import '../../shell/session_builder.dart';
import '../alert/alarm_controller.dart';
import '../alert/alarm_desk.dart';
import '../alert/alarm_host.dart';
import 'maker_guide.dart';
import 'routes.dart';
import 'turn_on.dart';

enum CheckTone { good, warning, bad }

/// "Signal sog'lig'i" (docs/PHASE8_PLAN.md 4.5): in plain words what keeps this phone from ringing, and the system page
/// where it is put right. The phone's state is read again every time the person comes back from there.
class ChecksPage extends StatefulWidget {
  const ChecksPage({super.key});

  @override
  State<ChecksPage> createState() => _ChecksPageState();
}

class _ChecksPageState extends State<ChecksPage> {
  static const GuideMemory _memory = GuideMemory();
  bool _guideDone = false;
  bool _read = false;

  @override
  void initState() {
    super.initState();
    unawaited(_readMemory());
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_read) return;
    _read = true;
    unawaited(AlarmScope.of(context).desk.look());
  }

  Future<void> _readMemory() async {
    final bool done = await _memory.read();
    if (mounted) setState(() => _guideDone = done);
  }

  void _setGuide({required bool done}) {
    setState(() => _guideDone = done);
    unawaited(_memory.write(done: done));
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    return Scaffold(
      appBar: AppBar(title: Text(tr.t('onboarding.title'))),
      body: SafeArea(
        child: SessionBuilder(
          builder: (BuildContext context, SessionRepository session) =>
              _checks(context, session.bootstrap?.alertReady ?? false),
        ),
      ),
    );
  }

  Widget _checks(BuildContext context, bool ready) {
    final AppL10n tr = context.tr;
    final AlarmController alarm = AlarmScope.of(context);
    final AlarmDesk desk = alarm.desk;
    final AlertPlatform phone = PartnerScope.of(context).alerts;
    final AlertStatus s = desk.status;
    if (!s.known) {
      return Center(
        child: CircularProgressIndicator(
          semanticsLabel: tr.t('common.checking'),
        ),
      );
    }
    final Maker maker = Maker.of(s.manufacturer);
    final bool batteryGood = s.batteryUnrestricted && !s.powerSave;
    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
      children: <Widget>[
        Text(
          tr.t('onboarding.intro'),
          style: RzType.body.copyWith(color: context.rz.fgMuted),
        ),
        const SizedBox(height: 12),
        CheckCard(
          key: const Key('check-notifications'),
          tone: s.canRing ? CheckTone.good : CheckTone.bad,
          title: tr.t('onboarding.notifications'),
          text: tr.t(
            s.canRing
                ? 'onboarding.notifications.${ready ? 'good' : 'untested'}'
                : !s.notificationsEnabled
                ? 'onboarding.blocked.permission'
                : 'onboarding.blocked.channel',
          ),
          actionLabel: s.canRing ? null : tr.t('onboarding.turnOn'),
          onAction: () => unawaited(turnAlarmOn(phone, desk)),
        ),
        _push(tr, PartnerScope.of(context)),
        CheckCard(
          key: const Key('check-test'),
          tone: ready ? CheckTone.good : CheckTone.bad,
          title: tr.t('onboarding.test'),
          text: tr.t(ready ? 'onboarding.test.good' : 'onboarding.test.needed'),
          actionLabel: tr.t(
            ready ? 'onboarding.test.again' : 'onboarding.test.start',
          ),
          onAction: () => unawaited(
            Navigator.of(context).pushNamed<Object?>(alarmTestRoute),
          ),
        ),
        _volume(tr, s, phone),
        CheckCard(
          key: const Key('check-dnd'),
          tone: s.dnd ? CheckTone.warning : CheckTone.good,
          title: tr.t('onboarding.dnd'),
          text: tr.t(s.dnd ? 'onboarding.dnd.on' : 'onboarding.dnd.off'),
          actionLabel: s.dnd ? tr.t('onboarding.openSettings') : null,
          onAction: () => unawaited(phone.openDndSettings()),
        ),
        CheckCard(
          key: const Key('check-call'),
          tone: s.inCall ? CheckTone.warning : CheckTone.good,
          title: tr.t('onboarding.call'),
          text: tr.t(s.inCall ? 'onboarding.call.on' : 'onboarding.call.off'),
        ),
        CheckCard(
          key: const Key('check-battery'),
          tone: batteryGood ? CheckTone.good : CheckTone.warning,
          title: tr.t('onboarding.battery'),
          text: tr.t(
            s.powerSave
                ? 'onboarding.battery.saver'
                : batteryGood
                ? 'onboarding.battery.${ready ? 'good' : 'untested'}'
                : 'onboarding.battery.limited',
          ),
          actionLabel: batteryGood ? null : tr.t('onboarding.openSettings'),
          onAction: () => unawaited(phone.openBatterySettings()),
        ),
        CheckCard(
          key: const Key('check-guide'),
          tone: _guideDone ? CheckTone.good : CheckTone.warning,
          title: tr.t('onboarding.guide.${maker.name}'),
          text: tr.t('onboarding.guide.why'),
          steps: <String>[
            for (int i = 1; i <= maker.steps; i++)
              tr.t('onboarding.guide.${maker.name}.$i'),
          ],
          note: tr.t('onboarding.guide.names'),
          actionLabel: tr.t('onboarding.guide.open'),
          onAction: () => unawaited(phone.openAppSettings()),
          secondKey: const Key('guide-done'),
          secondLabel: tr.t(
            _guideDone ? 'onboarding.guide.undo' : 'onboarding.guide.done',
          ),
          onSecond: () => _setGuide(done: !_guideDone),
        ),
      ],
    );
  }

  /// Whether the server can reach this phone at all: the push token's own state, the same `TokenSync.missing` the
  /// shell's notice reads.
  Widget _push(AppL10n tr, PartnerServices services) => ListenableBuilder(
    listenable: services.tokens,
    builder: (BuildContext _, Widget? _) {
      final bool missing = services.tokens.missing;
      final bool sent = services.tokens.sent;
      return CheckCard(
        key: const Key('check-push'),
        tone: missing
            ? CheckTone.bad
            : sent
            ? CheckTone.good
            : CheckTone.warning,
        title: tr.t('onboarding.push'),
        text: tr.t(
          sent
              ? 'onboarding.push.good'
              : !missing
              ? 'onboarding.push.sending'
              : services.tokens.token == null
              ? 'onboarding.push.none'
              : 'onboarding.push.unsent',
        ),
        actionLabel: !missing || !services.push.enabled
            ? null
            : tr.t('onboarding.push.again'),
        onAction: () => unawaited(services.tokens.resumed()),
      );
    },
  );

  /// The alarm rings as loud as the alarm clock does.
  Widget _volume(AppL10n tr, AlertStatus s, AlertPlatform phone) {
    final bool off = s.alarmVolume == 0;
    final bool low = !off && s.alarmVolume * 2 < s.alarmVolumeMax;
    return CheckCard(
      key: const Key('check-volume'),
      tone: off
          ? CheckTone.bad
          : low
          ? CheckTone.warning
          : CheckTone.good,
      title: tr.t('onboarding.volume'),
      text: tr.t(
        off
            ? 'onboarding.volume.off'
            : low
            ? 'onboarding.volume.low'
            : 'onboarding.volume.good',
      ),
      actionLabel: off || low ? tr.t('onboarding.openSettings') : null,
      onAction: () => unawaited(phone.openSoundSettings()),
    );
  }
}

/// One thing the alarm depends on. The tone is an icon and a word for the screen reader, never a colour alone.
class CheckCard extends StatelessWidget {
  const CheckCard({
    super.key,
    required this.tone,
    required this.title,
    required this.text,
    this.steps = const <String>[],
    this.note,
    this.actionLabel,
    this.onAction,
    this.secondKey,
    this.secondLabel,
    this.onSecond,
  });

  final CheckTone tone;
  final String title;
  final String text;
  final List<String> steps;
  final String? note;

  /// `null`: nothing to do.
  final String? actionLabel;
  final VoidCallback? onAction;
  final Key? secondKey;
  final String? secondLabel;
  final VoidCallback? onSecond;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final AppL10n tr = context.tr;
    final (IconData icon, Color color) = switch (tone) {
      CheckTone.good => (Icons.check_circle_outline, c.success),
      CheckTone.warning => (Icons.warning_amber_rounded, c.warning),
      CheckTone.bad => (Icons.error_outline, c.danger),
    };
    final TextStyle body = RzType.body.copyWith(color: c.fg);
    final TextStyle muted = RzType.body.copyWith(color: c.fgMuted);
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: c.surface,
          border: Border.all(color: c.line),
          borderRadius: BorderRadius.circular(RzRadius.card),
        ),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Icon(
                    icon,
                    color: color,
                    semanticLabel: tr.t('onboarding.tone.${tone.name}'),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Text(
                      title,
                      style: RzType.headline.copyWith(color: c.fg),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 8),
              Text(text, style: muted),
              for (final (int i, String step) in steps.indexed) ...<Widget>[
                const SizedBox(height: 8),
                Text('${i + 1}. $step', style: body),
              ],
              if (note != null) ...<Widget>[
                const SizedBox(height: 8),
                Text(note!, style: RzType.footnote.copyWith(color: c.fgMuted)),
              ],
              if (actionLabel != null) ...<Widget>[
                const SizedBox(height: 12),
                OutlinedButton(
                  onPressed: onAction,
                  child: Text(actionLabel!, textAlign: TextAlign.center),
                ),
              ],
              if (secondLabel != null) ...<Widget>[
                const SizedBox(height: 4),
                TextButton(
                  key: secondKey,
                  onPressed: onSecond,
                  style: TextButton.styleFrom(minimumSize: const Size(64, 48)),
                  child: Text(secondLabel!, textAlign: TextAlign.center),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}
