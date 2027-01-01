import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/branch_picker.dart';
import '../../shell/load_view.dart';
import '../../shell/session_builder.dart';
import '../orders/order_widgets.dart' show EverySecond, isTight;
import 'day_story_words.dart';
import 'today_page.dart' show TodayRefused;
import 'yesterday_card.dart'
    show StoryFigure, isYesterday, seesCosts, yesterdayAgain;

/// "Kechagi kun": what yesterday earned against the same weekday before it, and why it differs, for the branch chosen
/// in the shell or for all. Every figure and every reason is the server's. Read again when somebody comes back to it
/// after a minute and when pulled down; the figures of one branch never stand under the name of another.
class YesterdayPage extends StatefulWidget {
  const YesterdayPage({super.key});

  @override
  State<YesterdayPage> createState() => _YesterdayPageState();
}

class _YesterdayPageState extends State<YesterdayPage>
    with EverySecond<YesterdayPage> {
  late final AppLifecycleListener _lifecycle;

  /// The person, the store and the branch the figures are of, and whether costs may be seen.
  (int, int, int?, bool)? _scope;
  String _timezone = '';

  /// Another one with every scope, and for a day that is over: an answer for the one before has nowhere to go then.
  GlobalKey<LoadViewState<DayStory>> _view =
      GlobalKey<LoadViewState<DayStory>>();
  DateTime? _askedAt;
  int _asks = 0;

  /// The request whose answer is shown; those up to it have nothing more to say.
  int _applied = 0;
  int _lost = 0;

  /// What is shown, and when it was asked for.
  (DayStory, DateTime)? _shown;

  /// The key of the text, when the server says no.
  String? _refused;

  @override
  void initState() {
    super.initState();
    _lifecycle = AppLifecycleListener(
      onResume: () => _look(const Duration(minutes: 1)),
    );
  }

  @override
  void dispose() {
    _lifecycle.dispose();
    super.dispose();
  }

  @override
  void second() => _look(yesterdayAgain(_lost));

  /// Asks again when the last time was [old].
  void _look(Duration old) {
    final DateTime? asked = _askedAt;
    if (!mounted || asked == null) return;
    final DateTime now = PartnerScope.of(context).data.clock.now();
    if (now.difference(asked) < old) return;
    if (_shown case (final DayStory s, final DateTime at)
        when !isYesterday(s, asked: at, now: now, timezone: _timezone)) {
      // Another yesterday: the old one must not stay when the new one does not come
      _again();
    } else {
      unawaited(_view.currentState?.reload());
    }
  }

  void _fresh() {
    _refused = null;
    _shown = null;
    _applied = _asks;
    _view = GlobalKey<LoadViewState<DayStory>>();
  }

  void _again() => setState(_fresh);

  Future<DayStory> _load((int, int, int?, bool) scope) async {
    final PartnerData data = PartnerScope.of(context).data;
    final DateTime now = _askedAt = data.clock.now();
    final int ask = ++_asks;
    try {
      final DayStory s = await data.today.yesterday(branchId: scope.$3);
      // As LoadView does it
      if (ask > _applied) {
        _applied = ask;
        _shown = (s, now);
      }
      if (ask == _asks) _lost = 0;
      return s;
    } on PartnerException catch (e) {
      if (ask == _asks) _lost++;
      final bool noBranch = e.statusCode == 404;
      if (mounted && ask == _asks && (e.isForbidden || noBranch)) {
        setState(() => _refused = noBranch ? 'noBranch' : 'noRight');
        unawaited(data.refresh());
      }
      rethrow;
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: Text(context.tr.t('today.ds.title'))),
    body: SafeArea(
      child: Column(
        children: <Widget>[
          const BranchPicker(),
          Expanded(
            child: SessionBuilder(
              builder: (BuildContext context, SessionRepository session) {
                final Bootstrap? me = session.bootstrap;
                if (me == null) return const SizedBox.shrink();
                final (int, int, int?, bool) scope = (
                  me.userId,
                  me.storeId,
                  session.branchId,
                  seesCosts(me),
                );
                if (scope != _scope) {
                  _scope = scope;
                  _fresh();
                }
                _timezone = me.timezone;
                if (_refused case final String text) {
                  return TodayRefused(text, onAgain: _again);
                }
                return LoadView<DayStory>(
                  key: _view,
                  load: () => _load(scope),
                  builder: (BuildContext context, DayStory story, _) =>
                      _told(context.tr, context.rz, story),
                );
              },
            ),
          ),
        ],
      ),
    ),
  );

  List<Widget> _told(AppL10n tr, RzColors c, DayStory story) {
    if (story.value == null) {
      final bool open = story.state == DayStoryState.open;
      return <Widget>[
        const SizedBox(height: 40),
        EmptyState(
          key: Key('yesterday-${story.state.wire}'),
          icon: story.state == DayStoryState.noSales
              ? Icons.event_busy_outlined
              : Icons.schedule,
          title: tr.t(switch (story.state) {
            DayStoryState.open => 'today.ds.open',
            DayStoryState.future => 'today.ds.future',
            _ => 'today.ds.noSales',
          }),
          message: open ? tr.t('today.ds.openText') : storyDay(tr, story.date),
        ),
      ];
    }
    final TextStyle muted = RzType.body.copyWith(color: c.fgMuted);
    final List<String> notes = <String>[
      if (story.state == DayStoryState.baseOpen && story.baseDate != null)
        tr.t('today.ds.baseOpen', <String, Object?>{
          'day': storyDay(tr, story.baseDate!),
        })
      else if (story.state == DayStoryState.noBase ||
          story.state == DayStoryState.baseOpen)
        tr.t('today.ds.noBase'),
      if (story.isPartCompared) tr.t('today.ds.knownOnBoth'),
      if (story.isHoliday) tr.t('today.ds.holiday'),
    ];
    return <Widget>[
      const SizedBox(height: 4),
      Semantics(
        header: true,
        child: Text(
          storyDay(tr, story.date),
          key: const Key('yesterday-day'),
          style: RzType.headline.copyWith(color: c.fg),
        ),
      ),
      const SizedBox(height: 12),
      Card(
        key: const Key('yesterday-figure'),
        margin: EdgeInsets.zero,
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              StoryFigure(
                story,
                about: <String>[
                  ?coverageText(tr, story),
                  ?refundedText(tr, story),
                ],
              ),
              for (final String note in notes)
                Padding(
                  padding: const EdgeInsets.only(top: 8),
                  child: Text(note, style: muted),
                ),
            ],
          ),
        ),
      ),
      if (story.direction == DayStoryDirection.up ||
          story.direction == DayStoryDirection.down) ...<Widget>[
        SectionHeading(
          tr.t(
            story.direction == DayStoryDirection.up
                ? 'today.ds.whyMore'
                : 'today.ds.whyLess',
          ),
        ),
        Card(
          key: const Key('yesterday-reasons'),
          margin: EdgeInsets.zero,
          child: story.reasons.isEmpty && !story.hasNewerReasons
              ? Padding(
                  padding: const EdgeInsets.all(16),
                  child: Text(tr.t('today.ds.noBigReason'), style: muted),
                )
              : Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: _rows(tr, story),
                ),
        ),
      ],
    ];
  }

  static List<Widget> _rows(AppL10n tr, DayStory story) {
    final List<Widget> rows = <Widget>[
      for (final DayStoryReason r in story.reasons)
        _Row(
          title: reasonWords(tr, story, r).title,
          text: reasonWords(tr, story, r).text,
          amount: signedAmount(tr, r.amount),
        ),
      if (signedAmount(tr, story.other) case final String other)
        _Row(title: tr.t('today.ds.other'), amount: other),
    ];
    return <Widget>[
      for (final (int i, Widget row) in rows.indexed) ...<Widget>[
        if (i > 0) const Divider(),
        row,
      ],
    ];
  }
}

/// A reason and its money beside it; with large letters under it.
class _Row extends StatelessWidget {
  const _Row({required this.title, this.text, required this.amount});

  final String title;
  final String? text;

  /// `null`: no whole so'm.
  final String? amount;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final TextStyle bold = RzType.body.copyWith(
      color: c.fg,
      fontWeight: FontWeight.w700,
    );
    final Widget words = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: <Widget>[
        Text(title, style: bold),
        if (text != null)
          Text(text!, style: RzType.body.copyWith(color: c.fgMuted)),
      ],
    );
    final Widget? sum = switch (amount) {
      final String a => Text(
        a,
        style: bold.copyWith(
          color: a.startsWith('+') ? c.successSoftFg : c.danger,
        ),
      ),
      null => null,
    };
    return MergeSemantics(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: isTight(context)
            ? Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[words, const SizedBox(height: 4), ?sum],
              )
            : Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Expanded(child: words),
                  const SizedBox(width: 16),
                  ?sum,
                ],
              ),
      ),
    );
  }
}
