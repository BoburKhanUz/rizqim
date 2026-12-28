import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';

import '../features/field_test/routes.dart';
import '../features/login/login_page.dart';
import '../l10n/l10n.dart';
import '../services.dart';
import 'message_page.dart';
import 'session_builder.dart';
import 'session_link.dart';
import 'shell_page.dart';
import 'sign_out.dart';
import 'wait.dart';

/// The first route of the app: what is on it follows the session (`data.session.stage`). It also ties the phone to the
/// session: the app going to the background and back, the push token ([SessionLink]), the open screens of a session
/// that is over.
class ShellGate extends StatefulWidget {
  const ShellGate({super.key});

  @override
  State<ShellGate> createState() => _ShellGateState();
}

class _ShellGateState extends State<ShellGate> {
  late final AppLifecycleListener _lifecycle;
  SessionLink? _link;
  late PartnerServices _services;

  @override
  void initState() {
    super.initState();
    _lifecycle = AppLifecycleListener(onStateChange: _lifecycleChanged);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_link != null) return;
    _services = PartnerScope.of(context);
    _link = SessionLink(_services, ended: _close);
    unawaited(_link!.start());
  }

  @override
  void dispose() {
    _lifecycle.dispose();
    _link?.dispose();
    super.dispose();
  }

  void _lifecycleChanged(AppLifecycleState state) {
    // "inactive" is still on the screen (a system dialog, the notification shade)
    _services.data.setForeground(
      state == AppLifecycleState.resumed || state == AppLifecycleState.inactive,
    );
    if (state == AppLifecycleState.resumed) _link!.resumed();
  }

  /// Screens and dialogs above the shell show the store of whoever left. The field test has its own sign-in and stays.
  void _close() {
    if (!mounted) return;
    Navigator.of(context).popUntil(
      (Route<Object?> r) => r.isFirst || r.settings.name == fieldTestRoute,
    );
    _services.tab.value = PartnerServices.homeTab;
  }

  @override
  Widget build(BuildContext context) => ValueListenableBuilder<bool>(
    valueListenable: _link!.started,
    builder: (BuildContext context, bool started, Widget? _) => !started
        ? const _Busy()
        : SessionBuilder(
            builder: (BuildContext context, SessionRepository session) =>
                switch (session.stage) {
                  SessionStage.signedOut => const LoginPage(),
                  SessionStage.starting when session.problem == null =>
                    const _Busy(textKey: 'common.starting'),
                  SessionStage.starting => _Problem(session.problem!),
                  SessionStage.refused => _Refused(session.refusal!),
                  SessionStage.ready => const ShellPage(),
                },
          ),
  );
}

/// Signed in, and the store did not come: no connection, too many requests, a server that failed.
class _Problem extends StatelessWidget {
  const _Problem(this.problem);

  final PartnerException problem;

  @override
  Widget build(BuildContext context) {
    final (IconData icon, String key) = switch (problem.failure) {
      ApiFailure.network => (Icons.wifi_off_rounded, 'login.noConnection'),
      ApiFailure.rateLimited => (Icons.hourglass_top, 'login.tooManyReads'),
      ApiFailure.unexpected => (Icons.wifi_lock, 'login.wifiPage'),
      ApiFailure.refused => (Icons.cloud_off_outlined, 'login.serverError'),
      _ => (Icons.cloud_off_outlined, 'login.serverFailed'),
    };
    return _Blocked(
      icon: icon,
      title: context.tr.t('$key.title'),
      text: context.tr.t('$key.text', <String, Object?>{
        'code': problem.statusCode ?? '',
      }),
      problem: problem,
    );
  }
}

/// The server does not let this account in.
class _Refused extends StatelessWidget {
  const _Refused(this.refusal);

  final PartnerException refusal;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final (IconData icon, String title, String text) = switch (refusal.reason) {
      PartnerRefusal.roleNotSupported => (
        Icons.badge_outlined,
        tr.t('login.role.title'),
        tr.t('login.role.text'),
      ),
      PartnerRefusal.partnerAppOff => (
        Icons.store_mall_directory_outlined,
        tr.t('login.appOff.title'),
        tr.t('login.appOff.text'),
      ),
      _ => (
        Icons.block,
        tr.t('login.refused.title'),
        tr.reason(
          refusal.reasonCode,
          fallback: refusal.message.isEmpty
              ? tr.t('common.serverFailed')
              : refusal.message,
        ),
      ),
    };
    return _Blocked(icon: icon, title: title, text: text);
  }
}

/// A whole screen instead of the shell: what is the matter, "check again", and the way out to another number.
class _Blocked extends StatefulWidget {
  const _Blocked({
    required this.icon,
    required this.title,
    required this.text,
    this.problem,
  });

  final IconData icon;
  final String title;
  final String text;

  /// Its `retryAfter` is waited for.
  final PartnerException? problem;

  @override
  State<_Blocked> createState() => _BlockedState();
}

class _BlockedState extends State<_Blocked> {
  bool _busy = false;
  DateTime? _until;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_until == null) _wait();
  }

  @override
  void didUpdateWidget(_Blocked old) {
    super.didUpdateWidget(old);
    if (!identical(old.problem, widget.problem)) _wait();
  }

  void _wait() {
    final PartnerException? e = widget.problem;
    _until = e?.failure == ApiFailure.rateLimited
        ? PartnerScope.of(context).data.clock
              .now()
              .add(e!.retryAfter ?? const Duration(minutes: 1))
        : null;
  }

  Duration? _left() {
    final Duration? left = _until?.difference(
      PartnerScope.of(context).data.clock.now(),
    );
    return left != null && left > Duration.zero ? left : null;
  }

  Future<void> _recheck() async {
    setState(() => _busy = true);
    await PartnerScope.of(context).data.refresh();
    if (mounted) setState(() => _busy = false);
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    return WaitBuilder(
      left: _left,
      builder: (BuildContext context, Duration? left) => MessagePage(
        icon: widget.icon,
        title: widget.title,
        text: widget.text,
        primary: MessageAction(
          key: const Key('blocked-retry'),
          label: _busy
              ? tr.t('common.checking')
              : left == null
              ? tr.t('common.recheck')
              : tr.t('common.wait', <String, Object?>{'time': waitLabel(left)}),
          onPressed: _busy || left != null ? null : _recheck,
        ),
        secondary: MessageAction(
          key: const Key('blocked-sign-out'),
          label: tr.t('login.otherNumber'),
          onPressed: () => unawaited(signOutHere(PartnerScope.of(context))),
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
          CircularProgressIndicator(
            semanticsLabel: textKey == null
                ? context.tr.t('common.checking')
                : null,
          ),
          if (textKey != null) ...<Widget>[
            const SizedBox(height: 16),
            Text(context.tr.t(textKey!), textAlign: TextAlign.center),
          ],
        ],
      ),
    ),
  );
}
