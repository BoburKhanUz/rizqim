import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_core/rizqim_core.dart' show nbsp;
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../shell/store_time.dart';
import '../orders/order_widgets.dart' show TimeBuilder;
import 'day_story_words.dart';

/// A phone left open over the night has a new yesterday, and an open shift gets closed: asked again so often, as the
/// panel does; sooner, a few times, after requests that got no answer ([lost] in a row).
Duration yesterdayAgain(int lost) =>
    Duration(minutes: lost > 0 && lost <= 3 ? 1 : 10);

/// Whether [story], asked for at [asked], may still be called yesterday. The server's yesterday changes when the
/// branch's business day begins (at five, if it chose no other hour; the app is not told), not at midnight: a day that is
/// not the calendar's yesterday is taken from a fresh answer only: of the last ten minutes, and two more for the next
/// answer to come, or the one after a lost one.
bool isYesterday(
  DayStory story, {
  required DateTime asked,
  required DateTime now,
  required String timezone,
}) {
  final DateTime before = storeTime(
    now,
    timezone,
  ).subtract(const Duration(days: 1));
  return story.date == before.toIso8601String().substring(0, 10) ||
      now.difference(asked) < const Duration(minutes: 12);
}

/// Whether the person is shown profits: an answer for one who was must not stay when they no longer are.
bool seesCosts(Bootstrap me) =>
    me.permissions.contains('costs.view') ||
    me.permissions.contains('costs.manage');

/// Yesterday for the card above today's figures, of one branch or of all. Asked for beside them, never before them: no
/// figure waits for it, and no failure of it is shown.
class YesterdayTeller extends ChangeNotifier {
  YesterdayTeller(
    this._data, {
    required this.branchId,
    required this.timezone,
    bool keepsPlace = true,
  }) : _waiting = keepsPlace;

  final PartnerData _data;
  final int? branchId;
  final String timezone;

  DayStory? _story;

  /// When [_story] was asked for.
  late DateTime _storyAt;

  /// The last request; an answer to an earlier one comes too late.
  int _asks = 0;
  DateTime? _askedAt;
  bool _asking = false;
  int _lost = 0;
  bool _gone = false;

  /// Nothing is known of it yet, and its place is kept.
  bool _waiting;

  /// What the last answer said, a refusal too; `null`: there was none.
  bool? hadCard;

  /// The card's place is kept: for the first answer, and for the next one when the day of the card is over.
  bool get waiting =>
      _waiting || _story != null && hadCard == true && story == null;

  DayStory? get story {
    final DayStory? s = _story;
    return s != null &&
            isYesterday(
              s,
              asked: _storyAt,
              now: _data.clock.now(),
              timezone: timezone,
            )
        ? s
        : null;
  }

  /// Once [yesterdayAgain] has gone by since the last request.
  void loadAgain() {
    final DateTime? asked = _askedAt;
    if (asked != null &&
        _data.clock.now().difference(asked) >= yesterdayAgain(_lost)) {
      unawaited(load());
    }
  }

  Future<void> load() async {
    final DateTime now = _data.clock.now();
    // Back in front, the second hand and today's figures ask at one moment
    if (_asking && now.difference(_askedAt!) < const Duration(seconds: 1)) {
      return;
    }
    _asking = true;
    _askedAt = now;
    final int ask = ++_asks;
    try {
      final DayStory s = await _data.today.yesterday(branchId: branchId);
      if (_gone || ask != _asks) return;
      _story = s;
      _storyAt = now;
      _lost = 0;
      hadCard = s.state != DayStoryState.noSales;
    } on PartnerException catch (e) {
      if (_gone || ask != _asks) return;
      // Not the person's to see, or a server that does not know the question. Without an answer the card stays
      if (e.failure == ApiFailure.refused) {
        _lost = 0;
        hadCard = false;
        _story = null;
      } else {
        _lost++;
        _story = story;
      }
    }
    _asking = _waiting = false;
    notifyListeners();
  }

  @override
  void dispose() {
    _gone = true;
    super.dispose();
  }
}

