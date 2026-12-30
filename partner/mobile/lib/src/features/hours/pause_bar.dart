import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/session_builder.dart';
import '../../shell/store_time.dart';
import '../orders/order_widgets.dart' show TimeBuilder, isTight;
import 'hours_words.dart';
import 'pause_sheet.dart';

/// Rebuilds with every change of the session and of the branches.
class BranchesBuilder extends StatelessWidget {
  const BranchesBuilder({super.key, required this.builder});

  final Widget Function(
    BuildContext context,
    SessionRepository session,
    BranchesRepository branches,
  )
  builder;

  @override
  Widget build(BuildContext context) {
    final BranchesRepository branches = PartnerScope.of(context).data.branches;
    return SessionBuilder(
      builder: (BuildContext context, SessionRepository session) =>
          StreamBuilder<void>(
            stream: branches.changes,
            builder: (BuildContext context, _) =>
                builder(context, session, branches),
          ),
    );
  }
}

/// The branches the shell shows now: the chosen one, or all.
List<StoreBranch> shownBranches(
  SessionRepository session,
  BranchesRepository branches,
) => <StoreBranch>[
  for (final StoreBranch b in branches.all)
    if (session.branchId == null || b.id == session.branchId) b,
];

bool _mayPause(SessionRepository session) =>
    session.can(PartnerPermission.branchesManage) &&
    session.update != UpdateNeed.required;

/// "Pauza" in the title bar, beside every section: one press from the orders. Not there for who may not, and in a store
/// whose server knows no pauses.
class PauseAction extends StatelessWidget {
  const PauseAction({super.key});

  @override
  Widget build(BuildContext context) => BranchesBuilder(
    builder:
        (
          BuildContext context,
          SessionRepository session,
          BranchesRepository branches,
        ) {
          final List<StoreBranch> shown = shownBranches(session, branches);
          if (!_mayPause(session) ||
              !shown.any((StoreBranch b) => b.knowsPause)) {
            return const SizedBox.shrink();
          }
          final AppL10n tr = context.tr;
          final bool paused = shown.any((StoreBranch b) => b.isPaused);
          // As the bar does with its title
          return MediaQuery.withClampedTextScaling(
            maxScaleFactor: 1.34,
            child: TextButton.icon(
              key: const Key('pause-button'),
              style: TextButton.styleFrom(
                foregroundColor: paused
                    ? context.rz.warningSoftFg
                    : context.rz.fg,
                backgroundColor: paused ? context.rz.warningSoft : null,
                minimumSize: const Size(48, 48),
                padding: const EdgeInsets.symmetric(horizontal: 10),
                textStyle: RzType.headline,
              ),
              onPressed: () => unawaited(
                showPauseSheet(
                  context,
                  shown.length == 1 ? shown.single.id : null,
                ),
              ),
              icon: const Icon(Icons.pause_circle_outline),
              label: Text(tr.t('hours.pause')),
            ),
          );
        },
  );
}

/// The line over the sections while a branch is paused: what is left by the server's time, and "Ochish".
class PauseStrip extends StatelessWidget {
  const PauseStrip({super.key});

  @override
  Widget build(BuildContext context) => BranchesBuilder(
    builder:
        (
          BuildContext context,
          SessionRepository session,
          BranchesRepository branches,
        ) {
          final List<StoreBranch> shown = <StoreBranch>[
            for (final StoreBranch b in shownBranches(session, branches))
              if (b.isPaused || branches.isUnsure(b.id)) b,
          ];
          if (shown.isEmpty) return const SizedBox.shrink();
          // A line each would push the orders off a small screen
          if (shown.length > 1) {
            return _ManyPaused(
              key: const Key('pause-strip'),
              branches: shown,
              mayOpen: _mayPause(session),
            );
          }
          return Column(
            key: const Key('pause-strip'),
            mainAxisSize: MainAxisSize.min,
            children: <Widget>[
              for (final StoreBranch b in shown)
                _PausedLine(
                  key: ValueKey<int>(b.id),
                  branch: b,
                  // A person of one branch knows which one it is
                  named: branches.all.length > 1,
                  mayOpen: _mayPause(session),
                ),
            ],
          );
        },
  );
}

/// "Pauza: Chilonzor (13:24), Yunusobod (15:00)" and the way to choose one of them.
class _ManyPaused extends StatelessWidget {
  const _ManyPaused({super.key, required this.branches, required this.mayOpen});

