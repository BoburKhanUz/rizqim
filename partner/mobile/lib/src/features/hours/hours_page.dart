import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/notice.dart';
import '../../shell/store_time.dart';
import '../orders/order_widgets.dart' show LoadingPanel, ReadFailedPanel;
import 'hours_words.dart';
import 'pause_bar.dart' show BranchesBuilder;
import 'routes.dart';

/// The working hours of one branch, the same every day. A person of several branches chooses one first; [branchId] is
/// that one.
class HoursPage extends StatelessWidget {
  const HoursPage({super.key, this.branchId});

  final int? branchId;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    return Scaffold(
      appBar: AppBar(title: Text(tr.t('hours.title'))),
      body: SafeArea(
        child: BranchesBuilder(
          builder:
              (
                BuildContext context,
                SessionRepository session,
                BranchesRepository branches,
              ) {
                if (!session.can(PartnerPermission.branchesManage)) {
                  return Center(
                    child: SingleChildScrollView(
                      child: EmptyState(
                        icon: Icons.lock_outline,
                        title: tr.t('hours.noRights'),
                      ),
                    ),
                  );
                }
                if (!branches.loaded) {
                  final PartnerException? problem = branches.problem;
                  return problem == null
                      ? const LoadingPanel()
                      : ReadFailedPanel(
                          problem: problem,
                          onRetry: () => unawaited(branches.read()),
                        );
                }
                final StoreBranch? one = branchId == null
                    ? branches.all.length == 1
                          ? branches.all.single
                          : null
                    : branches.find(branchId);
                if (one != null) {
                  return _Editor(
                    key: ValueKey<int>(one.id),
                    branch: one,
                    named: branches.all.length > 1,
                  );
                }
                if (branchId != null || branches.all.isEmpty) {
                  return Center(
                    child: SingleChildScrollView(
                      child: EmptyState(
                        icon: Icons.storefront_outlined,
                        title: tr.t('hours.branchGone'),
                      ),
                    ),
                  );
                }
                return ListView(
                  padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
                  children: <Widget>[
                    Text(
                      tr.t('hours.which'),
                      style: RzType.body.copyWith(color: context.rz.fgMuted),
                    ),
                    for (final StoreBranch b in branches.all)
                      ListTile(
                        key: Key('hours-branch-${b.id}'),
                        contentPadding: EdgeInsets.zero,
                        minTileHeight: 56,
                        title: Text(b.name, style: RzType.headline),
                        subtitle: Text(hoursWord(tr, b.hours)),
                        trailing: const Icon(Icons.chevron_right),
                        onTap: () => Navigator.of(context)
                            .pushNamed<Object?>(hoursRoute, arguments: b.id),
                      ),
                  ],
                );
              },
        ),
      ),
    );
  }
}

class _Editor extends StatefulWidget {
  const _Editor({super.key, required this.branch, required this.named});

  final StoreBranch branch;
  final bool named;

  @override
  State<_Editor> createState() => _EditorState();
}

class _EditorState extends State<_Editor> {
  /// The hours the form was filled from; those of the server may be others by now.
  late BranchHours _from = widget.branch.hours;
  late bool _allDay;
  late String _open;
  late String _close;
  bool _busy = false;
  PartnerException? _problem;

  /// The answer to a change to these was lost, until the branch has been read.
  BranchHours? _wanted;
  bool _notDone = false;
  bool _saved = false;

  @override
  void initState() {
    super.initState();
    _fill(widget.branch.hours);
  }

  /// Round the clock: the times wait for the switch.
  void _fill(BranchHours h) {
    _from = h;
    _allDay = h.isAllDay;
    _open = h.open ?? '09:00';
    _close = h.close ?? '23:00';
  }

  BranchHours get _typed => _allDay
      ? BranchHours.allDay(timezone: widget.branch.hours.timezone)
      : BranchHours(
          open: _open,
          close: _close,
          timezone: widget.branch.hours.timezone,
        );
  bool get _dirty => _typed != _from;

  @override
  void didUpdateWidget(_Editor old) {
    super.didUpdateWidget(old);
    _look();
  }

  /// The branch was read again: did the change whose answer was lost go on, did somebody else change the hours?
  void _look() {
    if (_busy) return;
    final BranchHours now = widget.branch.hours;
    final BranchHours? wanted = _wanted;
    if (wanted != null &&
        !PartnerScope.of(context).data.branches.isUnsure(widget.branch.id)) {
      _wanted = null;
      _problem = null;
      _saved = now == wanted;
      _notDone = !_saved;
    }
    if (now == _from) return;
    if (!_dirty || now == _typed) {
      _fill(now);
    }
  }

  void _edit(VoidCallback change) => setState(() {
    change();
    _saved = false;
    _notDone = false;
    _problem = null;
  });

  Future<void> _pick({required bool open}) async {
    final List<int> at = (open ? _open : _close)
        .split(':')
        .map(int.parse)
        .toList();
    final TimeOfDay? t = await showTimePicker(
      context: context,
      initialTime: TimeOfDay(hour: at[0], minute: at[1]),
      helpText: context.tr.t(open ? 'hours.open' : 'hours.close'),
      builder: (BuildContext context, Widget? child) => MediaQuery(
        data: MediaQuery.of(context).copyWith(alwaysUse24HourFormat: true),
        child: child!,
      ),
    );
    if (t == null || !mounted) return;
    final String time =
        '${'${t.hour}'.padLeft(2, '0')}:${'${t.minute}'.padLeft(2, '0')}';
    _edit(() => open ? _open = time : _close = time);
  }

