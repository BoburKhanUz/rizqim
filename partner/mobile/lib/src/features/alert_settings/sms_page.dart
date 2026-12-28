import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/load_view.dart';
import '../../shell/notice.dart';
import '../../shell/session_builder.dart';
import '../../shell/store_time.dart';
import 'routes.dart';
import 'sms_phone_page.dart';
import 'sms_words.dart';

/// The SMS of an unanswered alarm: on or off, and the extra numbers that get it. Of one branch: with several the person
/// chooses which. Whoever handles orders may read it; only `settings.manage` (the owner) finds something to press.
class SmsPage extends StatefulWidget {
  const SmsPage({super.key});

  @override
  State<SmsPage> createState() => _SmsPageState();
}

class _SmsPageState extends State<SmsPage> {
  /// `null`: not chosen here, the one of the shell counts.
  int? _chosen;

  Future<SmsSettings> _load(int branch) async {
    final PartnerData data = PartnerScope.of(context).data;
    final AppL10n tr = context.tr;
    try {
      return await data.smsSettings.load(branch);
    } on PartnerException catch (e) {
      // The branch or the right is gone: the next bootstrap says so
      if (e.isForbidden || e.reason == PartnerRefusal.notFound) {
        unawaited(data.refresh());
      }
      throw smsWorded(tr, e);
    }
  }

  PartnerBranch? _branch(Bootstrap me, int? shell) {
    for (final int? id in <int?>[_chosen, me.branchId, shell]) {
      for (final PartnerBranch b in me.branches) {
        if (b.id == id) return b;
      }
    }
    return me.branches.isEmpty ? null : me.branches.first;
  }

  Future<void> _choose(List<PartnerBranch> branches, int now) async {
    final int? id = await showModalBottomSheet<int>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      showDragHandle: true,
      builder: (BuildContext context) => ListView(
        shrinkWrap: true,
        padding: const EdgeInsets.only(bottom: 16),
        children: <Widget>[
          for (final PartnerBranch b in branches)
            ListTile(
              key: Key('sms-branch-${b.id}'),
              minTileHeight: 56,
              selected: b.id == now,
              title: Text(b.name, style: RzType.headline),
              trailing: b.id == now ? const Icon(Icons.check) : null,
              onTap: () => Navigator.of(context).pop(b.id),
            ),
        ],
      ),
    );
    if (id != null && mounted) setState(() => _chosen = id);
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: Text(context.tr.t('alertSettings.sms.page'))),
    body: SafeArea(
      child: SessionBuilder(
        builder: (BuildContext context, SessionRepository session) {
          final AppL10n tr = context.tr;
          final Bootstrap? me = session.bootstrap;
          if (me == null) return const SizedBox.shrink();
          final PartnerBranch? branch = _branch(me, session.branchId);
          final bool reads = session.can(PartnerPermission.ordersManage);
          if (branch == null || !reads) {
            return SingleChildScrollView(
              padding: const EdgeInsets.all(16),
              child: Notice(
                key: const Key('sms-nothing'),
                tone: NoticeTone.warning,
                text: tr.t(
                  reads
                      ? 'alertSettings.sms.noBranch'
                      : 'alertSettings.sms.noRight',
                ),
              ),
            );
          }
          final bool several = me.branchId == null && me.branches.length > 1;
          return Column(
            children: <Widget>[
              if (several)
                Material(
                  color: context.rz.brandSoft,
                  child: ListTile(
                    key: const Key('sms-branch'),
                    minTileHeight: 56,
                    textColor: context.rz.brandSoftFg,
                    iconColor: context.rz.brandSoftFg,
                    leading: const Icon(Icons.storefront_outlined),
                    title: Text(branch.name, style: RzType.headline),
                    subtitle: Text(tr.t('alertSettings.sms.oneBranch')),
                    trailing: const Icon(Icons.expand_more),
                    onTap: () => unawaited(_choose(me.branches, branch.id)),
                  ),
                ),
              Expanded(
                child: LoadView<SmsSettings>(
                  // Nothing of one branch stays under the name of another
                  key: ValueKey<(int, int)>((me.userId, branch.id)),
                  load: () => _load(branch.id),
                  builder:
                      (
                        BuildContext context,
                        SmsSettings s,
                        LoadViewState<SmsSettings> view,
                      ) => <Widget>[
                        _Sms(
                          key: const ValueKey<String>('sms-content'),
                          settings: s,
                          branchName: several ? branch.name : null,
                          timezone: me.timezone,
                          mayChange: session.can(
                            PartnerPermission.settingsManage,
                          ),
                          onChanged: view.show,
                          reload: view.reload,
                        ),
                      ],
                ),
              ),
            ],
          );
        },
      ),
    ),
  );
}

