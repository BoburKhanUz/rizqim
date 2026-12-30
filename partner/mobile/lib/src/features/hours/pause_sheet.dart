import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/notice.dart';
import 'hours_words.dart';
import 'pause_bar.dart';

/// How long a branch is "Pauza". [branchId] `null`: the person says which branch first.
Future<void> showPauseSheet(BuildContext context, int? branchId) =>
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      showDragHandle: true,
      builder: (BuildContext context) => _PauseSheet(branchId),
    );

/// What the server offers (docs/PHASE8_PLAN.md 6.8).
const List<int> pauseMinutes = <int>[15, 30, 60, 120];

class _PauseSheet extends StatefulWidget {
  const _PauseSheet(this.branchId);

  final int? branchId;

  @override
  State<_PauseSheet> createState() => _PauseSheetState();
}

class _PauseSheetState extends State<_PauseSheet> {
  late int? _id = widget.branchId;
  late final StreamSubscription<void> _changes;
  bool _listening = false;
  bool _busy = false;
  PartnerException? _problem;

  /// The answer to this was lost: `true`: to be paused, `false`: to be open. Until the branch has been read.
  bool? _wanted;

  /// The pause that was there before the press, unless the same end was asked for: found again, nothing was done.
  DateTime? _before;

  /// It turned out that a change whose answer was lost was not made.
  bool _notDone = false;
  bool _lastPaused = true;