  Future<void> _save() async {
    if (_busy) return;
    final BranchHours wanted = _typed;
    final BranchesRepository branches = PartnerScope.of(context).data.branches;
    _edit(() => _busy = true);
    try {
      final StoreBranch now = await branches.setHours(widget.branch.id, wanted);
      if (!mounted) return;
      _fill(now.hours);
      _saved = true;
    } on PartnerException catch (e) {
      if (!mounted) return;
      _problem = e.failure == ApiFailure.sessionEnded ? null : e;
      if (branches.isUnsure(widget.branch.id)) _wanted = wanted;
    } finally {
      if (mounted) {
        setState(() {
          _busy = false;
          _look();
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final PartnerData data = PartnerScope.of(context).data;
    final StoreBranch b = widget.branch;
    final DateTime now = data.clock.now();
    final BranchHours typed = _typed;
    final bool unsure = data.branches.isUnsure(b.id);
    final bool changed = _dirty && b.hours != _from && b.hours != typed;
    return RefreshIndicator(
      onRefresh: data.refresh,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
        physics: const AlwaysScrollableScrollPhysics(),
        children: <Widget>[
          if (widget.named)
            Text(b.name, style: RzType.title.copyWith(color: c.fg)),
          Text(
            tr.t('hours.text'),
            style: RzType.body.copyWith(color: c.fgMuted),
          ),
          const SizedBox(height: 12),
          if (_problem != null || _notDone)
            _Gap(
              Notice(
                key: const Key('hours-problem'),
                tone: NoticeTone.danger,
                text: _problem == null
                    ? tr.t('hours.notSaved')
                    : changeErrorText(tr, _problem!),
                actionLabel: unsure ? tr.t('hours.check') : null,
                onAction: unsure ? () => unawaited(data.refresh()) : null,
              ),
            ),
          if (_saved && !_dirty)
            _Gap(
              Notice(key: const Key('hours-saved'), text: tr.t('hours.saved')),
            ),
          if (changed)
            _Gap(
              Notice(
                key: const Key('hours-changed'),
                tone: NoticeTone.warning,
                text: tr.t('hours.changed', <String, Object?>{
                  'hours': hoursWord(tr, b.hours),
                }),
                actionKey: const Key('hours-take'),
                actionLabel: tr.t('hours.take'),
                onAction: () => _edit(() => _fill(b.hours)),
              ),
            ),
          SwitchListTile(
            key: const Key('hours-all-day'),
            contentPadding: EdgeInsets.zero,
            title: Text(tr.t('hours.allDay'), style: RzType.headline),
            value: _allDay,
            onChanged: _busy ? null : (bool on) => _edit(() => _allDay = on),
          ),
          if (!_allDay) ...<Widget>[
            const SizedBox(height: 4),
            _TimeRow(
              key: const Key('hours-open'),
              label: tr.t('hours.open'),
              time: _open,
              onTap: _busy ? null : () => unawaited(_pick(open: true)),
            ),
            const SizedBox(height: 8),
            _TimeRow(
              key: const Key('hours-close'),
              label: tr.t('hours.close'),
              time: _close,
              onTap: _busy ? null : () => unawaited(_pick(open: false)),
            ),
            const SizedBox(height: 8),
            if (typed.isOvernight)
              _Hint(
                key: const Key('hours-overnight'),
                tr.t('hours.overnight', <String, Object?>{'time': _close}),
              ),
            if (typed.isAllDay)
              _Hint(key: const Key('hours-equal'), tr.t('hours.equal')),
          ],
          if (_dirty && typed.isOutside(now))
            _Hint(
              key: const Key('hours-closes-now'),
              tr.t('hours.closesNow'),
              warning: true,
            ),
          if (b.pausedUntil case final DateTime until)
            _Hint(
              key: const Key('hours-paused'),
              tr.t('hours.paused', <String, Object?>{
                'time': momentLabel(
                  tr,
                  until,
                  now: now,
                  timezone: b.hours.timezone,
                ),
              }),
            ),
          const SizedBox(height: 16),
          FilledButton(
            key: const Key('hours-save'),
            onPressed: _busy || !_dirty ? null : () => unawaited(_save()),
            child: Text(tr.t(_busy ? 'hours.saving' : 'hours.save')),
          ),
        ],
      ),
    );
  }
}

class _Gap extends StatelessWidget {
  const _Gap(this.child);

  final Widget child;

  @override
  Widget build(BuildContext context) =>
      Padding(padding: const EdgeInsets.only(bottom: 12), child: child);
}

class _TimeRow extends StatelessWidget {
  const _TimeRow({
    super.key,
    required this.label,
    required this.time,
    required this.onTap,
  });

  final String label;
  final String time;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return MergeSemantics(
      child: Semantics(
        button: true,
        child: Material(
          color: c.surface2,
          borderRadius: BorderRadius.circular(RzRadius.card),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: onTap,
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
              child: Row(
                children: <Widget>[
                  Expanded(
                    child: Text(
                      label,
                      style: RzType.headline.copyWith(color: c.fg),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Text(time, style: RzType.title.copyWith(color: c.fg)),
                  const SizedBox(width: 8),
                  Icon(Icons.edit_outlined, size: 20, color: c.fgMuted),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _Hint extends StatelessWidget {
  const _Hint(this.text, {super.key, this.warning = false});

  final String text;
  final bool warning;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final Color color = warning ? c.danger : c.fgMuted;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Icon(
            warning ? Icons.warning_amber_rounded : Icons.info_outline,
            size: 20,
            color: color,
          ),
          const SizedBox(width: 8),
          Expanded(
            child: Text(text, style: RzType.body.copyWith(color: color)),
          ),
        ],
      ),
    );
  }
}
