import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/error_text.dart';
import '../../shell/load_view.dart';
import '../../shell/notice.dart';
import '../../shell/session_builder.dart';
import '../../shell/sign_out.dart';
import '../../shell/store_time.dart';

/// The person's own alarm: "not at work", where it rings, and the other stores whose alarm rings on this phone.
///
/// Every change goes to the server at once. It refuses one that would leave an open branch with nobody to hear it; what
/// is on the screen stays then, with the names of those branches. When the answer is lost the server has the change or
/// not: it is read again, and until that is done the page says that it does not know instead of showing the old value.
class AlertSettingsPage extends StatelessWidget {
  const AlertSettingsPage({super.key});

  @override
  Widget build(BuildContext context) {
    final PartnerData data = PartnerScope.of(context).data;
    return Scaffold(
      appBar: AppBar(title: Text(context.tr.t('alertSettings.title'))),
      body: SafeArea(
        child: LoadView<AlertPreferences>(
          load: data.alertSettings.load,
          builder:
              (
                BuildContext context,
                AlertPreferences p,
                LoadViewState<AlertPreferences> view,
              ) => <Widget>[
                _Content(
                  // Its state stays when "it did not load" appears above it
                  key: const ValueKey<String>('alarm-content'),
                  preferences: p,
                  onChanged: view.show,
                  reload: view.reload,
                ),
              ],
        ),
      ),
    );
  }
}

class _Content extends StatefulWidget {
  const _Content({
    super.key,
    required this.preferences,
    required this.onChanged,
    required this.reload,
  });

  final AlertPreferences preferences;
  final ValueChanged<AlertPreferences> onChanged;

  /// Reads [preferences] again.
  final Future<void> Function() reload;

  @override
  State<_Content> createState() => _ContentState();
}

class _ContentState extends State<_Content> {
  bool _busy = false;
  PartnerException? _problem;

  /// The answer to a change was lost and [_Content.preferences] are still those from before it.
  bool _unsure = false;
  bool _reread = false;
  StreamSubscription<void>? _answers;

  /// The hour a new working day begins: "until the morning" ends then.
  static const int morning = 7;

  /// The server's limit of "not at work".
  static const int longestDays = 7;

