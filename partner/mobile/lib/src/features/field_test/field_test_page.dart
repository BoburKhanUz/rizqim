import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';

import '../../l10n/l10n.dart';
import '../../platform/alert_platform.dart';
import '../../platform/push.dart';
import '../../services.dart';
import 'field_test_controller.dart';

/// The field test of docs/PHASE8_PLAN.md 4.8: the push token and the sign-in (so the server can reach this phone),
/// the phone's state, the two sound paths and the two ways of ringing, the counters read from the receipt journal,
/// and the share button. The alarm itself is Kotlin's and rings with this screen, and the whole app, closed.
class FieldTestPage extends StatefulWidget {
  const FieldTestPage({super.key});

  @override
  State<FieldTestPage> createState() => _FieldTestPageState();
}

class _FieldTestPageState extends State<FieldTestPage>
    with WidgetsBindingObserver {
  FieldTestController? _controller;
  final TextEditingController _phone = TextEditingController(text: '+998');
  final TextEditingController _code = TextEditingController();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _controller ??= FieldTestController(PartnerScope.of(context))..load();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    // Back from the system settings or from a locked screen: the state and the counters have changed
    if (state == AppLifecycleState.resumed) _controller?.refresh();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _controller?.dispose();
    _phone.dispose();
    _code.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final FieldTestController c = _controller!;
    return Scaffold(
      appBar: AppBar(
        title: Text(tr.t('fieldTest.title')),
        actions: <Widget>[
          IconButton(
            key: const Key('field-refresh'),
            tooltip: tr.t('fieldTest.refresh'),
            icon: const Icon(Icons.refresh),
            onPressed: c.refresh,
          ),
        ],
      ),
      body: SafeArea(
        child: ListenableBuilder(
          listenable: c,
          builder: (BuildContext context, Widget? _) => ListView(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
            children: <Widget>[
              ..._server(context, tr, c),
              ..._signIn(context, tr, c),
              ..._phoneState(context, tr, c),
              if (c.fieldTest) ..._mode(context, tr, c),
              ..._actions(context, tr, c),
              ..._counters(context, tr, c),
              ..._result(context, tr, c),
            ],
          ),
        ),
      ),
    );
  }

  List<Widget> _server(
    BuildContext context,
    AppL10n tr,
    FieldTestController c,
  ) {
    final PartnerServices services = PartnerScope.of(context);
    return <Widget>[
      Text(
        tr.t('fieldTest.build', <String, Object?>{'build': services.buildName}),
        key: const Key('field-build'),
      ),
      const SizedBox(height: 8),
      if (c.isFakeServer)
        _Banner(
          key: const Key('field-server-fake'),
          icon: Icons.science_outlined,
          text: tr.t('fieldTest.serverFake'),
          warning: true,
        )
      else
        _Line(
          key: const Key('field-server-real'),
          icon: Icons.cloud_done_outlined,
          text: tr.t('fieldTest.serverReal'),
        ),
      _Line(
        key: const Key('field-push'),
        icon: c.pushOn ? Icons.notifications_active : Icons.notifications_off,
        text: tr.t(c.pushOn ? 'fieldTest.pushOn' : 'fieldTest.pushOff'),
        bad: !c.pushOn,
      ),
      if (c.pushOn)
        _Line(
          key: const Key('field-token'),
          icon: Icons.key_outlined,
          text: c.token == null
              ? tr.t('fieldTest.tokenNone')
              : '${tr.t('fieldTest.token', <String, Object?>{'token': shortToken(c.token)})}'
                    ' · ${tr.t(c.tokenSent ? 'fieldTest.tokenSent' : 'fieldTest.tokenNotSent')}',
          bad: c.token == null,
          // the full token leaves the phone only from a field-test build
          trailing: c.token == null || !c.fieldTest
              ? null
              : IconButton(
                  key: const Key('field-token-share'),
                  tooltip: tr.t('fieldTest.tokenShare'),
                  icon: const Icon(Icons.ios_share),
                  onPressed: c.shareToken,
                ),
        ),
    ];
  }

  List<Widget> _signIn(
    BuildContext context,
    AppL10n tr,
    FieldTestController c,
  ) {
    final PartnerServer server = PartnerScope.of(context).server;
    final String? uuid = c.deviceUuid;
    return <Widget>[
      _Header(tr.t('fieldTest.signIn')),
      if (uuid != null) ...<Widget>[
        _Line(
          icon: Icons.person_outline,
          text: c.signedIn == null
              ? tr.t('fieldTest.signedInKept')
              : tr.t('fieldTest.signedInAs', <String, Object?>{
                  'name': c.signedIn!.userName,
                  'store': c.signedIn!.storeName ?? '-',
                }),
        ),
        SelectableText(
          tr.t('fieldTest.deviceUuid', <String, Object?>{'uuid': uuid}),
          key: const Key('field-device-uuid'),
        ),
        const SizedBox(height: 8),
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: OutlinedButton(
            key: const Key('field-sign-out'),
            onPressed: c.busy ? null : c.signOut,
            child: Text(tr.t('fieldTest.signOut')),
          ),
        ),
      ] else ...<Widget>[
        if (server is DemoPartnerServer)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: Text(
              tr.t('fieldTest.fakeCodeHint', <String, Object?>{
                'code': server.code,
              }),
              style: Theme.of(context).textTheme.bodySmall,
            ),
          ),
        TextField(
          key: const Key('field-phone'),
          controller: _phone,
          keyboardType: TextInputType.phone,
          autofillHints: const <String>[AutofillHints.telephoneNumber],
          decoration: InputDecoration(labelText: tr.t('fieldTest.phone')),
        ),
        const SizedBox(height: 8),
        if (c.codeSent) ...<Widget>[
          TextField(
            key: const Key('field-code'),
            controller: _code,
            keyboardType: TextInputType.number,
            autofillHints: const <String>[AutofillHints.oneTimeCode],
            decoration: InputDecoration(labelText: tr.t('fieldTest.code')),
          ),
          const SizedBox(height: 8),
        ],
        Wrap(
          spacing: 8,
          runSpacing: 8,
          children: <Widget>[
            OutlinedButton(
              key: const Key('field-send-code'),
              onPressed: c.busy ? null : () => c.sendCode(_phone.text),
              child: Text(tr.t('fieldTest.sendCode')),
            ),
            if (c.codeSent)
              FilledButton(
                key: const Key('field-verify'),
                onPressed: c.busy
                    ? null
                    : () => c.verify(_phone.text, _code.text),
                child: Text(tr.t('fieldTest.verify')),
              ),
          ],
        ),
      ],
      if (c.error != null)
        Padding(
          padding: const EdgeInsets.only(top: 8),
          child: Text(
            c.error!.key != null
                ? tr.t(c.error!.key!)
                : tr.reason(c.error!.reason, fallback: c.error!.message ?? ''),
            key: const Key('field-error'),
            style: TextStyle(color: Theme.of(context).colorScheme.error),
          ),
        ),
    ];
  }

  List<Widget> _phoneState(
    BuildContext context,
    AppL10n tr,
    FieldTestController c,
  ) {
    final AlertStatus s = c.status;
    if (!s.known) {
      return <Widget>[
        _Header(tr.t('fieldTest.phoneState')),
        if (c.loaded)
          _Line(
            key: const Key('field-state-unknown'),
            icon: Icons.help_outline,
            text: tr.t('fieldTest.stateUnknown'),
            bad: true,
          ),
      ];
    }
    final AlertChannelState ring = s.ringChannel;
    final Map<String, Object?> importance = <String, Object?>{
      'importance': ring.importance ?? '-',
    };
    return <Widget>[
      _Header(tr.t('fieldTest.phoneState')),
      _Line(
        icon: Icons.phone_android,
        text: tr.t('fieldTest.phoneModel', <String, Object?>{
          'model': '${s.manufacturer} ${s.model}',
          'release': s.release,
        }),
      ),
      _Line(
        key: const Key('field-notifications'),
        icon: s.notificationsEnabled ? Icons.check_circle_outline : Icons.block,
        text: tr.t(
          s.notificationsEnabled
              ? 'fieldTest.notificationsOn'
              : 'fieldTest.notificationsOff',
        ),
        bad: !s.notificationsEnabled,
        trailing: s.notificationsEnabled
            ? null
            : TextButton(
                key: const Key('field-allow'),
                onPressed: c.askNotifications,
                child: Text(tr.t('fieldTest.allow')),
              ),
      ),
      _Line(
        key: const Key('field-channel'),
        // The fallback's channel is silent on purpose: the service plays the sound
        icon: s.canRing ? Icons.volume_up_outlined : Icons.volume_off,
        text: tr.t(
          s.canRing ? 'fieldTest.channelOk' : 'fieldTest.channelQuiet',
          importance,
        ),
        bad: !s.canRing,
        trailing: IconButton(
          key: const Key('field-channel-settings'),
          tooltip: tr.t('fieldTest.channelSettings'),
          icon: const Icon(Icons.tune),
          onPressed: () => PartnerScope.of(context).alerts
              .openNotificationSettings(
                s.v2 ? 'service' : (s.path == 'plain' ? 'plain' : 'alarm'),
              ),
        ),
      ),
      if (!s.v2 && ring.sound && !ring.ownSound)
        _Line(
          icon: Icons.music_off_outlined,
          text: tr.t('fieldTest.channelOtherSound'),
          bad: true,
        ),
      _Line(
        key: const Key('field-dnd'),
        icon: s.dnd
            ? Icons.do_not_disturb_on_outlined
            : Icons.notifications_none,
        text: s.dnd
            ? tr.t('fieldTest.dndOn', <String, Object?>{
                'filter': s.interruptionFilter,
              })
            : tr.t('fieldTest.dndOff'),
      ),
      _Line(
        key: const Key('field-volume'),
        icon: Icons.alarm,
        text: s.alarmVolume == 0
            ? tr.t('fieldTest.alarmVolumeZero')
            : tr.t('fieldTest.alarmVolume', <String, Object?>{
                'volume': s.alarmVolume,
                'max': s.alarmVolumeMax,
              }),
        bad: s.alarmVolume == 0,
      ),
      _Line(
        icon: Icons.battery_std,
        text: tr.t(
          s.batteryUnrestricted
              ? 'fieldTest.batteryFree'
              : 'fieldTest.batteryLimited',
        ),
        trailing: IconButton(
          key: const Key('field-battery-settings'),
          tooltip: tr.t('fieldTest.batterySettings'),
          icon: const Icon(Icons.tune),
          onPressed: PartnerScope.of(context).alerts.openBatterySettings,
        ),
      ),
      if (s.powerSave)
        _Line(icon: Icons.battery_saver, text: tr.t('fieldTest.powerSave')),
    ];
  }

  List<Widget> _mode(BuildContext context, AppL10n tr, FieldTestController c) {
    final AlertStatus s = c.status;
    return <Widget>[
      _Header(tr.t('fieldTest.mode')),
      SegmentedButton<String>(
        key: const Key('field-path'),
        showSelectedIcon: false,
        segments: <ButtonSegment<String>>[
          ButtonSegment<String>(
            value: 'alarm',
            label: Text(tr.t('fieldTest.pathAlarm')),
          ),
          ButtonSegment<String>(
            value: 'plain',
            label: Text(tr.t('fieldTest.pathPlain')),
          ),
        ],
        selected: <String>{s.path},
        onSelectionChanged: (Set<String> v) => c.setPath(v.first),
      ),
      const SizedBox(height: 8),
      SegmentedButton<String>(
        key: const Key('field-variant'),
        showSelectedIcon: false,
        segments: <ButtonSegment<String>>[
          ButtonSegment<String>(
            value: 'auto',
            label: Text(tr.t('fieldTest.vAuto')),
          ),
          ButtonSegment<String>(
            value: 'off',
            label: Text(tr.t('fieldTest.v1')),
          ),
          ButtonSegment<String>(value: 'on', label: Text(tr.t('fieldTest.v2'))),
        ],
        selected: <String>{s.v2Mode},
        onSelectionChanged: (Set<String> v) => c.setV2(v.first),
      ),
      SwitchListTile(
        key: const Key('field-dnd-check'),
        contentPadding: EdgeInsets.zero,
        title: Text(tr.t('fieldTest.dndCheck')),
        subtitle: Text(tr.t('fieldTest.dndCheckHint')),
        value: s.dndCheck,
        onChanged: c.setDndCheck,
      ),
    ];
  }

  List<Widget> _actions(
    BuildContext context,
    AppL10n tr,
    FieldTestController c,
  ) {
    return <Widget>[
      _Header(tr.t('fieldTest.actions')),
      Wrap(
        spacing: 8,
        runSpacing: 8,
        children: <Widget>[
          FilledButton.icon(
            key: const Key('field-local-ring'),
            icon: const Icon(Icons.notifications_active_outlined),
            label: Text(tr.t('fieldTest.localRing')),
            onPressed: () => c.localRing(
              title: tr.t('fieldTest.localRingTitle'),
              body: tr.t('fieldTest.localRingBody'),
            ),
          ),
          OutlinedButton.icon(
            key: const Key('field-local-stop'),
            icon: const Icon(Icons.notifications_off_outlined),
            label: Text(tr.t('fieldTest.localStop')),
            onPressed: c.hasLocalAlert
                ? () => c.localStop(
                    title: tr.t('fieldTest.localStopTitle'),
                    body: tr.t('fieldTest.localStopBody'),
                  )
                : null,
          ),
          if (c.isSignedIn) ...<Widget>[
            OutlinedButton(
              key: const Key('field-server-test'),
              onPressed: c.busy ? null : c.serverTest,
              child: Text(tr.t('fieldTest.serverTest')),
            ),
            OutlinedButton(
              key: const Key('field-heard'),
              onPressed: c.busy ? null : c.confirmHeard,
              child: Text(tr.t('fieldTest.heard')),
            ),
          ],
        ],
      ),
      if (c.notice != null)
        Padding(
          padding: const EdgeInsets.only(top: 8),
          child: Text(tr.t(c.notice!), key: const Key('field-notice')),
        ),
    ];
  }

  List<Widget> _counters(
    BuildContext context,
    AppL10n tr,
    FieldTestController c,
  ) {
    final FieldTestStats s = c.stats;
    return <Widget>[
      _Header(tr.t('fieldTest.counters')),
      Text(
        tr.t('fieldTest.countersHint'),
        style: Theme.of(context).textTheme.bodySmall,
      ),
      const SizedBox(height: 4),
      _Stat('rings', tr.t('fieldTest.stat.rings'), '${s.rings}'),
      _Stat('rang', tr.t('fieldTest.stat.rang'), '${s.rang}'),
      _Stat(
        'silent',
        tr.t('fieldTest.stat.silent'),
        '${s.silentDnd} / ${s.silentFront}',
      ),
      _Stat(
        'inaudible',
        tr.t('fieldTest.stat.inaudible'),
        '${s.inaudible} / ${s.blocked}',
        bad: s.inaudible + s.blocked > 0,
      ),
      _Stat(
        'dropped',
        tr.t('fieldTest.stat.dropped'),
        '${s.duplicates} / ${s.afterStop}',
      ),
      _Stat('stops', tr.t('fieldTest.stat.stops'), '${s.stops}'),
      _Stat(
        'not-shown',
        tr.t('fieldTest.stat.notShown'),
        '${s.notShown}',
        bad: s.notShown > 0,
      ),
      _Stat(
        'priority',
        tr.t('fieldTest.stat.priority'),
        '${s.high} / ${s.normal} / ${s.downgraded}',
        bad: s.downgraded > 0,
      ),
      _Stat(
        'timing',
        tr.t('fieldTest.stat.timing', <String, Object?>{'timed': s.timed}),
        '${s.within10s} / ${s.within15s} / ${s.within30s}',
      ),
      // No delay is counted from the phone's own clock: without a measurement against the server every timed
      // ring is suspect
      _Stat(
        'clock',
        tr.t('fieldTest.stat.clock'),
        '${s.fix?.offset.inMilliseconds ?? '-'} / ${s.clockSuspect}',
        bad: s.clockSuspect > 0,
      ),
      _Stat(
        'missing',
        tr.t('fieldTest.stat.missing'),
        '${s.missingRepeats}',
        bad: s.missingRepeats > 0,
      ),
      _Stat(
        'engine',
        tr.t('fieldTest.stat.engine'),
        '${s.withoutEngine} / ${s.withEngine}',
      ),
      _Stat(
        'v2',
        tr.t('fieldTest.stat.v2'),
        '${s.v2Started} / ${s.v2Playing} / ${s.v2Refused} / '
            '${s.v2Failed + s.v2Timeouts} / ${s.v2Silenced}',
        bad: s.v2Refused + s.v2Failed + s.v2Timeouts + s.v2Unheard > 0,
      ),
      _Stat(
        'errors',
        tr.t('fieldTest.stat.errors'),
        '${s.rejected + s.errors + s.unreadable}',
        bad: s.rejected + s.errors + s.unreadable > 0,
      ),
      _Stat('local', tr.t('fieldTest.stat.local'), '${s.local}'),
    ];
  }

  List<Widget> _result(
    BuildContext context,
    AppL10n tr,
    FieldTestController c,
  ) {
    return <Widget>[
      _Header(tr.t('fieldTest.scenario')),
      DropdownButton<String>(
        key: const Key('field-scenario'),
        isExpanded: true,
        value: c.scenario,
        items: <DropdownMenuItem<String>>[
          for (final String name in fieldTestScenarios)
            DropdownMenuItem<String>(
              value: name,
              child: Text(
                tr.t('fieldTest.scenario.$name'),
                overflow: TextOverflow.ellipsis,
              ),
            ),
        ],
        onChanged: (String? v) => v == null ? null : c.chooseScenario(v),
      ),
      const SizedBox(height: 8),
      SegmentedButton<int>(
        key: const Key('field-run'),
        showSelectedIcon: false,
        segments: <ButtonSegment<int>>[
          ButtonSegment<int>(value: 1, label: Text(tr.t('fieldTest.run1'))),
          ButtonSegment<int>(value: 2, label: Text(tr.t('fieldTest.run2'))),
        ],
        selected: <int>{c.run},
        onSelectionChanged: (Set<int> v) => c.chooseRun(v.first),
      ),
      const SizedBox(height: 12),
      FilledButton.icon(
        key: const Key('field-share'),
        icon: const Icon(Icons.ios_share),
        label: Text(tr.t('fieldTest.share')),
        onPressed: () async {
          final ScaffoldMessengerState messenger = ScaffoldMessenger.of(
            context,
          );
          final String failed = tr.t('fieldTest.shareFailed');
          if (!await c.share()) {
            messenger.showSnackBar(SnackBar(content: Text(failed)));
          }
        },
      ),
      const SizedBox(height: 8),
      Wrap(
        spacing: 8,
        runSpacing: 8,
        children: <Widget>[
          if (c.isSignedIn && !c.isFakeServer)
            OutlinedButton(
              key: const Key('field-send-receipts'),
              onPressed: c.busy ? null : c.sendReceipts,
              child: Text(tr.t('fieldTest.sendReceipts')),
            ),
          OutlinedButton(
            key: const Key('field-new-run'),
            onPressed: () => _askNewRun(context, tr, c),
            child: Text(tr.t('fieldTest.newRun')),
          ),
        ],
      ),
    ];
  }

  Future<void> _askNewRun(
    BuildContext context,
    AppL10n tr,
    FieldTestController c,
  ) async {
    final bool? yes = await showDialog<bool>(
      context: context,
      builder: (BuildContext context) => AlertDialog(
        title: Text(tr.t('fieldTest.newRun')),
        content: Text(tr.t('fieldTest.newRunAsk')),
        actions: <Widget>[
          TextButton(
            onPressed: () => Navigator.of(context).pop(false),
            child: Text(tr.t('common.cancel')),
          ),
          FilledButton(
            key: const Key('field-new-run-yes'),
            onPressed: () => Navigator.of(context).pop(true),
            child: Text(tr.t('fieldTest.newRunDo')),
          ),
        ],
      ),
    );
    if (yes == true) await c.newRun();
  }
}

