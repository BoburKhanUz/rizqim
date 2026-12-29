import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../platform/alert_platform.dart';
import '../../shell/notice.dart';
import '../orders/order_words.dart';
import 'alarm_controller.dart';

/// One alarm over the whole screen: what waits, since when, and the answers to it within the thumb's reach. The oldest
/// first; the others are counted.
class AlarmWindow extends StatefulWidget {
  const AlarmWindow({super.key, required this.controller, required this.item});

  final AlarmController controller;
  final AlarmItem item;

  @override
  State<AlarmWindow> createState() => _AlarmWindowState();
}

class _AlarmWindowState extends State<AlarmWindow> {
  /// "4 daqiqadan beri kutmoqda" goes on by itself.
  late final Timer _clock;

  /// A press that was under way when the alarm appeared was meant for what was there before: the buttons are off until
  /// the person can have seen it.
  static const Duration _settling = Duration(milliseconds: 600);
  bool _ready = false;
  Timer? _settled;

  AlarmController get c => widget.controller;

  @override
  void initState() {
    super.initState();
    _clock = Timer.periodic(
      const Duration(seconds: 10),
      (_) => setState(() {}),
    );
    _settle();
  }

  @override
  void didUpdateWidget(AlarmWindow old) {
    super.didUpdateWidget(old);
    if (_what(old.item) != _what(widget.item)) _settle();
  }

  /// Another alarm, or other buttons for the same one.
  static Object _what(AlarmItem i) => switch (i) {
    ListedAlarm(:final OpenAlert alert) => (alert.id, alert.kindOf),
    PushedAlarm() => i.key,
  };