/// "Kechagi kun, foyda": the sum, and how it differs from the same weekday before. Nothing for a day without a sale.
class YesterdayCard extends StatelessWidget {
  const YesterdayCard(this.teller, {super.key, required this.onTap});

  final YesterdayTeller teller;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => ListenableBuilder(
    listenable: teller,
    builder: (BuildContext context, _) => TimeBuilder<DayStory?>(
      value: () => teller.story,
      builder: (BuildContext context, DayStory? story) {
        // Its place is kept, or today's figures would jump down under the reader's eyes
        if (teller.waiting) return const _Frame(child: _Waiting());
        if (story == null || story.state == DayStoryState.noSales) {
          return const SizedBox.shrink();
        }
        final AppL10n tr = context.tr;
        final RzColors c = context.rz;
        return _Frame(
          child: MergeSemantics(
            child: Semantics(
              button: true,
              child: InkWell(
                key: const Key('yesterday-card'),
                onTap: onTap,
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(16, 16, 12, 16),
                  child: Row(
                    children: <Widget>[
                      Expanded(
                        child: story.value == null
                            ? Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: <Widget>[
                                  Text(
                                    tr.t('today.ds.title'),
                                    style: RzType.body.copyWith(
                                      color: c.fgMuted,
                                    ),
                                  ),
                                  Text(
                                    tr.t('today.ds.open'),
                                    style: RzType.headline.copyWith(
                                      color: c.fg,
                                    ),
                                  ),
                                ],
                              )
                            : StoryFigure(story, card: true),
                      ),
                      const SizedBox(width: 8),
                      Icon(Icons.chevron_right, color: c.fgMuted),
                    ],
                  ),
                ),
              ),
            ),
          ),
        );
      },
    ),
  );
}

class _Frame extends StatelessWidget {
  const _Frame({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: 4, bottom: 16),
    child: Card(
      margin: EdgeInsets.zero,
      clipBehavior: Clip.antiAlias,
      child: child,
    ),
  );
}

/// As high as the card of an ordinary day, and empty.
class _Waiting extends StatelessWidget {
  const _Waiting();

  @override
  Widget build(BuildContext context) => const ExcludeSemantics(
    child: Padding(
      padding: EdgeInsets.all(16),
      child: Column(
        children: <Widget>[
          Text(nbsp, style: RzType.body),
          Text(nbsp, style: RzType.display),
          Text(nbsp, style: RzType.body),
          Text(nbsp, style: RzType.body),
        ],
      ),
    ),
  );
}

/// The figure of a day that has one: what it is, the sum, [about] it, and the difference in words; the colour only
/// repeats them.
class StoryFigure extends StatelessWidget {
  const StoryFigure(
    this.story, {
    super.key,
    this.card = false,
    this.about = const <String>[],
  });

  final DayStory story;
  final bool card;
  final List<String> about;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final TextStyle muted = RzType.body.copyWith(color: c.fgMuted);
    final String? difference = differenceText(tr, story);
    return MergeSemantics(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Text(figureTitle(tr, story, card: card), style: muted),
          // On one line, whatever the sum and the size of the letters
          FittedBox(
            fit: BoxFit.scaleDown,
            alignment: AlignmentDirectional.centerStart,
            child: Text(
              storyMoney(tr, story.value!),
              style: RzType.display.copyWith(color: c.fg),
            ),
          ),
          for (final String line in about) Text(line, style: muted),
          if (difference != null) ...<Widget>[
            if (about.isNotEmpty) const SizedBox(height: 8),
            Text(
              difference,
              key: const Key('yesterday-difference'),
              style: RzType.body.copyWith(
                fontWeight: FontWeight.w700,
                color: switch (story.direction) {
                  DayStoryDirection.up => c.successSoftFg,
                  DayStoryDirection.down => c.danger,
                  _ => c.fgMuted,
                },
              ),
            ),
            Text(comparedText(tr, story)!, style: muted),
          ],
        ],
      ),
    );
  }
}
