import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../onboarding/blocked_page.dart';
import 'alarm_controller.dart';
import 'alarm_window.dart';

/// Hands the [AlarmController] to the screens (the checks of the alarm read [AlarmController.desk]).
class AlarmScope extends InheritedNotifier<AlarmController> {
  const AlarmScope({
    super.key,
    required AlarmController controller,
    required super.child,
  }) : super(notifier: controller);

  static AlarmController of(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<AlarmScope>()!.notifier!;
}

/// The alarm over the whole app: put around the navigator (`MaterialApp.builder`), so no route, dialog or problem page
/// is above it. The worst first: an order that waits (the window), an alarm that cannot be heard here (the blocking
/// page). While the order of an alarm is open, a bar at the top is all that is left of the window.
class AlarmHost extends StatefulWidget {
  const AlarmHost({super.key, required this.controller, required this.child});

  final AlarmController controller;
  final Widget child;

  @override
  State<AlarmHost> createState() => _AlarmHostState();
}

class _AlarmHostState extends State<AlarmHost> {
  @override
  Widget build(BuildContext context) => AlarmScope(
    controller: widget.controller,
    child: ListenableBuilder(
      listenable: widget.controller,
      builder: (BuildContext context, Widget? _) {
        final AlarmController c = widget.controller;
        final AlarmItem? item = c.current;
        final bool covered = item != null || c.isBlocked;
        final List<AlarmItem> aside = item == null
            ? c.aside
            : const <AlarmItem>[];
        final MediaQueryData media = MediaQuery.of(context);
        if (!covered && c.note != null) _sayBelow(c);
        // The same widgets in the same places, whatever is shown: the pages under the window keep their state
        return Stack(
          fit: StackFit.expand,
          children: <Widget>[
            ExcludeFocus(
              excluding: covered,
              child: ExcludeSemantics(
                excluding: covered,
                child: Column(
                  children: <Widget>[
                    if (aside.isEmpty)
                      const SizedBox.shrink()
                    else
                      AlarmBar(controller: c, items: aside),
                    Expanded(
                      child: MediaQuery(
                        data: aside.isEmpty
                            ? media
                            : media.removePadding(removeTop: true),
                        child: widget.child,
                      ),
                    ),
                  ],
                ),
              ),
            ),
            if (item != null)
              AlarmWindow(key: const Key('alarm'), controller: c, item: item)
            else if (c.isBlocked)
              BlockedPage(controller: c),
          ],
        );
      },
    ),
  );

  /// The window is gone: how the last press ended is said on the page under it.
  void _sayBelow(AlarmController c) {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted || c.current != null) return;
      final AlarmNote? note = c.takeNote();
      if (note == null) return;
      ScaffoldMessenger.maybeOf(context)
          ?.showSnackBar(SnackBar(content: Text(note.text)));
    });
  }
}

/// Instead of the window while an order of an alarm is open: the alarm is still there.
class AlarmBar extends StatelessWidget {
  const AlarmBar({super.key, required this.controller, required this.items});

  final AlarmController controller;
  final List<AlarmItem> items;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final AppL10n tr = context.tr;
    final ButtonStyle style = TextButton.styleFrom(
      foregroundColor: c.dangerSoftFg,
      minimumSize: const Size(48, 48),
      textStyle: RzType.headline,
    );
    return Material(
      key: const Key('alarm-bar'),
      // The soft colours of the dark theme are see-through, and nothing is behind the bar
      color: Color.alphaBlend(c.dangerSoft, c.page),
      child: SafeArea(
        bottom: false,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 8),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              Padding(
                padding: const EdgeInsets.fromLTRB(8, 8, 8, 0),
                child: Semantics(
                  liveRegion: true,
                  child: Text(
                    items.length == 1
                        ? tr.t('alert.bar.one', <String, Object?>{
                            'code': _code(items.first),
                          })
                        : tr.t('alert.bar.many', <String, Object?>{
                            'n': items.length,
                          }),
                    style: RzType.body.copyWith(color: c.dangerSoftFg),
                  ),
                ),
              ),
              Wrap(
                alignment: WrapAlignment.end,
                children: <Widget>[
                  TextButton(
                    key: const Key('alarm-bar-mute'),
                    style: style,
                    onPressed: () => items.forEach(controller.mute),
                    child: Text(tr.t('alert.mute')),
                  ),
                  TextButton(
                    key: const Key('alarm-bar-open'),
                    style: style,
                    onPressed: controller.unfold,
                    child: Text(tr.t('alert.bar.back')),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  static String _code(AlarmItem i) => switch (i) {
    ListedAlarm(:final OpenAlert alert) => alert.shortCode,
    PushedAlarm() => '',
  };
}