  PartnerData get _data => PartnerScope.of(context).data;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    // The connection is back
    _answers ??= _data.session.answered.listen((void _) {
      if (_unsure && !_busy) unawaited(_readAgain());
    });
  }

  @override
  void didUpdateWidget(_Content old) {
    super.didUpdateWidget(old);
    // Also when the person pressed "try again"
    if (_unsure && !identical(old.preferences, widget.preferences)) {
      _unsure = false;
      _problem = null;
      _reread = true;
    }
  }

  @override
  void dispose() {
    unawaited(_answers?.cancel());
    super.dispose();
  }

  Future<void> _readAgain() async {
    setState(() => _busy = true);
    await widget.reload();
    if (mounted) setState(() => _busy = false);
  }

  Future<void> _change(Future<AlertPreferences> Function() request) async {
    if (_busy) return;
    setState(() {
      _busy = true;
      _problem = null;
      _reread = false;
    });
    try {
      final AlertPreferences now = await request();
      widget.onChanged(now);
    } on PartnerException catch (e) {
      if (!mounted) return;
      setState(() {
        _problem = e;
        _unsure = _data.alertSettings.unsure;
      });
      if (_unsure) await widget.reload();
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _away(Future<DateTime?> Function() request) => _change(
    () async => AlertPreferences(
      subscriptions: widget.preferences.subscriptions,
      awayUntil: await request(),
    ),
  );

  Future<void> _save(int? branch, String? mode, Set<int> known) =>
      _change(() => _data.alertSettings.setMode(branch, mode, branches: known));

  /// The next time the store's clock shows [morning].
  DateTime _nextMorning(String zone) {
    final DateTime now = storeTime(_data.clock.now(), zone);
    return storeMoment(
      now.year,
      now.month,
      now.hour < morning ? now.day : now.day + 1,
      morning,
      zone,
    );
  }

  Future<void> _pickDay(String zone) async {
    final DateTime now = storeTime(_data.clock.now(), zone);
    final DateTime first = DateTime(now.year, now.month, now.day + 1);
    // Seven full days, unless the morning of the last one is already later than that
    final DateTime last = DateTime(
      now.year,
      now.month,
      now.day + (now.hour < morning ? longestDays - 1 : longestDays),
    );
    final DateTime? day = await showDatePicker(
      context: context,
      initialDate: first,
      firstDate: first,
      lastDate: last,
      helpText: context.tr.t('alertSettings.away.dayHelp'),
    );
    if (day == null || !mounted) return;
    await _away(
      () => _data.alertSettings.awayUntil(
        storeMoment(day.year, day.month, day.day, morning, zone),
      ),
    );
  }

  @override
  Widget build(BuildContext context) => SessionBuilder(
    builder: (BuildContext context, SessionRepository session) {
      final Bootstrap? me = session.bootstrap;
      if (me == null) return const SizedBox.shrink();
      final AppL10n tr = context.tr;
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          if (_problem case final PartnerException e) ...<Widget>[
            Notice(
              key: const Key('alarm-problem'),
              tone: NoticeTone.danger,
              text: alarmErrorText(tr, e),
            ),
            const SizedBox(height: 8),
          ],
          if (_reread) ...<Widget>[
            Notice(
              key: const Key('alarm-reread'),
              tone: NoticeTone.warning,
              text: tr.t('alertSettings.reread'),
            ),
            const SizedBox(height: 8),
          ],
          if (_busy) const LinearProgressIndicator(),
          if (_unsure)
            Notice(
              key: const Key('alarm-unsure'),
              tone: NoticeTone.warning,
              text: tr.t('alertSettings.unsure'),
            )
          else if (session.can(PartnerPermission.ordersManage)) ...<Widget>[
            ..._awayPart(context, me),
            ..._wherePart(context, me),
          ] else
            Notice(
              key: const Key('alarm-no-right'),
              tone: NoticeTone.warning,
              text: tr.t('alertSettings.noRight'),
            ),
          ..._storesPart(context, me),
        ],
      );
    },
  );

  // --- "not at work" ------------------------------------------------------------------------------------------------

  /// `null`: at work.
  DateTime? get _awayUntil {
    final DateTime? until = widget.preferences.awayUntil;
    return until != null && until.isAfter(_data.clock.now()) ? until : null;
  }

  List<Widget> _awayPart(BuildContext context, Bootstrap me) {
    final AppL10n tr = context.tr;
    final DateTime now = _data.clock.now();
    final DateTime? until = _awayUntil;
    final bool away = until != null;
    return <Widget>[
      SectionHeading(tr.t('alertSettings.away.title')),
      if (away) ...<Widget>[
        Notice(
          key: const Key('alarm-away'),
          tone: NoticeTone.warning,
          text: tr.t('common.away', <String, Object?>{
            'time': momentLabel(tr, until, now: now, timezone: me.timezone),
          }),
        ),
        const SizedBox(height: 8),
        FilledButton(
          key: const Key('away-back'),
          onPressed: _busy
              ? null
              : () => _away(() async {
                  await _data.alertSettings.back();
                  return null;
                }),
          child: Text(tr.t('common.away.back'), textAlign: TextAlign.center),
        ),
      ] else ...<Widget>[
        Text(
          tr.t('alertSettings.away.text'),
          style: RzType.body.copyWith(color: context.rz.fgMuted),
        ),
        const SizedBox(height: 12),
        _awayButton(
          'away-2h',
          tr.t('alertSettings.away.hours'),
          () => _away(
            () => _data.alertSettings.awayFor(const Duration(hours: 2)),
          ),
        ),
        const SizedBox(height: 8),
        _awayButton(
          'away-morning',
          tr.t('alertSettings.away.morning'),
          () => _away(
            () => _data.alertSettings.awayUntil(_nextMorning(me.timezone)),
          ),
        ),
        const SizedBox(height: 8),
        _awayButton(
          'away-day',
          tr.t('alertSettings.away.day'),
          () => _pickDay(me.timezone),
        ),
      ],
    ];
  }

  Widget _awayButton(String key, String label, Future<void> Function() go) =>
      OutlinedButton(
        key: Key(key),
        onPressed: _busy ? null : () => unawaited(go()),
        child: Text(label, textAlign: TextAlign.center),
      );

  // --- where it rings -----------------------------------------------------------------------------------------------

  List<Widget> _wherePart(BuildContext context, Bootstrap me) {
    final AppL10n tr = context.tr;
    // One branch is "everywhere"
    final bool several = me.branchId == null && me.branches.length > 1;
    // Rows by branch may exist in a store of one branch too: then that row is the one that counts
    final int? only = several ? null : _ownRow(me);
    return <Widget>[
      SectionHeading(tr.t('alertSettings.where')),
      if (several) ...<Widget>[
        _row(context, me, null, tr.t('common.branch.all'), several: true),
        for (final PartnerBranch b in me.branches)
          _row(context, me, b.id, b.name, several: true),
      ] else
        _row(
          context,
          me,
          only,
          me.branches.isEmpty ? me.storeName : _branchName(me),
          several: false,
        ),
    ];
  }

  int? _ownRow(Bootstrap me) {
    for (final AlertSubscription s in widget.preferences.subscriptions) {
      if (s.branchId != null &&
          me.branches.any((PartnerBranch b) => b.id == s.branchId)) {
        return s.branchId;
      }
    }
    return null;
  }

  static String _branchName(Bootstrap me) => me.branches
      .firstWhere(
        (PartnerBranch b) => b.id == me.branchId,
        orElse: () => me.branches.first,
      )
      .name;

  String? _modeOf(int? branch) {
    for (final AlertSubscription s in widget.preferences.subscriptions) {
      if (s.branchId == branch) return s.mode;
    }
    return null;
  }

  Widget _row(
    BuildContext context,
    Bootstrap me,
    int? branch,
    String name, {
    required bool several,
  }) {
    final String? mode = _modeOf(branch);
    final bool own = several && branch != null;
    return ListTile(
      key: Key('alarm-branch-${branch ?? 'all'}'),
      contentPadding: EdgeInsets.zero,
      minTileHeight: 64,
      enabled: !_busy,
      leading: Icon(switch (mode) {
        'off' => Icons.notifications_off_outlined,
        'escalation' => Icons.notifications_paused_outlined,
        'ring' => Icons.notifications_active_outlined,
        _ => Icons.notifications_none,
      }),
      title: Text(name),
      subtitle: Text(_modeName(context.tr, me, mode, own: own)),
      trailing: const Icon(Icons.chevron_right),
      onTap: () => unawaited(_choose(me, branch, name, mode, own: own)),
    );
  }

  static String _modeName(
    AppL10n tr,
    Bootstrap me,
    String? mode, {
    required bool own,
  }) => switch (mode) {
    'ring' || 'escalation' || 'off' => tr.t('alertSettings.mode.$mode'),
    _ when own => tr.t('alertSettings.mode.asAll'),
    _ => tr.t('alertSettings.mode.default'),
  };

  Future<void> _choose(
    Bootstrap me,
    int? branch,
    String name,
    String? now, {
    required bool own,
  }) async {
    final AppL10n tr = context.tr;
    final (String?,)? chosen = await showModalBottomSheet<(String?,)>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      showDragHandle: true,
      builder: (BuildContext context) => ListView(
        shrinkWrap: true,
        padding: const EdgeInsets.only(bottom: 16),
        children: <Widget>[
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
            child: Semantics(
              header: true,
              child: Text(
                name,
                style: RzType.title.copyWith(color: context.rz.fg),
              ),
            ),
          ),
          for (final String? mode in const <String?>[
            'ring',
            'escalation',
            'off',
            null,
          ])
            ListTile(
              key: Key('alarm-mode-${mode ?? 'default'}'),
              minTileHeight: 64,
              selected: mode == now,
              title: Text(_modeName(tr, me, mode, own: own)),
              subtitle: Text(
                tr.t(
                  mode != null
                      ? 'alertSettings.mode.$mode.text'
                      : own
                      ? 'alertSettings.mode.asAll.text'
                      : me.role == PartnerRole.owner
                      ? 'alertSettings.mode.default.owner'
                      : 'alertSettings.mode.default.manager',
                ),
              ),
              trailing: mode == now ? const Icon(Icons.check) : null,
              onTap: () => Navigator.of(context).pop((mode,)),
            ),
        ],
      ),
    );
    // Also when it is what the page shows: another phone may have changed it since
    if (chosen == null || !mounted) return;
    await _save(branch, chosen.$1, <int>{
      for (final PartnerBranch b in me.branches) b.id,
    });
  }

  // --- other stores of the same number --------------------------------------------------------------------------------

  List<Widget> _storesPart(BuildContext context, Bootstrap me) {
    final AppL10n tr = context.tr;
    final List<LinkedStoreInfo> linked = me.linkedStores;
    return <Widget>[
      SectionHeading(tr.t('alertSettings.stores')),
      if (linked.isNotEmpty) ...<Widget>[
        Notice(
          key: const Key('alarm-linked'),
          text: tr.t('alertSettings.linked', <String, Object?>{
            'stores': linked.map((LinkedStoreInfo s) => s.name).join(', '),
          }),
        ),
        const SizedBox(height: 8),
      ],
      // The server does not say that a store is missing from the list (a sign-in from before the SMS proof is not
      // linked): so the way to link it is always here. Not while the person is away: then nothing is linked, and a new
      // sign-in would not change it.
      if (linked.isNotEmpty || _awayUntil == null) ...<Widget>[
        Text(
          tr.t(
            linked.isEmpty
                ? 'alertSettings.notLinked'
                : 'alertSettings.notAllLinked',
          ),
          key: const Key('alarm-relink'),
          style: RzType.body.copyWith(color: context.rz.fgMuted),
        ),
        const SizedBox(height: 8),
      ],
      OutlinedButton(
        key: const Key('alarm-switch-account'),
        onPressed: () => unawaited(signOutByHand(context)),
        child: Text(
          tr.t('alertSettings.switchAccount'),
          textAlign: TextAlign.center,
        ),
      ),
    ];
  }
}
