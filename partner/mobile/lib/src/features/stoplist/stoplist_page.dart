import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/notice.dart';
import '../../shell/session_builder.dart';
import '../../shell/store_time.dart';
import '../hours/hours_words.dart';
import '../orders/order_widgets.dart'
    show LoadingPanel, PressGuard, ReadFailedPanel;
import 'stoplist_words.dart';
import 'until_sheet.dart';

/// What one branch does not sell now: the menu with a switch for every dish and size, and the list of what is stopped,
/// by whoever it was. A section of the shell: the title bar and the bottom bar are the shell's.
class StoplistPage extends StatelessWidget {
  const StoplistPage({super.key});

  @override
  Widget build(BuildContext context) => SessionBuilder(
    builder: (BuildContext context, SessionRepository session) {
      final AppL10n tr = context.tr;
      final Bootstrap? b = session.bootstrap;
      if (b == null) return const LoadingPanel();
      final int? branch =
          session.branchId ??
          (b.branches.length == 1 ? b.branches.single.id : null);
      if (branch != null) return _BranchList(branchId: branch);
      return ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
        children: <Widget>[
          Text(
            tr.t('stoplist.which'),
            style: RzType.body.copyWith(color: context.rz.fgMuted),
          ),
          for (final PartnerBranch x in b.branches)
            ListTile(
              key: Key('stoplist-branch-${x.id}'),
              contentPadding: EdgeInsets.zero,
              minTileHeight: 56,
              title: Text(x.name, style: RzType.headline),
              trailing: const Icon(Icons.chevron_right),
              onTap: () => session.selectBranch(x.id),
            ),
        ],
      );
    },
  );
}

class _BranchList extends StatefulWidget {
  const _BranchList({required this.branchId});

  final int branchId;

  @override
  State<_BranchList> createState() => _BranchListState();
}

class _BranchListState extends State<_BranchList> {
  final TextEditingController _typed = TextEditingController();
  final ScrollController _scroll = ScrollController();
  final PressGuard _guard = PressGuard();
  StreamSubscription<void>? _changes;
  late StopListRepository _list;
  bool _seen = false;
  bool _stoppedOnly = false;

  /// What is being changed now.
  final Set<(StopSubject, int)> _busy = <(StopSubject, int)>{};