class _Header extends StatelessWidget {
  const _Header(this.text);

  final String text;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: 20, bottom: 8),
    child: Text(text, style: Theme.of(context).textTheme.titleMedium),
  );
}

class _Line extends StatelessWidget {
  const _Line({
    super.key,
    required this.icon,
    required this.text,
    this.bad = false,
    this.trailing,
  });

  final IconData icon;
  final String text;
  final bool bad;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    final Color? color = bad ? Theme.of(context).colorScheme.error : null;
    return ConstrainedBox(
      constraints: const BoxConstraints(minHeight: 40),
      child: Row(
        children: <Widget>[
          Icon(icon, size: 20, color: color),
          const SizedBox(width: 12),
          Expanded(
            child: Text(text, style: TextStyle(color: color)),
          ),
          ?trailing,
        ],
      ),
    );
  }
}

class _Banner extends StatelessWidget {
  const _Banner({
    super.key,
    required this.icon,
    required this.text,
    this.warning = false,
  });

  final IconData icon;
  final String text;
  final bool warning;

  @override
  Widget build(BuildContext context) {
    final ColorScheme scheme = Theme.of(context).colorScheme;
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: warning
            ? scheme.tertiaryContainer
            : scheme.surfaceContainerHighest,
        borderRadius: BorderRadius.circular(12),
      ),
      child: Row(
        children: <Widget>[
          Icon(icon, color: scheme.onTertiaryContainer),
          const SizedBox(width: 12),
          Expanded(
            child: Text(
              text,
              style: TextStyle(color: scheme.onTertiaryContainer),
            ),
          ),
        ],
      ),
    );
  }
}

class _Stat extends StatelessWidget {
  const _Stat(this.name, this.label, this.value, {this.bad = false});

  final String name;
  final String label;
  final String value;
  final bool bad;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 4),
    child: Row(
      children: <Widget>[
        Expanded(child: Text(label)),
        const SizedBox(width: 12),
        Text(
          value,
          key: Key('field-stat-$name'),
          style: Theme.of(context).textTheme.titleMedium?.copyWith(
            color: bad ? Theme.of(context).colorScheme.error : null,
            fontFeatures: const <FontFeature>[FontFeature.tabularFigures()],
          ),
        ),
      ],
    ),
  );
}
