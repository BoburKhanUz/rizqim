import 'dart:async';

import 'package:courier_data/courier_data.dart';
import 'package:flutter/material.dart';

import '../features/login/login_page.dart';
import '../features/onboarding/routes.dart';
import '../features/orders/work_widgets.dart';
import '../l10n/l10n.dart';
import '../platform/courier_platform.dart';
import '../platform/location_shift.dart';
import '../platform/push_payload.dart';
import '../services.dart';
import 'message_page.dart';
import 'navigation.dart';
import 'session_controller.dart';
import 'shell_page.dart';
import 'update_page.dart';
import 'wait.dart';

/// The first route of the app: what is shown follows [SessionController.phase]. While a courier is at work it also
/// connects the phone to the store: the app going to the background and back, pushes and their taps, notifications of
/// deliveries that ended, the permission explanations.
class ShellGate extends StatefulWidget {
  const ShellGate({super.key});

  @override
  State<ShellGate> createState() => _ShellGateState();
}

class _ShellGateState extends State<ShellGate> {
  late final AppLifecycleListener _lifecycle;
  SessionController? _session;
  late CourierPlatform _platform;
  late ShiftLocation _location;
  final List<StreamSubscription<TaskPush>> _pushes =
      <StreamSubscription<TaskPush>>[];
  bool _atWork = false;
  bool _onboarding = false;

  /// A RIZQIM courier who is not approved yet: nothing is explained or opened before that.
  bool _awaits = false;
  Set<String> _known = <String>{};