  BranchesRepository get _branches => PartnerScope.of(context).data.branches;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_listening) return;
    _listening = true;
    _changes = _branches.changes.listen((_) => _look());
  }

  @override
  void dispose() {
    unawaited(_changes.cancel());
    super.dispose();
  }

  void _look() {
    final bool? wanted = _wanted;
    final int? id = _id;
    if (!mounted || _busy || wanted == null || id == null) return;
    if (_branches.isUnsure(id)) return;
    _wanted = null;
    final StoreBranch? b = _branches.find(id);
    if (b?.isPaused == wanted && (!wanted || b?.pausedUntil != _before)) {
      _done(b);
    } else {
      setState(() {
        _problem = null;
        _notDone = true;
      });
    }
  }

  void _done(StoreBranch? now) {
    final String? closed = _lastPaused ? null : notOpenText(context.tr, now);
    if (closed != null) tellUnderScreen(ScaffoldMessenger.of(context), closed);
    final ModalRoute<Object?>? route = ModalRoute.of(context);
    if (route?.isCurrent ?? false) Navigator.of(context).pop();
  }

  Future<void> _send(
    Future<StoreBranch> Function() change, {
    required bool paused,
    DateTime? before,
  }) async {
    if (_busy) return;
    setState(() {
      _busy = true;
      _problem = null;
      _notDone = false;
      _wanted = null;
      _lastPaused = paused;
      _before = before;
    });
    final BranchesRepository branches = _branches;
    try {
      final StoreBranch now = await change();
      if (mounted) _done(now);
    } on PartnerException catch (e) {
      if (!mounted) return;
      _problem = e.failure == ApiFailure.sessionEnded ? null : e;
      if (branches.isUnsure(_id!)) _wanted = paused;
    } finally {
      if (mounted) {
        setState(() => _busy = false);
        _look();
      }
    }
  }

  @override
  Widget build(BuildContext context) => BranchesBuilder(
    builder:
        (
          BuildContext context,
          SessionRepository session,
          BranchesRepository branches,
        ) {
          final AppL10n tr = context.tr;
          final StoreBranch? b = branches.find(_id);
          final List<StoreBranch> shown = shownBranches(session, branches);
          return SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: <Widget>[
                Semantics(
                  header: true,
                  child: Text(
                    tr.t('hours.pause.title'),
                    style: RzType.title.copyWith(color: context.rz.fg),
                  ),
                ),
                const SizedBox(height: 4),
                if (_id == null)
                  ..._choose(tr, shown)
                else if (b == null)
                  Notice(
                    tone: NoticeTone.warning,
                    text: tr.t('hours.branchGone'),
                  )
                else
                  ..._of(tr, b, named: branches.all.length > 1),
              ],
            ),
          );
        },
  );

  List<Widget> _choose(AppL10n tr, List<StoreBranch> all) => <Widget>[
    Text(
      tr.t('hours.pause.which'),
      style: RzType.body.copyWith(color: context.rz.fgMuted),
    ),
    const SizedBox(height: 8),
    for (final StoreBranch b in all)
      if (b.knowsPause)
        ListTile(
          key: Key('pause-branch-${b.id}'),
          contentPadding: EdgeInsets.zero,
          minTileHeight: 56,
          title: Text(b.name, style: RzType.headline),
          subtitle: Text(tr.t('hours.state.${b.state.name}')),
          trailing: const Icon(Icons.chevron_right),
          onTap: () => setState(() => _id = b.id),
        ),
  ];

  List<Widget> _of(AppL10n tr, StoreBranch b, {required bool named}) {
    final RzColors c = context.rz;
    final PartnerData data = PartnerScope.of(context).data;
    final bool unsure = _branches.isUnsure(b.id);
    final bool closed = b.state == BranchState.closedByHand;
    return <Widget>[
      if (named) Text(b.name, style: RzType.headline.copyWith(color: c.fg)),
      Text(
        tr.t(closed ? 'hours.pause.closed' : 'hours.pause.text'),
        key: closed ? const Key('pause-closed') : null,
        style: RzType.body.copyWith(color: c.fgMuted),
      ),
      const SizedBox(height: 12),
      if (_problem != null || _notDone) ...<Widget>[
        Notice(
          key: const Key('pause-problem'),
          tone: NoticeTone.danger,
          text: _problem == null
              ? tr.t(
                  !_lastPaused
                      ? 'hours.pause.notOpened'
                      : b.isPaused
                      ? 'hours.pause.notChanged'
                      : 'hours.pause.notDone',
                )
              : changeErrorText(tr, _problem!),
          actionLabel: unsure ? tr.t('hours.check') : null,
          onAction: unsure ? () => unawaited(data.refresh()) : null,
        ),
        const SizedBox(height: 12),
      ],
      if (b.isPaused) ...<Widget>[
        PauseLeft(
          branch: b,
          style: RzType.title.copyWith(color: c.fg),
        ),
        const SizedBox(height: 12),
        FilledButton(
          key: const Key('pause-sheet-open'),
          onPressed: _busy
              ? null
              : () => unawaited(
                  _send(() => _branches.resume(b.id), paused: false),
                ),
          child: Text(tr.t('hours.pause.openNow')),
        ),
        const SizedBox(height: 16),
        Text(
          tr.t('hours.pause.change'),
          style: RzType.footnote.copyWith(color: c.fgMuted),
        ),
        const SizedBox(height: 8),
      ],
      if (!closed) _lengths(tr, b, data.clock.now()),
    ];
  }

  Widget _lengths(AppL10n tr, StoreBranch b, DateTime now) {
    Widget button(String key, String text, int? minutes) => OutlinedButton(
      key: Key('pause-$key'),
      onPressed: _busy
          ? null
          : () => unawaited(
              _send(
                () => _branches.pause(b.id, minutes: minutes),
                paused: true,
                // Until closing again is the same moment
                before:
                    minutes == null && b.pausedUntil == b.hours.closesAfter(now)
                    ? null
                    : b.pausedUntil,
              ),
            ),
      child: Text(text, textAlign: TextAlign.center),
    );
    final bool untilClose = !b.hours.isAllDay && !b.hours.isOutside(now);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: <Widget>[
        for (int i = 0; i < pauseMinutes.length; i += 2)
          IntrinsicHeight(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 8,
              children: <Widget>[
                for (final int m in pauseMinutes.sublist(i, i + 2))
                  Expanded(
                    child: button(
                      '$m',
                      m < 60
                          ? tr.t('hours.minutes', <String, Object?>{'n': m})
                          : tr.t('hours.hours', <String, Object?>{
                              'n': m ~/ 60,
                            }),
                      m,
                    ),
                  ),
              ],
            ),
          ),
        if (untilClose)
          button(
            'close',
            tr.t('hours.pause.untilClose', <String, Object?>{
              'time': b.hours.close,
            }),
            null,
          ),
      ],
    );
  }
}
