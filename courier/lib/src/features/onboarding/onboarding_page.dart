import 'dart:async';

import 'package:flutter/material.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../platform/courier_platform.dart';
import '../../platform/location_shift.dart';
import '../../platform/offer_readiness.dart';
import '../../platform/permission_flow.dart';
import 'offer_signal_card.dart';
import 'routes.dart';

/// Explains each permission before the system asks for it: what it is for, and what works without it. Nothing is
/// asked before a tap, and "Continue" is always there: no permission is a condition for going on.
///
/// The states are read again when the app comes back to the screen (from the system settings).
class OnboardingPage extends StatefulWidget {
  const OnboardingPage({super.key, this.onDone});

  /// "Continue" was pressed. By default the page closes itself.
  final VoidCallback? onDone;

  @override
  State<OnboardingPage> createState() => _OnboardingPageState();
}

class _OnboardingPageState extends State<OnboardingPage> {
  late final AppLifecycleListener _lifecycle;
  CourierPlatform? _platform;
  OfferReadiness? _readiness;
  PermissionKind? _busy;

  @override
  void initState() {
    super.initState();
    _lifecycle = AppLifecycleListener(onResume: () => unawaited(_refresh()));
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final CourierPlatform platform = PlatformScope.of(context);
    if (platform == _platform) return;
    _platform = platform;
    unawaited(_refresh());
  }

  @override
  void dispose() {
    _lifecycle.dispose();
    super.dispose();
  }

  Future<void> _refresh() async {
    await _platform!.permissions.refresh();
    await _checkSignal();
  }

  Future<void> _checkSignal() async {
    final OfferReadiness readiness = await _platform!.offers.check();
    if (mounted) setState(() => _readiness = readiness);
  }

  Future<void> _act(PermissionKind kind) async {
    if (_busy != null) return;
    setState(() => _busy = kind);
    final PermissionFlow flow = _platform!.permissions;
    var done = true;
    if (kind == PermissionKind.location &&
        flow.action(kind) == PermissionAction.ask &&
        ShiftLocation.of(context).tracked) {
      // A store that follows its couriers: the whole explanation goes right before the system's question
      await Navigator.of(context).pushNamed<Object?>(locationRoute);
    } else {
      done = await flow.act(kind);
    }
    if (!mounted) return;
    setState(() => _busy = null);
    if (!done) _settingsFailed();
    await _checkSignal();
  }

  Future<void> _fix(OfferProblem problem) async {
    final bool opened = await _platform!.offers.openFix(problem);
    if (mounted && !opened) _settingsFailed();
  }

  void _settingsFailed() => ScaffoldMessenger.of(context).showSnackBar(
    SnackBar(content: Text(context.tr.t('onboarding.settingsFailed'))),
  );