/// Every change goes to the server at once. When its answer is lost the settings are read again, and until that is done
/// the page says that it does not know instead of showing the old ones.
class _Sms extends StatefulWidget {
  const _Sms({
    super.key,
    required this.settings,
    required this.branchName,
    required this.timezone,
    required this.mayChange,
    required this.onChanged,
    required this.reload,
  });

  final SmsSettings settings;

  /// `null`: there is only one.
  final String? branchName;
  final String timezone;
  final bool mayChange;
  final ValueChanged<SmsSettings> onChanged;

  /// Reads [settings] again.
  final Future<void> Function() reload;

  @override
  State<_Sms> createState() => _SmsState();
}

class _SmsState extends State<_Sms> {
  bool _busy = false;
  PartnerException? _problem;

  /// A change was made or not, and [_Sms.settings] are still those from before it.
  bool _unsure = false;
  bool _reread = false;
  StreamSubscription<void>? _answers;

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
  void didUpdateWidget(_Sms old) {
    super.didUpdateWidget(old);
    // Also when the person pressed "try again"
    if (_unsure && !identical(old.settings, widget.settings)) {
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

  Future<void> _change(Future<SmsSettings> Function() request) async {
    if (_busy) return;
    setState(() {
      _busy = true;
      _problem = null;
      _reread = false;
    });
    try {
      widget.onChanged(await request());
    } on PartnerException catch (e) {
      if (!mounted) return;
      setState(() {
        _unsure = e.leavesUnsure;
        // "Not known" says it already
        _problem = _unsure ? null : e;
      });
      if (e.isForbidden) unawaited(_data.refresh());
      if (_unsure) await widget.reload();
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<bool> _sure({
    required String title,
    required String text,
    required String yes,
  }) async =>
      await showDialog<bool>(
        context: context,
        builder: (BuildContext context) => AlertDialog(
          scrollable: true,
          title: Text(title),
          content: Text(text),
          actions: <Widget>[
            TextButton(
              key: const Key('sms-ask-cancel'),
              onPressed: () => Navigator.of(context).pop(false),
              style: TextButton.styleFrom(minimumSize: const Size(64, 48)),
              child: Text(context.tr.t('common.cancel')),
            ),
            FilledButton(
              key: const Key('sms-ask-yes'),
              onPressed: () => Navigator.of(context).pop(true),
              child: Text(yes),
            ),
          ],
        ),
      ) ??
      false;

  Future<void> _switch(bool on) async {
    final AppL10n tr = context.tr;
    if (!on &&
        !await _sure(
          title: tr.t('alertSettings.sms.off.ask'),
          text: tr.t('alertSettings.sms.off.text'),
          yes: tr.t('alertSettings.sms.off.yes'),
        )) {
      return;
    }
    if (!mounted) return;
    await _change(
      () => _data.smsSettings.setEnabled(widget.settings.branchId, value: on),
    );
  }

  Future<void> _remove(SmsPhone phone) async {
    final AppL10n tr = context.tr;
    final bool sure = await _sure(
      title: tr.t('alertSettings.sms.remove.ask'),
      text: tr.t('alertSettings.sms.remove.text', <String, Object?>{
        'phone': phone.phone,
      }),
      yes: tr.t('alertSettings.sms.remove'),
    );
    if (!sure || !mounted) return;
    await _change(
      () => _data.smsSettings.remove(widget.settings.branchId, phone),
    );
  }

  Future<void> _add() async {
    final Object? answer = await Navigator.of(context).pushNamed<Object?>(
      smsPhoneRoute,
      arguments: SmsPhoneArgs(
        settings: widget.settings,
        branchName: widget.branchName,
      ),
    );
    if (!mounted) return;
    setState(() {
      _problem = null;
      _reread = false;
      _unsure = answer == smsPhoneUnsure;
    });
    if (answer is SmsSettings) {
      widget.onChanged(answer);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(context.tr.t('alertSettings.sms.added'))),
      );
    } else {
      // A colleague may have changed the list meanwhile
      await _readAgain();
    }
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        if (_problem case final PartnerException e) ...<Widget>[
          Notice(
            key: const Key('sms-problem'),
            tone: NoticeTone.danger,
            text: smsErrorText(tr, e),
          ),
          const SizedBox(height: 8),
        ],
        if (_reread) ...<Widget>[
          Notice(
            key: const Key('sms-reread'),
            tone: NoticeTone.warning,
            text: tr.t('alertSettings.reread'),
          ),
          const SizedBox(height: 8),
        ],
        if (_busy) const LinearProgressIndicator(),
        if (_unsure)
          Notice(
            key: const Key('sms-unsure'),
            tone: NoticeTone.warning,
            text: tr.t('alertSettings.unsure'),
          )
        else
          ..._settings(context, widget.settings),
      ],
    );
  }

