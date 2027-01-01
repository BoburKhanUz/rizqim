import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_core/rizqim_core.dart' show nbsp;
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../shell/store_time.dart';
import '../orders/order_widgets.dart' show TimeBuilder;
import 'day_story_words.dart';

/// Yesterday for the card above today's figures, of one branch or of all. Asked for beside them, never before them: no
/// figure waits for it, and no failure of it is shown.
class YesterdayTeller extends ChangeNotifier {
  YesterdayTeller(this._data, {required this.branchId, required this.timezone});

  final PartnerData _data;
  final int? branchId;
  final String timezone;

  DayStory? _story;
  late DateTime _askedAt;
  bool _gone = false;

  /// Nothing is known of it yet.
  bool waiting = true;

  /// `null` also for a day that is not yesterday any more, however good its answer was: the card has no date on it.
  DayStory? get story {
    final DayStory? s = _story;
    if (s == null) return null;
    final DateTime now = storeTime(_data.clock.now(), timezone);
    // The server's yesterday may be an earlier day after midnight: a branch's business day may begin at five
    return DateUtils.isSameDay(storeTime(_askedAt, timezone), now) ||
            s.date == _dayOf(now.subtract(const Duration(days: 1)))
        ? s
        : null;
  }

  Future<void> load() async {
    final DateTime asked = _data.clock.now();
    try {
      final DayStory s = await _data.today.yesterday(branchId: branchId);
      _story = s;
      _askedAt = asked;
    } on PartnerException catch (e) {
      // Not the person's to see, or a server that does not know the question. Without an answer the card stays
      if (e.failure == ApiFailure.refused) _story = null;
    }
    waiting = false;
    if (!_gone) notifyListeners();
  }

  @override
  void dispose() {
    _gone = true;
    super.dispose();
  }

  static String _dayOf(DateTime t) => t.toIso8601String().substring(0, 10);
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
