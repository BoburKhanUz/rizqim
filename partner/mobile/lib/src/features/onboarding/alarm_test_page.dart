import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/error_text.dart';
import '../../shell/notice.dart';
import '../../shell/store_time.dart';
import '../../shell/wait.dart';
import '../alert/alarm_desk.dart';
import '../alert/alarm_host.dart';
import 'turn_on.dart';

/// "Signalni sinash": the server sends a real push 15 seconds later, the person locks the phone and listens. What came
/// of it is read from the phone's journal, never assumed; "Eshitdim" goes to the server, whose answer makes the phone
/// "ready".
class AlarmTestPage extends StatefulWidget {
  const AlarmTestPage({super.key, this.tapped = false});

  /// Opened by the notification of a test: the last one that came is the one it is about.
  final bool tapped;

  @override
  State<AlarmTestPage> createState() => _AlarmTestPageState();
}

class _AlarmTestPageState extends State<AlarmTestPage> {
  /// So long after the server sent it a test that is not here did not come (its push lives 30 seconds).
  static const Duration _patience = Duration(seconds: 60);

  AlarmDesk? _desk;
  Timer? _poll;

  /// When the server sends the test; `null`: none was asked for on this page.
  DateTime? _sendAt;

  /// The tests this page is not about; `null`: not about any yet. A test of another day proves nothing of today.
  Set<int>? _before;
  bool _noDevice = false;
  bool _busy = false;
  PartnerException? _problem;

  /// The person heard it: the server's time of the confirmation.
  DateTime? _confirmedAt;
  bool _confirmed = false;