  List<Widget> _settings(BuildContext context, SmsSettings s) {
    final AppL10n tr = context.tr;
    final TextStyle muted = RzType.body.copyWith(color: context.rz.fgMuted);
    final Widget title = Text(tr.t('alertSettings.sms.switch'));
    final Text state = Text(
      tr.t(s.enabled ? 'alertSettings.sms.on' : 'alertSettings.sms.off'),
    );
    return <Widget>[
      if (!widget.mayChange) ...<Widget>[
        Notice(
          key: const Key('sms-read-only'),
          text: tr.t('alertSettings.sms.readOnly'),
        ),
        const SizedBox(height: 8),
      ],
      if (widget.mayChange)
        SwitchListTile(
          key: const Key('sms-switch'),
          contentPadding: EdgeInsets.zero,
          title: title,
          subtitle: state,
          value: s.enabled,
          onChanged: _busy ? null : (bool on) => unawaited(_switch(on)),
        )
      else
        ListTile(
          key: const Key('sms-state'),
          contentPadding: EdgeInsets.zero,
          leading: Icon(
            s.enabled ? Icons.sms_outlined : Icons.speaker_notes_off_outlined,
          ),
          title: title,
          subtitle: state,
        ),
      const SizedBox(height: 4),
      if (s.enabled) ...<Widget>[
        Text(
          tr.t('alertSettings.sms.who'),
          key: const Key('sms-who'),
          style: RzType.body.copyWith(color: context.rz.fg),
        ),
        const SizedBox(height: 8),
        Text(
          tr.t('alertSettings.sms.offMeans'),
          key: const Key('sms-off-means'),
          style: muted,
        ),
      ] else ...<Widget>[
        Notice(
          key: const Key('sms-is-off'),
          tone: NoticeTone.warning,
          text: tr.t('alertSettings.sms.isOff'),
        ),
        const SizedBox(height: 8),
        Text(
          tr.t('alertSettings.sms.whoIfOn'),
          key: const Key('sms-who'),
          style: muted,
        ),
      ],
      SectionHeading(tr.t('alertSettings.sms.phones')),
      if (s.phones.isEmpty)
        Text(
          tr.t('alertSettings.sms.noPhones'),
          key: const Key('sms-no-phones'),
          style: muted,
        ),
      for (final SmsPhone p in s.phones) _phone(context, p),
      if (widget.mayChange) ...<Widget>[
        const SizedBox(height: 12),
        if (s.isFull)
          Text(
            tr.t('alertSettings.sms.full', <String, Object?>{'n': s.maxPhones}),
            key: const Key('sms-full'),
            style: muted,
          )
        else
          OutlinedButton.icon(
            key: const Key('sms-add'),
            onPressed: _busy ? null : () => unawaited(_add()),
            icon: const Icon(Icons.add),
            label: Text(
              tr.t('alertSettings.sms.add'),
              textAlign: TextAlign.center,
            ),
          ),
      ],
    ];
  }

  Widget _phone(BuildContext context, SmsPhone p) {
    final AppL10n tr = context.tr;
    return ListTile(
      key: Key('sms-phone-${p.n}'),
      contentPadding: EdgeInsets.zero,
      leading: const Icon(Icons.phone_outlined),
      // On one line: a number broken in two is hard to read
      title: FittedBox(
        fit: BoxFit.scaleDown,
        alignment: AlignmentDirectional.centerStart,
        child: Text(p.phone, maxLines: 1),
      ),
      subtitle: switch (p.verifiedAt) {
        // Two numbers may look the same behind the stars
        final DateTime at => Text(
          tr.t('alertSettings.sms.since', <String, Object?>{
            'day': momentLabel(
              tr,
              at,
              now: _data.clock.now(),
              timezone: widget.timezone,
            ),
          }),
        ),
        null => null,
      },
      trailing: widget.mayChange
          ? IconButton(
              key: Key('sms-remove-${p.n}'),
              tooltip: tr.t('alertSettings.sms.remove.hint', <String, Object?>{
                'phone': p.phone,
              }),
              icon: const Icon(Icons.delete_outline),
              onPressed: _busy ? null : () => unawaited(_remove(p)),
            )
          : null,
    );
  }
}