  /// Counted from the first picture of it: a slow phone may need long to draw it.
  void _settle() {
    _ready = false;
    _settled?.cancel();
    final Object what = _what(widget.item);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted || _what(widget.item) != what) return;
      _settled?.cancel();
      _settled = Timer(_settling, () => setState(() => _ready = true));
    });
  }

  @override
  void dispose() {
    _clock.cancel();
    _settled?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors colors = context.rz;
    final AlarmItem item = widget.item;
    final int count = c.items.length;
    final String title = _title(tr, item);
    return Semantics(
      scopesRoute: true,
      namesRoute: true,
      explicitChildNodes: true,
      label: title,
      child: Material(
        color: colors.page,
        child: SafeArea(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              Expanded(
                child: SingleChildScrollView(
                  padding: const EdgeInsets.fromLTRB(20, 20, 20, 12),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: <Widget>[
                      Row(
                        children: <Widget>[
                          Icon(
                            Icons.notifications_active,
                            size: 32,
                            color: colors.danger,
                          ),
                          const SizedBox(width: 12),
                          if (count > 1)
                            Expanded(
                              child: Align(
                                alignment: AlignmentDirectional.centerEnd,
                                child: _Count(
                                  tr.t('alert.count', <String, Object?>{
                                    'n': count,
                                  }),
                                ),
                              ),
                            ),
                        ],
                      ),
                      const SizedBox(height: 12),
                      Semantics(
                        header: true,
                        liveRegion: true,
                        child: Text(
                          title,
                          key: const Key('alarm-title'),
                          style: RzType.title.copyWith(color: colors.fg),
                        ),
                      ),
                      ...switch (item) {
                        ListedAlarm() => _listed(tr, colors, item),
                        PushedAlarm() => _pushed(tr, colors, item),
                      },
                      if (_silence(tr) case final String text) ...<Widget>[
                        const SizedBox(height: 12),
                        Notice(
                          key: const Key('alarm-silent'),
                          tone: NoticeTone.warning,
                          text: text,
                        ),
                      ],
                      if (c.note case final AlarmNote note) ...<Widget>[
                        const SizedBox(height: 12),
                        Notice(
                          key: const Key('alarm-note'),
                          tone: note.problem
                              ? NoticeTone.warning
                              : NoticeTone.info,
                          text: note.text,
                        ),
                      ],
                    ],
                  ),
                ),
              ),
              Theme(
                data: _readable(Theme.of(context)),
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: 8,
                    children: switch (item) {
                      ListedAlarm() => _answers(tr, item),
                      PushedAlarm() => _phoneAnswers(tr, item),
                    },
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  static String _title(AppL10n tr, AlarmItem item) => switch (item) {
    ListedAlarm(:final OpenAlert alert) => switch (alert.kindOf) {
      AlertKind.accept => tr.t('alert.title.accept'),
      AlertKind.seen => tr.t('alert.title.seen'),
      AlertKind.unknown => tr.t('alert.title.unknown'),
    },
    PushedAlarm(elsewhere: true) => tr.t('alert.title.elsewhere'),
    PushedAlarm() => tr.t('alert.title.unread'),
  };

  /// Why nothing is heard although an order waits.
  String? _silence(AppL10n tr) => switch (c.ringing) {
    RingState.dnd => tr.t('alert.silent.dnd'),
    RingState.call => tr.t('alert.silent.call'),
    RingState.volume => tr.t('alert.silent.volume'),
    RingState.off || RingState.playing || RingState.failed => null,
  };

  List<Widget> _listed(AppL10n tr, RzColors colors, ListedAlarm item) {
    final OpenAlert a = item.alert;
    final PartnerOrder? order = c.data.orders.find(a.orderUuid);
    final DateTime? since = a.startedAt;
    final String type = 'orders.type.${a.type}';
    final String items = order == null ? '' : itemsWord(order);
    return <Widget>[
      const SizedBox(height: 4),
      Text(
        a.shortCode,
        key: const Key('alarm-code'),
        style: RzType.display.copyWith(color: colors.fg),
      ),
      const SizedBox(height: 4),
      Text(
        <String>[
          ?c.branchOf(a),
          tr.has(type) ? tr.t(type) : a.type,
          tr.t(a.paid ? 'alert.paid' : 'alert.unpaid'),
        ].where((String s) => s.isNotEmpty).join(' · '),
        style: RzType.body.copyWith(color: colors.fgMuted),
      ),
      if (order != null)
        for (final String line in laterPickupWords(
          tr,
          order,
          c.data.clock.now(),
        ))
          Text(
            line,
            style: RzType.body.copyWith(
              color: colors.fg,
              fontWeight: FontWeight.w700,
            ),
          ),
      if (since != null)
        Text(
          tr.t('alert.waits', <String, Object?>{
            'time': spanWord(tr, c.data.clock.now().difference(since)),
          }),
          key: const Key('alarm-waits'),
          style: RzType.body.copyWith(color: colors.fgMuted),
        ),
      if (items.isNotEmpty) ...<Widget>[
        const SizedBox(height: 16),
        Text(items, style: RzType.body.copyWith(color: colors.fg)),
        const SizedBox(height: 4),
        Text(
          moneyWord(tr, order!.total),
          style: RzType.headline.copyWith(color: colors.fg),
        ),
      ],
    ];
  }

  List<Widget> _pushed(AppL10n tr, RzColors colors, PushedAlarm item) {
    final StoreRef store = item.store;
    final TextStyle body = RzType.body.copyWith(color: colors.fg);
    return <Widget>[
      if (store is LinkedStore) ...<Widget>[
        const SizedBox(height: 4),
        Text(
          store.name,
          key: const Key('alarm-store'),
          style: RzType.display.copyWith(color: colors.fg),
        ),
      ],
      // What the server wrote: no sum, no customer
      for (final String line in <String>[item.alert.title, item.alert.body])
        if (line.isNotEmpty) ...<Widget>[
          const SizedBox(height: 8),
          Text(line, style: body),
        ],
      const SizedBox(height: 16),
      Text(
        switch (store) {
          LinkedStore(:final String name) => tr.t(
            'alert.elsewhere.linked',
            <String, Object?>{'store': name},
          ),
          OtherStore() => tr.t('alert.elsewhere.other'),
          _ => tr.t('alert.unread.text'),
        },
        key: const Key('alarm-what-to-do'),
        style: body,
      ),
    ];
  }

  // --- the buttons ------------------------------------------------------------------------------------------------

  List<Widget> _answers(AppL10n tr, ListedAlarm item) {
    final SessionRepository session = c.data.session;
    // Without the bootstrap nobody knows: the server has the last word
    bool can(PartnerPermission p) =>
        session.bootstrap == null || session.can(p);
    final bool free = _ready && !item.accepting && !c.isBusy(item);
    final AlertKind kind = item.alert.kindOf;
    final bool manages = can(PartnerPermission.ordersManage);
    return <Widget>[
      if (kind == AlertKind.accept && manages)
        FilledButton(
          key: const Key('alarm-accept'),
          onPressed: free ? () => unawaited(c.accept(item)) : null,
          child: _label(
            tr.t(item.accepting ? 'alert.accepting' : 'alert.accept'),
          ),
        ),
      if (kind == AlertKind.seen && manages)
        FilledButton(
          key: const Key('alarm-seen'),
          onPressed: free ? () => unawaited(c.seen(item)) : null,
          child: _label(tr.t('alert.seen')),
        ),
      if (kind == AlertKind.unknown || !manages)
        FilledButton(
          key: const Key('alarm-open'),
          onPressed: _ready ? () => unawaited(c.open(item)) : null,
          child: _label(tr.t('alert.open')),
        )
      else if (kind == AlertKind.accept && can(PartnerPermission.ordersCancel))
        OutlinedButton(
          key: const Key('alarm-reject'),
          onPressed: free ? () => unawaited(c.reject(item)) : null,
          child: _label(tr.t('alert.reject')),
        ),
      Row(
        children: <Widget>[
          if (kind != AlertKind.unknown && manages)
            Expanded(
              child: _quiet(
                'alarm-open',
                tr.t('alert.open'),
                _ready ? () => unawaited(c.open(item)) : null,
              ),
            ),
          Expanded(
            child: _quiet(
              'alarm-mute',
              tr.t('alert.mute'),
              _ready && !item.accepting ? () => c.mute(item) : null,
            ),
          ),
        ],
      ),
    ];
  }

  /// No "accept" for an order this account cannot answer.
  List<Widget> _phoneAnswers(AppL10n tr, PushedAlarm item) => <Widget>[
    if (item.elsewhere)
      FilledButton(
        key: const Key('alarm-switch'),
        onPressed: _ready ? () => unawaited(c.switchAccount(item)) : null,
        child: _label(tr.t('alert.elsewhere.switch')),
      )
    else if (item.alert.orderUuid.isNotEmpty)
      FilledButton(
        key: const Key('alarm-open'),
        onPressed: _ready ? () => unawaited(c.open(item)) : null,
        child: _label(tr.t('alert.open')),
      ),
    _quiet(
      'alarm-mute',
      tr.t('alert.mute'),
      _ready ? () => c.mute(item) : null,
    ),
  ];

  /// A button that waits (for its first moment, or for the server) stays readable: the person is reading it just then.
  /// Without the fade, in the middle of which nothing can be read.
  static ThemeData _readable(ThemeData theme) {
    final RzColors rz = theme.extension<RzColors>()!;
    ButtonStyle waiting(ButtonStyle? base, {Color? back}) {
      WidgetStateProperty<Color?> off(
        Color? color,
        WidgetStateProperty<Color?>? on,
      ) => WidgetStateProperty.resolveWith(
        (Set<WidgetState> states) =>
            states.contains(WidgetState.disabled) && color != null
            ? color
            : on?.resolve(states),
      );
      return (base ?? const ButtonStyle()).copyWith(
        animationDuration: Duration.zero,
        backgroundColor: off(back, base?.backgroundColor),
        foregroundColor: off(rz.fgMuted, base?.foregroundColor),
      );
    }

    return theme.copyWith(
      filledButtonTheme: FilledButtonThemeData(
        style: waiting(theme.filledButtonTheme.style, back: rz.surface2),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: waiting(theme.outlinedButtonTheme.style),
      ),
      textButtonTheme: TextButtonThemeData(
        style: waiting(theme.textButtonTheme.style),
      ),
    );
  }

  static Widget _label(String text) => Text(text, textAlign: TextAlign.center);

  static Widget _quiet(String key, String text, VoidCallback? onPressed) =>
      TextButton(
        key: Key(key),
        onPressed: onPressed,
        style: TextButton.styleFrom(minimumSize: const Size(64, 48)),
        child: _label(text),
      );
}

class _Count extends StatelessWidget {
  const _Count(this.text);

  final String text;

  @override
  Widget build(BuildContext context) => DecoratedBox(
    decoration: BoxDecoration(
      color: context.rz.dangerSoft,
      borderRadius: BorderRadius.circular(RzRadius.control),
    ),
    child: Padding(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
      child: Text(
        text,
        key: const Key('alarm-count'),
        style: RzType.headline.copyWith(color: context.rz.dangerSoftFg),
      ),
    ),
  );
}