  PartnerData get _data => PartnerScope.of(context).data;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_desk != null) return;
    _desk = AlarmScope.of(context).desk;
    unawaited(_open());
  }

  Future<void> _open() async {
    await _desk!.look();
    if (!mounted || !widget.tapped || _before != null) return;
    final List<TestRing> all = _desk!.tests;
    setState(() {
      _before = <int>{for (final TestRing t in all.take(all.length - 1)) t.seq};
    });
  }

  @override
  void dispose() {
    _poll?.cancel();
    super.dispose();
  }

  /// The test this page is about: the one asked for here, or after a tap on its notification the last one that came.
  TestRing? get _ring {
    final Set<int>? before = _before;
    if (before == null) return null;
    for (final TestRing t in _desk!.tests.reversed) {
      if (!before.contains(t.seq)) return t;
    }
    return null;
  }

  Future<void> _start() async {
    setState(() {
      _busy = true;
      _problem = null;
      _noDevice = false;
    });
    try {
      await _desk!.look();
      final Set<int> before = <int>{
        for (final TestRing t in _desk!.tests) t.seq,
      };
      final AlarmTest test = await _data.alertSettings.test();
      if (!mounted) return;
      _before = before;
      _confirmed = false;
      _confirmedAt = null;
      if (test.devices == 0) {
        _noDevice = true;
        _sendAt = null;
      } else {
        _sendAt =
            test.sendAt ?? _data.clock.now().add(const Duration(seconds: 15));
        _poll?.cancel();
        _poll = Timer.periodic(const Duration(seconds: 2), (_) => _look());
      }
    } on PartnerException catch (e) {
      _problem = e;
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _look() async {
    await _desk!.look();
    if (mounted && (_ring != null || _isLate)) {
      _poll?.cancel();
      _poll = null;
      setState(() {});
    }
  }

  bool get _isLate {
    final DateTime? at = _sendAt;
    return at != null && _data.clock.now().isAfter(at.add(_patience));
  }

  Future<void> _heard() async {
    setState(() {
      _busy = true;
      _problem = null;
    });
    try {
      final DateTime? at = await _data.alertSettings.confirmHeard();
      _confirmed = true;
      _confirmedAt = at;
    } on PartnerException catch (e) {
      _problem = e;
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  /// Seconds left until the push goes out.
  Duration? _left() {
    final Duration? left = _sendAt?.difference(_data.clock.now());
    return left != null && left > Duration.zero ? left : null;
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    AlarmScope.of(context); // the desk's news come through it
    final bool canRing = _desk!.status.canRing || !_desk!.status.known;
    // "Did you hear it?" is asked only while it can ring here for sure: the answer makes the phone count as ready
    final bool sure = _desk!.status.known && _desk!.status.canRing;
    final TestRing? ring = _ring;
    final bool waiting = _sendAt != null && ring == null && !_isLate;
    return Scaffold(
      appBar: AppBar(title: Text(tr.t('onboarding.test'))),
      body: SafeArea(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            Expanded(
              child: SingleChildScrollView(
                padding: const EdgeInsets.fromLTRB(16, 16, 16, 12),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 12,
                  children: <Widget>[
                    if (!canRing)
                      Notice(
                        key: const Key('test-off'),
                        tone: NoticeTone.danger,
                        text: tr.t('onboarding.test.off'),
                        actionLabel: tr.t('onboarding.turnOn'),
                        onAction: () => unawaited(
                          turnAlarmOn(PartnerScope.of(context).alerts, _desk!),
                        ),
                      ),
                    if (_problem case final PartnerException e)
                      Notice(
                        key: const Key('test-problem'),
                        tone: NoticeTone.warning,
                        text: errorText(tr, e),
                      ),
                    if (_noDevice)
                      Notice(
                        key: const Key('test-no-device'),
                        tone: NoticeTone.danger,
                        text: tr.t('onboarding.test.noDevice'),
                      ),
                    if (_confirmed)
                      _done(tr)
                    else if (waiting)
                      _waiting(tr)
                    else if (ring != null)
                      if (sure || !_wasHeard(ring.outcome))
                        _result(tr, ring.outcome)
                      else
                        const SizedBox.shrink()
                    else if (_sendAt != null)
                      Notice(
                        key: const Key('test-late'),
                        tone: NoticeTone.danger,
                        text: tr.t('onboarding.test.late'),
                      )
                    else
                      for (final int i in <int>[1, 2, 3])
                        Text(
                          '$i. ${tr.t('onboarding.test.step$i')}',
                          style: RzType.body.copyWith(color: context.rz.fg),
                        ),
                  ],
                ),
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 8,
                children: _buttons(tr, ring, waiting, canRing, sure),
              ),
            ),
          ],
        ),
      ),
    );
  }

  static bool _wasHeard(TestOutcome outcome) =>
      outcome == TestOutcome.rang || outcome == TestOutcome.rangUnlocked;

  Widget _done(AppL10n tr) {
    final DateTime? at = _confirmedAt;
    return Notice(
      key: const Key('test-done'),
      text: at == null
          ? tr.t('onboarding.test.done')
          : tr.t('onboarding.test.doneAt', <String, Object?>{
              'time': momentLabel(
                tr,
                at,
                now: _data.clock.now(),
                timezone: _data.session.bootstrap?.timezone ?? 'Asia/Tashkent',
              ),
            }),
    );
  }

  Widget _waiting(AppL10n tr) => WaitBuilder(
    left: _left,
    builder: (BuildContext context, Duration? left) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        Icon(Icons.lock_outline, size: 48, color: context.rz.brand),
        const SizedBox(height: 12),
        Semantics(
          liveRegion: true,
          child: Text(
            tr.t('onboarding.test.lockNow'),
            key: const Key('test-lock-now'),
            textAlign: TextAlign.center,
            style: RzType.title.copyWith(color: context.rz.fg),
          ),
        ),
        const SizedBox(height: 8),
        Text(
          left == null
              ? tr.t('onboarding.test.coming')
              : tr.t('onboarding.test.in', <String, Object?>{
                  'time': waitLabel(left),
                }),
          textAlign: TextAlign.center,
          style: RzType.body.copyWith(color: context.rz.fgMuted),
        ),
      ],
    ),
  );

  Widget _result(AppL10n tr, TestOutcome outcome) => Notice(
    key: Key('test-${outcome.name}'),
    tone: switch (outcome) {
      TestOutcome.rang => NoticeTone.info,
      TestOutcome.inaudible || TestOutcome.blocked => NoticeTone.danger,
      _ => NoticeTone.warning,
    },
    text: tr.t('onboarding.result.${outcome.name}'),
  );

  List<Widget> _buttons(
    AppL10n tr,
    TestRing? ring,
    bool waiting,
    bool canRing,
    bool sure,
  ) {
    final TestOutcome? outcome = waiting || _confirmed ? null : ring?.outcome;
    if (_confirmed) {
      return <Widget>[
        FilledButton(
          key: const Key('test-close'),
          onPressed: () => Navigator.of(context).pop(),
          child: Text(tr.t('common.close')),
        ),
      ];
    }
    final VoidCallback? start = _busy || waiting || !canRing
        ? null
        : () => unawaited(_start());
    final Widget again = Text(
      tr.t(
        ring == null && _sendAt == null
            ? 'onboarding.test.start'
            : 'onboarding.test.again',
      ),
      textAlign: TextAlign.center,
    );
    final VoidCallback? heard = _busy ? null : () => unawaited(_heard());
    return <Widget>[
      if (sure && outcome == TestOutcome.rang) ...<Widget>[
        FilledButton(
          key: const Key('test-heard'),
          onPressed: heard,
          child: Text(tr.t('onboarding.test.heard')),
        ),
        OutlinedButton(
          key: const Key('test-start'),
          onPressed: start,
          child: Text(
            tr.t('onboarding.test.notHeard'),
            textAlign: TextAlign.center,
          ),
        ),
      ] else ...<Widget>[
        FilledButton(
          key: const Key('test-start'),
          onPressed: start,
          child: again,
        ),
        // A phone without a lock screen is never locked
        if (sure && outcome == TestOutcome.rangUnlocked)
          TextButton(
            key: const Key('test-heard'),
            onPressed: heard,
            style: TextButton.styleFrom(minimumSize: const Size(64, 48)),
            child: Text(
              tr.t('onboarding.test.heardUnlocked'),
              textAlign: TextAlign.center,
            ),
          ),
      ],
    ];
  }
}