  @override
  void initState() {
    super.initState();
    _lifecycle = AppLifecycleListener(onStateChange: _lifecycleChanged);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_session != null) return;
    _platform = PlatformScope.of(context);
    _platform.permissions.addListener(_explainPermissions);
    final SessionController session = CourierScope.of(context).session;
    _session = session;
    session.addListener(_changed);
    // Before the session: a service left from a shift that is over is stopped as soon as that is known
    _location = ShiftLocation.of(context)..start();
    session.start().ignore();
    _changed();
  }

  @override
  void dispose() {
    _lifecycle.dispose();
    _session?.removeListener(_changed);
    if (_session != null) {
      _platform.permissions.removeListener(_explainPermissions);
      _location.stop();
    }
    _stopListening();
    super.dispose();
  }

  void _lifecycleChanged(AppLifecycleState state) {
    final SessionController session = _session!;
    // "inactive" is still on the screen (a system dialog, the notification shade)
    final bool front =
        state == AppLifecycleState.resumed ||
        state == AppLifecycleState.inactive;
    session.store?.setForeground(front);
    if (state != AppLifecycleState.resumed) return;
    if (_atWork) unawaited(_clearEnded());
    if (session.phase == SessionPhase.blocked &&
        session.problem?.failure == ApiFailure.network) {
      unawaited(session.retry());
    }
  }

  /// Not approved yet, or blocked: one page and no work.
  bool get _shut =>
      _session!.store!.awaitsApproval ||
      _session!.accountBlocked ||
      _session!.blockedUnsure;

  void _changed() {
    final bool atWork = _session!.phase == SessionPhase.active;
    if (atWork != _atWork) {
      _atWork = atWork;
      atWork ? _begin() : _finish();
    }
    if (!_atWork) return;
    _forgetEnded();
    final bool awaited = _awaits;
    _awaits = _shut;
    if (awaited && !_awaits) unawaited(_explainPermissions());
  }

  // --- a courier is at work ----------------------------------------------------------------------------------------

  void _begin() {
    _known = <String>{};
    final CourierStore store = _session!.store!;
    _awaits = _shut;
    _platform.permissions.withLocation = !store.isFleet;
    _pushes
      ..add(_platform.push.events.listen(_tell))
      ..add(_platform.push.taps.listen(_open));
    // After the frame that shows the shell: a route is opened above it
    WidgetsBinding.instance.addPostFrameCallback((Duration _) {
      if (!mounted || !_atWork) return;
      final TaskPush? tap = _platform.push.takePendingTap();
      if (tap != null) _open(tap);
      _explainPermissions();
    });
    WidgetsBinding.instance.ensureVisualUpdate();
    unawaited(_clearEnded());
  }

  void _finish() {
    _stopListening();
    // A tap nobody has seen was about the work of the courier who left
    _platform.push.takePendingTap();
    if (!mounted) return;
    // Pushed screens and dialogs show the work of the courier who left
    Navigator.of(context).popUntil((Route<Object?> r) => r.isFirst);
    CourierScope.of(context).tab.value = CourierServices.homeTab;
  }

  void _stopListening() {
    for (final StreamSubscription<TaskPush> s in _pushes) {
      unawaited(s.cancel());
    }
    _pushes.clear();
  }

  void _tell(TaskPush push) => _session!.store?.onPush(push.event);

  void _open(TaskPush push) {
    _tell(push);
    if (mounted && _atWork && !_awaits) openPush(context, push);
  }

  /// Notifications of deliveries the server no longer lists: what the push library showed while the app was closed.
  /// The list is read inside, so that an offer which arrives meanwhile keeps its notification.
  Future<void> _clearEnded() => _platform.push.clearEnded(() async {
    final CourierStore store = _session!.store!;
    final CourierOwner? owner = store.owner;
    await store.refresh();
    if (owner == null || store.owner != owner || store.refreshError != null) {
      return null;
    }
    return <String>{for (final Delivery d in store.deliveries) d.uuid};
  });

  /// A delivery left the list while the app was running: its notification goes with it.
  void _forgetEnded() {
    final Set<String> now = <String>{
      for (final Delivery d in _session!.store!.deliveries) d.uuid,
    };
    for (final String gone in _known.difference(now)) {
      unawaited(_platform.push.clearDelivery(gone));
    }
    _known = now;
  }

  Future<void> _explainPermissions() async {
    if (!mounted ||
        !_atWork ||
        _awaits ||
        _onboarding ||
        !_platform.permissions.loaded ||
        !_platform.permissions.shouldShow ||
        _session!.updateBlocks) {
      return;
    }
    _onboarding = true;
    await Navigator.of(context).pushNamed<Object?>(onboardingRoute);
    _onboarding = false;
  }

  // --- what is on the screen ---------------------------------------------------------------------------------------

  @override
  Widget build(BuildContext context) => ListenableBuilder(
    listenable: _session!,
    builder: (BuildContext context, Widget? _) {
      final SessionController session = _session!;
      return switch (session.phase) {
        SessionPhase.starting => const _Busy(),
        SessionPhase.checking => const _Busy(textKey: 'login.checking'),
        SessionPhase.leaving => const _Busy(textKey: 'login.leaving'),
        _ when session.accountBlocked => _accountBlocked(context, session),
        SessionPhase.signedOut => const LoginPage(),
        SessionPhase.storageFailed => _storageFailed(context, session),
        SessionPhase.blocked => _blocked(context, session),
        SessionPhase.active =>
          session.updateBlocks
              ? UpdatePage(
                  update: session.update!,
                  onRecheck: () => session.store!.refresh(unconditional: true),
                  onSignOut: session.signOut,
                )
              : session.store!.awaitsApproval
              ? _notApproved(context, session)
              : session.blockedUnsure && session.store!.refreshError == null
              ? const _Busy(textKey: 'login.checking')
              : const ShellPage(),
      };
    },
  );

  Widget _accountBlocked(BuildContext context, SessionController session) {
    final List<QueuedAction> unread = session.unreadRefusals;
    // What became of their last work, before the page that ends it
    if (unread.isNotEmpty) {
      return Scaffold(
        body: SafeArea(
          child: ListView(
            padding: const EdgeInsets.all(12),
            children: <Widget>[
              for (final QueuedAction a in unread)
                Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: IssueNotice(a),
                ),
            ],
          ),
        ),
      );
    }
    return MessagePage(
      icon: Icons.block,
      title: context.tr.t('login.fleetBlocked.title'),
      text: context.tr.t('login.fleetBlocked.text'),
      primary: MessageAction(
        key: const Key('account-blocked-leave'),
        label: context.tr.t('login.otherNumber'),
        onPressed: () => unawaited(session.leaveBlocked()),
      ),
    );
  }

  Widget _notApproved(BuildContext context, SessionController session) {
    final AppL10n tr = context.tr;
    final CourierStore store = session.store!;
    final CourierApiException? said = store.refreshError;
    return MessagePage(
      icon: Icons.hourglass_top,
      title: tr.t('login.role.fleet_courier'),
      text: said != null && said.message.isNotEmpty
          ? said.message
          : tr.t('reason.fleet_not_approved'),
      primary: MessageAction(
        key: const Key('approval-retry'),
        label: tr.t('common.recheck'),
        onPressed: () => unawaited(store.refresh(unconditional: true)),
      ),
      secondary: MessageAction(
        key: const Key('approval-sign-out'),
        label: tr.t('login.otherNumber'),
        onPressed: session.signOut,
      ),
    );
  }

  Widget _storageFailed(BuildContext context, SessionController session) {
    final AppL10n tr = context.tr;
    final bool inUse = session.storageInUse;
    return MessagePage(
      icon: inUse ? Icons.filter_none : Icons.sd_card_alert_outlined,
      title: tr.t(
        inUse ? 'common.storage.inUse.title' : 'common.storage.title',
      ),
      text: tr.t(switch (session) {
        _ when inUse => 'common.storage.inUse',
        SessionController(canSignInAnew: true) => 'common.storage.tokens',
        _ => 'common.storage.text',
      }),
      primary: MessageAction(
        key: const Key('storage-retry'),
        label: tr.t('common.retry'),
        onPressed: session.retry,
      ),
      secondary: session.canSignInAnew
          ? MessageAction(
              key: const Key('storage-sign-in'),
              label: tr.t('common.signInAgain'),
              onPressed: session.signInAnew,
            )
          : null,
    );
  }

  Widget _blocked(BuildContext context, SessionController session) {
    final UpdateInfo? update = session.update;
    if (update != null) {
      return UpdatePage(
        update: update,
        onRecheck: session.retry,
        onSignOut: session.signOut,
      );
    }
    final AppL10n tr = context.tr;
    final CourierApiException problem = session.problem!;
    final (IconData icon, String key) = switch (problem.reason) {
      RefusalReason.notCourier => (Icons.badge_outlined, 'login.notCourier'),
      RefusalReason.courierAppOff => (
        Icons.store_mall_directory_outlined,
        'login.appOff',
      ),
      _ => switch (problem.failure) {
        ApiFailure.network => (Icons.wifi_off_rounded, 'login.noConnection'),
        ApiFailure.rateLimited => (Icons.hourglass_top, 'login.tooMany'),
        _ => (Icons.cloud_off_outlined, 'login.serverFailed'),
      },
    };
    return WaitBuilder(
      left: () => session.retryWait,
      builder: (BuildContext context, Duration? left) => MessagePage(
        icon: icon,
        title: tr.t('$key.title'),
        text: tr.t('$key.text'),
        primary: MessageAction(
          key: const Key('blocked-retry'),
          label: left == null
              ? tr.t('common.recheck')
              : tr.t('common.wait', <String, Object?>{'time': waitLabel(left)}),
          onPressed: left == null ? session.retry : null,
        ),
        secondary: MessageAction(
          key: const Key('blocked-sign-out'),
          label: tr.t('login.otherNumber'),
          onPressed: session.signOut,
        ),
      ),
    );
  }
}

class _Busy extends StatelessWidget {
  const _Busy({this.textKey});

  final String? textKey;

  @override
  Widget build(BuildContext context) => Scaffold(
    body: Center(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: <Widget>[
          const CircularProgressIndicator(),
          if (textKey != null) ...<Widget>[
            const SizedBox(height: 16),
            Text(context.tr.t(textKey!), textAlign: TextAlign.center),
          ],
        ],
      ),
    ),
  );
}