  final List<StoreBranch> branches;
  final bool mayOpen;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final PartnerData data = PartnerScope.of(context).data;
    final DateTime now = data.clock.now();
    final String names = <String>[
      for (final StoreBranch b in branches)
        '${b.name} (${data.branches.isUnsure(b.id) || b.pausedUntil == null ? tr.t('hours.pause.unknown') : momentLabel(tr, b.pausedUntil!, now: now, timezone: b.hours.timezone)})',
    ].join(', ');
    return ColoredBox(
      color: c.warningSoft,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 4, 8, 4),
        child: Row(
          children: <Widget>[
            Icon(Icons.pause_circle_filled, color: c.warningSoftFg, size: 22),
            const SizedBox(width: 10),
            Expanded(
              child: Padding(
                key: const Key('pause-many'),
                padding: const EdgeInsets.symmetric(vertical: 6),
                child: Semantics(
                  liveRegion: true,
                  child: Text(
                    '${tr.t('hours.pause')}: $names',
                    maxLines: 4,
                    overflow: TextOverflow.ellipsis,
                    style: RzType.body.copyWith(color: c.warningSoftFg),
                  ),
                ),
              ),
            ),
            if (mayOpen) ...<Widget>[
              const SizedBox(width: 8),
              TextButton(
                key: const Key('pause-choose'),
                style: TextButton.styleFrom(
                  foregroundColor: c.warningSoftFg,
                  minimumSize: const Size(64, 48),
                  textStyle: RzType.headline,
                ),
                onPressed: () => unawaited(showPauseSheet(context, null)),
                child: Text(tr.t('hours.pause.choose')),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

class _PausedLine extends StatefulWidget {
  const _PausedLine({
    super.key,
    required this.branch,
    required this.named,
    required this.mayOpen,
  });

  final StoreBranch branch;
  final bool named;
  final bool mayOpen;

  @override
  State<_PausedLine> createState() => _PausedLineState();
}

class _PausedLineState extends State<_PausedLine> {
  bool _busy = false;

  Future<void> _open() async {
    if (_busy) return;
    setState(() => _busy = true);
    final ScaffoldMessengerState messenger = ScaffoldMessenger.of(context);
    final AppL10n tr = context.tr;
    try {
      final StoreBranch now = await PartnerScope.of(context).data.branches
          .resume(widget.branch.id);
      final String? closed = notOpenText(tr, now);
      if (closed != null) tellUnderScreen(messenger, closed);
    } on PartnerException catch (e) {
      if (e.failure != ApiFailure.sessionEnded) {
        tellUnderScreen(messenger, changeErrorText(tr, e));
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final PartnerData data = PartnerScope.of(context).data;
    final StoreBranch b = widget.branch;
    final bool unsure = data.branches.isUnsure(b.id);
    // In large letters under each other: beside the button the text would be a column of single words
    final bool tight = isTight(context);
    final Widget words = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: <Widget>[
        if (widget.named)
          Text(b.name, style: RzType.footnote.copyWith(color: c.warningSoftFg)),
        if (unsure)
          Semantics(
            liveRegion: true,
            child: Text(
              tr.t('hours.pause.unsure'),
              key: const Key('pause-unsure'),
              style: RzType.body.copyWith(color: c.warningSoftFg),
            ),
          )
        else
          PauseLeft(
            branch: b,
            // The button's sheet says it too
            showsUntil: !tight,
            style: RzType.headline.copyWith(color: c.warningSoftFg),
          ),
      ],
    );
    final Widget? open = !widget.mayOpen || !b.isPaused
        ? null
        : FilledButton(
            key: const Key('pause-open'),
            style: FilledButton.styleFrom(
              minimumSize: const Size(64, 48),
              padding: const EdgeInsets.symmetric(horizontal: 16),
            ),
            onPressed: _busy ? null : () => unawaited(_open()),
            child: Text(tr.t('hours.pause.open')),
          );
    return ColoredBox(
      color: c.warningSoft,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 4, 8, 4),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            Row(
              children: <Widget>[
                Icon(
                  Icons.pause_circle_filled,
                  color: c.warningSoftFg,
                  size: 22,
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: Padding(
                    padding: const EdgeInsets.symmetric(vertical: 6),
                    child: words,
                  ),
                ),
                if (open != null && !tight) ...<Widget>[
                  const SizedBox(width: 8),
                  open,
                ],
              ],
            ),
            if (open != null && tight) open,
          ],
        ),
      ),
    );
  }
}

/// "Pauza: 24:10 qoldi" and until when, counted by the server's clock. At zero it opens within a minute: "opens now".
class PauseLeft extends StatelessWidget {
  const PauseLeft({
    super.key,
    required this.branch,
    required this.style,
    this.showsUntil = true,
  });

  final StoreBranch branch;
  final TextStyle style;
  final bool showsUntil;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final PartnerData data = PartnerScope.of(context).data;
    final String until = tr.t('hours.pause.until', <String, Object?>{
      'time': momentLabel(
        tr,
        branch.pausedUntil!,
        now: data.clock.now(),
        timezone: branch.hours.timezone,
      ),
    });
    return TimeBuilder<String>(
      value: () {
        final Duration left = branch.pauseLeft(data.clock.now())!;
        return left == Duration.zero
            ? tr.t('hours.pause.opening')
            : tr.t('hours.pause.left', <String, Object?>{
                'time': leftLabel(left),
              });
      },
      builder: (BuildContext context, String left) => Semantics(
        liveRegion: true,
        // Not read out every second
        label: '${tr.t('hours.pause')}. $until',
        excludeSemantics: true,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: <Widget>[
            Text(
              left,
              style: style.copyWith(
                fontFeatures: const <FontFeature>[FontFeature.tabularFigures()],
              ),
            ),
            if (showsUntil)
              Text(until, style: RzType.footnote.copyWith(color: style.color)),
          ],
        ),
      ),
    );
  }
}