  Future<void> _done() async {
    await _platform!.permissions.markSeen();
    if (!mounted) return;
    final VoidCallback? done = widget.onDone;
    if (done != null) return done();
    await Navigator.of(context).maybePop();
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final PermissionFlow flow = _platform!.permissions;
    return PopScope(
      onPopInvokedWithResult: (bool didPop, Object? _) {
        // the back button closes it as well: seen
        if (didPop) unawaited(flow.markSeen());
      },
      child: Scaffold(
        appBar: AppBar(title: Text(tr.t('onboarding.title'))),
        body: SafeArea(
          child: Column(
            children: <Widget>[
              Expanded(
                child: ListenableBuilder(
                  listenable: flow,
                  builder: (BuildContext context, Widget? _) => flow.loaded
                      ? _content(context, flow)
                      : const Center(child: CircularProgressIndicator()),
                ),
              ),
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 16),
                // outlined: while something is missing, the way to grant it is the main action
                child: SizedBox(
                  width: double.infinity,
                  child: OutlinedButton(
                    key: const Key('onboarding-done'),
                    onPressed: _done,
                    child: Text(
                      tr.t('onboarding.done'),
                      textAlign: TextAlign.center,
                    ),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _content(BuildContext context, PermissionFlow flow) {
    final OfferReadiness? readiness = _readiness;
    final bool notificationsOn =
        flow.action(PermissionKind.notifications) == PermissionAction.none;
    return SingleChildScrollView(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          Text(
            context.tr.t(
              flow.withLocation ? 'onboarding.intro' : 'onboarding.intro.fleet',
            ),
            style: RzType.body.copyWith(color: context.rz.fgMuted),
          ),
          for (final PermissionKind kind in flow.kinds) ...<Widget>[
            const SizedBox(height: 12),
            _PermissionCard(
              kind: kind,
              phase: flow.phase(kind),
              action: flow.action(kind),
              onAct: _busy == null ? () => _act(kind) : null,
              fleet: !flow.withLocation,
            ),
            // while notifications are off, their own card says so
            if (kind == PermissionKind.notifications &&
                notificationsOn &&
                readiness != null &&
                OfferSignalCard.needed(readiness)) ...<Widget>[
              const SizedBox(height: 12),
              OfferSignalCard(
                key: const Key('onboarding-signal'),
                readiness: readiness,
                onFix: _fix,
              ),
            ],
          ],
          if (ShiftLocation.of(context).tracked) ...<Widget>[
            const SizedBox(height: 12),
            TextButton(
              key: const Key('onboarding-phone'),
              onPressed: () =>
                  Navigator.of(context).pushNamed<Object?>(phoneRoute),
              style: TextButton.styleFrom(minimumSize: const Size(64, 48)),
              child: Text(
                context.tr.t('onboarding.phone.title'),
                textAlign: TextAlign.center,
              ),
            ),
          ],
        ],
      ),
    );
  }
}

class _PermissionCard extends StatelessWidget {
  const _PermissionCard({
    required this.kind,
    required this.phase,
    required this.action,
    required this.onAct,
    this.fleet = false,
  });

  final PermissionKind kind;
  final PermissionPhase phase;
  final PermissionAction action;
  final VoidCallback? onAct;

  /// For RIZQIM's own courier, who is always offered orders first.
  final bool fleet;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final String id = 'onboarding-${kind.name}';
    final String text = 'onboarding.${kind.name}';
    final bool granted = action == PermissionAction.none;
    return Card(
      key: Key(id),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Icon(switch (kind) {
                  PermissionKind.notifications =>
                    Icons.notifications_active_outlined,
                  PermissionKind.location => Icons.location_on_outlined,
                  PermissionKind.battery => Icons.battery_alert_outlined,
                }, color: c.brand),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: <Widget>[
                      Text(tr.t('$text.title'), style: RzType.headline),
                      const SizedBox(height: 6),
                      _status(tr, c),
                    ],
                  ),
                ),
              ],
            ),
            if (!granted) ...<Widget>[
              const SizedBox(height: 12),
              Text(tr.t('$text.why'), key: Key('$id-why'), style: RzType.body),
              const SizedBox(height: 8),
              Text(
                tr.t(
                  fleet && kind == PermissionKind.notifications
                      ? '$text.without.fleet'
                      : '$text.without',
                ),
                key: Key('$id-without'),
                style: RzType.body.copyWith(color: c.fgMuted),
              ),
              if (kind == PermissionKind.location &&
                  action == PermissionAction.ask) ...<Widget>[
                const SizedBox(height: 8),
                Text(
                  tr.t('onboarding.location.dialog'),
                  key: const Key('onboarding-location-dialog'),
                  style: RzType.body,
                ),
              ],
              if (action == PermissionAction.settings) ...<Widget>[
                const SizedBox(height: 8),
                Text(
                  tr.t('$text.how'),
                  key: Key('$id-how'),
                  style: RzType.body,
                ),
              ],
              const SizedBox(height: 12),
              FilledButton(
                key: Key('$id-act'),
                onPressed: onAct,
                child: Text(
                  tr.t(
                    action == PermissionAction.settings
                        ? 'onboarding.settings'
                        : 'onboarding.ask',
                  ),
                  textAlign: TextAlign.center,
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }

  /// The state in words and with an icon, never by colour alone.
  Widget _status(AppL10n tr, RzColors c) {
    final (IconData icon, Color back, Color front) = switch (phase) {
      PermissionPhase.notAsked when kind == PermissionKind.battery => (
        Icons.warning_amber,
        c.warningSoft,
        c.warningSoftFg,
      ),
      PermissionPhase.granted => (
        Icons.check_circle_outline,
        c.successSoft,
        c.successSoftFg,
      ),
      PermissionPhase.notAsked => (
        Icons.help_outline,
        c.infoSoft,
        c.infoSoftFg,
      ),
      PermissionPhase.revoked => (
        Icons.error_outline,
        c.dangerSoft,
        c.dangerSoftFg,
      ),
      _ => (Icons.warning_amber, c.warningSoft, c.warningSoftFg),
    };
    // the battery exception is not a permission: it is only on or off
    final String label = kind == PermissionKind.battery
        ? (phase == PermissionPhase.granted ? 'unlimited' : 'limited')
        : phase.name;
    return DecoratedBox(
      decoration: BoxDecoration(
        color: back,
        borderRadius: BorderRadius.circular(RzRadius.control),
      ),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: <Widget>[
            Icon(icon, size: 16, color: front),
            const SizedBox(width: 6),
            Flexible(
              child: Text(
                tr.t('onboarding.phase.$label'),
                style: RzType.footnote.copyWith(color: front),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