  /// The entries shown last: when others come or go, what is under the finger is another row for a moment.
  String? _rows;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_changes == null) {
      _list = PartnerScope.of(context).data.stopList;
      _changes = _list.changes.listen((_) {
        if (mounted) setState(() {});
      });
    }
    _seen = Visibility.of(context);
    _follow();
  }

  @override
  void didUpdateWidget(_BranchList old) {
    super.didUpdateWidget(old);
    _follow();
  }

  void _follow() => _seen ? _list.show(widget.branchId) : _list.hide();

  @override
  void dispose() {
    unawaited(_changes?.cancel());
    _list.hide();
    _guard.dispose();
    _scroll.dispose();
    _typed.dispose();
    super.dispose();
  }

  // --- changes ----------------------------------------------------------------------------------------------------

  Future<void> _change(
    (StopSubject, int) what,
    String name,
    Future<void> Function() send,
  ) async {
    if (!_busy.add(what)) return;
    setState(() {});
    final ScaffoldMessengerState messenger = ScaffoldMessenger.of(context);
    final AppL10n tr = context.tr;
    try {
      await send();
    } on PartnerException catch (e) {
      // Ended: another branch or another person is on the screen by now
      if (e.failure != ApiFailure.sessionEnded) {
        tellUnderScreen(messenger, '$name: ${changeErrorText(tr, e)}');
      }
    } finally {
      _busy.remove(what);
      if (mounted) setState(() {});
    }
  }

  Future<void> _off(
    StopSubject type,
    int id,
    String name, {
    String? reason,
  }) async {
    if (_guard.isClosed || _busy.contains((type, id))) return;
    final PartnerData data = PartnerScope.of(context).data;
    final int branch = widget.branchId;
    final (DateTime?,)? until = await askUntil(
      context,
      name: name,
      branch: data.branches.find(branch),
    );
    // Another branch may have been chosen under the sheet
    if (until == null || !mounted || widget.branchId != branch) return;
    await _change(
      (type, id),
      name,
      () => _list.stop(type, id, until: until.$1, reason: reason),
    );
  }

  Future<void> _on(
    (StopSubject, int) what,
    String name,
    SaleState state, {
    MenuDish? dish,
  }) async {
    if (_guard.isClosed) return;
    await _change(what, name, () async {
      for (final StopEntry e in state.stops) {
        await _list.resume(e);
      }
      if (state.hidden != null && dish != null) {
        await _list.showSize(dish, state.hidden!);
      }
    });
  }

  // --- the screen -------------------------------------------------------------------------------------------------

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final PartnerData data = PartnerScope.of(context).data;
    final PartnerException? problem = _list.problem;
    if (!_list.loaded || (problem?.isForbidden ?? false)) {
      if (problem == null) return const LoadingPanel();
      if (problem.isForbidden) {
        return Center(
          child: SingleChildScrollView(
            child: EmptyState(
              icon: Icons.lock_outline,
              title: tr.t('hours.noRights'),
            ),
          ),
        );
      }
      return ReadFailedPanel(
        problem: problem,
        onRetry: () => unawaited(_list.read()),
      );
    }
    final List<StopEntry> entries = _list.entries;
    final String rows = entries.map((StopEntry e) => e.id).join(',');
    if (_stoppedOnly && _rows != null && _rows != rows) _guard.close();
    _rows = rows;
    return RefreshIndicator(
      onRefresh: data.refresh,
      child: CustomScrollView(
        controller: _scroll,
        physics: const AlwaysScrollableScrollPhysics(),
        slivers: <Widget>[
          // Stays while the menu scrolls; the rest goes, or nothing would be left of the list over a keyboard
          PinnedHeaderSliver(child: _search(tr)),
          SliverToBoxAdapter(
            child: Column(
              children: <Widget>[
                _tabs(tr, entries.length),
                // The shell says it when the whole app has no answer
                if (problem != null && data.session.problem == null)
                  Padding(
                    padding: const EdgeInsets.fromLTRB(16, 4, 16, 4),
                    child: Notice(
                      key: const Key('stoplist-stale'),
                      tone: NoticeTone.warning,
                      text: tr.t('stoplist.stale'),
                      actionLabel: tr.t('common.retry'),
                      onAction: () => unawaited(_list.read()),
                    ),
                  ),
              ],
            ),
          ),
          if (_stoppedOnly) _stopped(tr, entries) else _menu(tr),
          const SliverPadding(padding: EdgeInsets.only(bottom: 24)),
        ],
      ),
    );
  }

  Widget _search(AppL10n tr) => ColoredBox(
    color: context.rz.page,
    child: Padding(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 4),
      child: TextField(
        key: const Key('stoplist-search'),
        controller: _typed,
        textInputAction: TextInputAction.search,
        onChanged: (_) => setState(_toTop),
        decoration: InputDecoration(
          hintText: tr.t('stoplist.search'),
          prefixIcon: const Icon(Icons.search),
          suffixIcon: _typed.text.isEmpty
              ? null
              : IconButton(
                  key: const Key('stoplist-search-clear'),
                  tooltip: tr.t('stoplist.search.clear'),
                  onPressed: () => setState(_typed.clear),
                  icon: const Icon(Icons.close),
                ),
        ),
      ),
    ),
  );

  Widget _tabs(AppL10n tr, int stopped) => Padding(
    padding: const EdgeInsets.fromLTRB(16, 4, 16, 4),
    child: Row(
      spacing: 8,
      children: <Widget>[
        Expanded(
          child: _TabButton(
            key: const Key('stoplist-tab-menu'),
            text: tr.t('stoplist.tab.menu'),
            chosen: !_stoppedOnly,
            onTap: () => _show(stopped: false),
          ),
        ),
        Expanded(
          child: _TabButton(
            key: const Key('stoplist-tab-stopped'),
            text: tr.t('stoplist.tab.stopped', <String, Object?>{'n': stopped}),
            chosen: _stoppedOnly,
            onTap: () => _show(stopped: true),
          ),
        ),
      ],
    ),
  );

  void _show({required bool stopped}) => setState(() {
    _stoppedOnly = stopped;
    _toTop();
  });

  void _toTop() {
    if (_scroll.hasClients) _scroll.jumpTo(0);
  }

  Widget _rowsOf(List<Widget Function()> rows, {required String nothing}) =>
      SliverList.builder(
        itemCount: rows.isEmpty ? 1 : rows.length,
        itemBuilder: (BuildContext context, int i) => rows.isEmpty
            ? Padding(
                key: const Key('stoplist-nothing'),
                padding: const EdgeInsets.only(top: 24),
                child: EmptyState(
                  icon: _typed.text.isEmpty
                      ? Icons.check_circle_outline
                      : Icons.search_off,
                  title: _typed.text.isEmpty
                      ? nothing
                      : context.tr.t('stoplist.notFound'),
                ),
              )
            : rows[i](),
      );

  Widget _menu(AppL10n tr) {
    final List<Widget Function()> rows = <Widget Function()>[];
    for (final MenuDish d in _list.menu) {
      if (!matches(_typed.text, <String>[
        d.name,
        for (final MenuVariant v in d.variants) v.name,
      ])) {
        continue;
      }
      final SaleState dish = SaleState.ofDish(_list, d);
      rows.add(
        () => _switch(
          tr,
          key: 'dish-${d.id}',
          what: (StopSubject.product, d.id),
          title: d.name,
          name: d.name,
          state: dish,
          dish: d,
          unsureOf: <(StopSubject, int)>[
            (StopSubject.product, d.id),
            if (d.variants.length == 1)
              (StopSubject.variant, d.variants.single.id),
          ],
          note: d.batchTracked ? tr.t('stoplist.batch') : null,
        ),
      );
      if (d.variants.length < 2) continue;
      for (final MenuVariant v in d.variants) {
        rows.add(
          () => _switch(
            tr,
            key: 'size-${v.id}',
            what: (StopSubject.variant, v.id),
            title: v.name,
            name: '${d.name} · ${v.name}',
            state: SaleState.ofSize(_list, d, v),
            dish: d,
            unsureOf: <(StopSubject, int)>[(StopSubject.variant, v.id)],
            under: true,
            blocked: dish.stops.isNotEmpty,
          ),
        );
      }
    }
    return _rowsOf(rows, nothing: tr.t('stoplist.noMenu'));
  }

  Widget _switch(
    AppL10n tr, {
    required String key,
    required (StopSubject, int) what,
    required String title,
    required String name,
    required SaleState state,
    required MenuDish dish,
    required List<(StopSubject, int)> unsureOf,
    String? note,
    bool under = false,
    bool blocked = false,
  }) {
    final RzColors c = context.rz;
    final bool unsure = unsureOf.any(
      ((StopSubject, int) x) => _list.isUnsure(x.$1, x.$2),
    );
    final bool busy = _busy.contains(what);
    final List<String> off = <String>[
      if (blocked)
        tr.t('stoplist.dishOff')
      else if (state.stops.isNotEmpty)
        _until(tr, state.stops.first)
      else if (state.hidden != null)
        <String>[
          tr.t('stoplist.hidden'),
          ?state.hidden!.hiddenReason,
        ].join(': '),
      if (state.causes.isNotEmpty)
        tr.t('stoplist.without', <String, Object?>{
          'names': state.causes
              .map((StopEntry e) => stopName(e, _list.menu))
              .toSet()
              .join(', '),
        }),
    ];
    return SwitchListTile(
      key: Key(key),
      contentPadding: EdgeInsets.only(left: under ? 36 : 16, right: 12),
      title: Text(
        title,
        style: (under ? RzType.body : RzType.headline).copyWith(
          color: state.isOn && !blocked ? c.fg : c.fgMuted,
        ),
      ),
      subtitle: unsure
          ? Text(
              tr.t('stoplist.unsure'),
              key: Key('unsure-${what.$2}'),
              style: RzType.footnote.copyWith(color: c.danger),
            )
          : off.isNotEmpty
          ? Text(
              off.join('\n'),
              style: RzType.footnote.copyWith(color: c.danger),
            )
          : note != null
          ? Text(note, style: RzType.footnote.copyWith(color: c.fgMuted))
          : null,
      value: state.isOn && !blocked,
      onChanged: busy || blocked || state.isStuck
          ? null
          : (bool on) => unawaited(
              on
                  ? _on(what, name, state, dish: dish)
                  : _off(what.$1, what.$2, name),
            ),
    );
  }

  /// "Stopda, 14:00 gacha", "Stopda, qo'lda yoqilguncha"; a time that is over: the server ends it within a minute.
  String _until(AppL10n tr, StopEntry e) {
    final DateTime? until = e.until;
    if (until == null) return tr.t('stoplist.off');
    final PartnerData data = PartnerScope.of(context).data;
    final DateTime now = data.clock.now();
    return until.isAfter(now)
        ? tr.t('stoplist.off.until', <String, Object?>{
            'time': momentLabel(
              tr,
              until,
              now: now,
              timezone: data.session.bootstrap?.timezone ?? 'Asia/Tashkent',
            ),
          })
        : tr.t('stoplist.off.ending');
  }

  Widget _stopped(AppL10n tr, List<StopEntry> entries) {
    final List<Widget Function()> rows = <Widget Function()>[
      for (final StopEntry e in entries)
        if (matches(_typed.text, <String>[stopName(e, _list.menu)]))
          () => _entry(tr, e),
    ];
    return _rowsOf(rows, nothing: tr.t('stoplist.noneStopped'));
  }

  Widget _entry(AppL10n tr, StopEntry e) {
    final RzColors c = context.rz;
    final String name = stopName(e, _list.menu);
    final (StopSubject, int) what = (e.type, e.subjectId);
    final bool busy = _busy.contains(what);
    // The till alone knows what hangs on an ingredient; here it is only switched on again
    final bool changes = switch (e.type) {
      StopSubject.product ||
      StopSubject.variant ||
      StopSubject.modifier => true,
      StopSubject.ingredient || StopSubject.unknown => false,
    };
    return ListTile(
      key: Key('stop-${e.id}'),
      contentPadding: const EdgeInsets.only(left: 16, right: 12),
      minTileHeight: 64,
      title: Text(name, style: RzType.headline),
      subtitle: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          if (_list.isUnsure(e.type, e.subjectId))
            Text(
              tr.t('stoplist.unsure'),
              style: RzType.footnote.copyWith(color: c.danger),
            )
          else
            Text(
              _until(tr, e),
              style: RzType.footnote.copyWith(color: c.danger),
            ),
          for (final String line in <String>[
            if (e.type == StopSubject.modifier) tr.t('stoplist.modifier'),
            if (e.type == StopSubject.ingredient) tr.t('stoplist.ingredient'),
            ?e.reason,
            if (e.by != null)
              tr.t('stoplist.by', <String, Object?>{'name': e.by}),
          ])
            Text(line, style: RzType.footnote.copyWith(color: c.fgMuted)),
        ],
      ),
      trailing: OutlinedButton(
        key: Key('stop-on-${e.id}'),
        style: OutlinedButton.styleFrom(
          minimumSize: const Size(64, 48),
          padding: const EdgeInsets.symmetric(horizontal: 14),
        ),
        onPressed: busy
            ? null
            : () =>
                  unawaited(_on(what, name, SaleState(stops: <StopEntry>[e]))),
        child: Text(tr.t('stoplist.on')),
      ),
      onTap: changes && !busy
          ? () => unawaited(_off(e.type, e.subjectId, name, reason: e.reason))
          : null,
    );
  }
}

class _TabButton extends StatelessWidget {
  const _TabButton({
    super.key,
    required this.text,
    required this.chosen,
    required this.onTap,
  });

  final String text;
  final bool chosen;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return MergeSemantics(
      child: Semantics(
        button: true,
        selected: chosen,
        child: Material(
          color: chosen ? c.brandSoft : c.surface2,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(RzRadius.control),
            side: BorderSide(
              color: chosen ? c.brand : Colors.transparent,
              width: 1.5,
            ),
          ),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: onTap,
            child: ConstrainedBox(
              constraints: const BoxConstraints(minHeight: 48),
              child: Center(
                child: Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 8),
                  child: FittedBox(
                    fit: BoxFit.scaleDown,
                    child: Text(
                      text,
                      maxLines: 1,
                      style: RzType.body.copyWith(
                        color: chosen ? c.brandSoftFg : c.fg,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
