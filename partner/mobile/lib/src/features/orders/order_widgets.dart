import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import 'order_words.dart';
import 'seconds.dart';

// The pieces the order screens (list, detail, cancel, courier) are made of.

/// Rebuilds as time goes by, but only when [builder]'s [value] is another one: a list of waiting orders does not
/// repaint every second. One timer for all of them ([Seconds]); one that is not seen (another tab) does not count.
class TimeBuilder<T> extends StatefulWidget {
  const TimeBuilder({super.key, required this.value, required this.builder});

  final T Function() value;
  final Widget Function(BuildContext context, T value) builder;

  @override
  State<TimeBuilder<T>> createState() => _TimeBuilderState<T>();
}

class _TimeBuilderState<T> extends State<TimeBuilder<T>>
    with EverySecond<TimeBuilder<T>> {
  late T _shown;

  @override
  void second() {
    if (widget.value() != _shown) setState(() {});
  }

  @override
  Widget build(BuildContext context) =>
      widget.builder(context, _shown = widget.value());
}

/// [second] is called once a second while the widget is seen and the app is in front, and at once on coming back to it.
mixin EverySecond<W extends StatefulWidget> on State<W> {
  bool _counting = false;

  void second();

  void _count(bool on) {
    if (on == _counting) return;
    _counting = on;
    on ? Seconds.shared.add(second) : Seconds.shared.remove(second);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _count(Visibility.of(context));
  }

  @override
  void dispose() {
    _count(false);
    super.dispose();
  }
}

enum NoticeTone { info, success, warning, danger }

/// The phone's text is large for its screen: things that stand side by side elsewhere go under each other.
bool isTight(BuildContext context) {
  // As a line of text is scaled: a phone may scale the large ones less
  final double body = RzType.body.fontSize!;
  final double scale = MediaQuery.textScalerOf(context).scale(body) / body;
  return MediaQuery.sizeOf(context).width < 270 * scale;
}

/// A line the person has to read: what happened, what to do. A screen reader says it when it appears.
class OrderNotice extends StatelessWidget {
  const OrderNotice({
    super.key,
    required this.tone,
    required this.text,
    this.actionLabel,
    this.onAction,
  });

  final NoticeTone tone;
  final String text;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final (Color bg, Color fg, IconData icon) = switch (tone) {
      NoticeTone.info => (c.infoSoft, c.infoSoftFg, Icons.info_outline),
      NoticeTone.success => (
        c.successSoft,
        c.successSoftFg,
        Icons.check_circle_outline,
      ),
      NoticeTone.warning => (
        c.warningSoft,
        c.warningSoftFg,
        Icons.warning_amber_rounded,
      ),
      NoticeTone.danger => (c.dangerSoft, c.dangerSoftFg, Icons.error_outline),
    };
    return Semantics(
      liveRegion: true,
      container: true,
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: bg,
          borderRadius: BorderRadius.circular(RzRadius.card),
        ),
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Icon(icon, size: 20, color: fg),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Text(text, style: RzType.body.copyWith(color: fg)),
                  ),
                ],
              ),
              if (actionLabel != null)
                Align(
                  alignment: AlignmentDirectional.centerEnd,
                  child: TextButton(
                    onPressed: onAction,
                    style: TextButton.styleFrom(
                      foregroundColor: fg,
                      minimumSize: const Size(48, 48),
                      textStyle: RzType.headline,
                    ),
                    child: Text(actionLabel!),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The status in the app's language, with its own icon: never told by the colour alone.
class OrderStatusChip extends StatelessWidget {
  const OrderStatusChip({super.key, required this.order, this.maxLines = 1});

  final PartnerOrder order;
  final int maxLines;

  static const double paddingV = 4;

  @override
  Widget build(BuildContext context) {
    final OrderStatus? status = order.status;
    final (Color bg, Color fg) = StatusBadge.colorsOf(
      context.rz,
      order.awaitsPayment
          ? StatusTone.neutral
          : status?.tone ?? StatusTone.neutral,
    );
    return OrderChip(
      icon: order.awaitsPayment
          ? Icons.hourglass_empty
          : StatusBadge.iconOf(status),
      text: orderStatusWord(context.tr, order),
      maxLines: maxLines,
      background: bg,
      foreground: fg,
    );
  }
}

class OrderChip extends StatelessWidget {
  const OrderChip({
    super.key,
    required this.icon,
    required this.text,
    required this.background,
    required this.foreground,
    this.maxLines = 1,
  });

  /// Its width without the text.
  static const double chrome = 2 * _paddingH + _iconSize + _iconGap;
  static const double _paddingH = 8;
  static const double _iconSize = 14;
  static const double _iconGap = 5;

  final int maxLines;
  final IconData icon;
  final String text;
  final Color background;
  final Color foreground;

  @override
  Widget build(BuildContext context) => DecoratedBox(
    decoration: BoxDecoration(
      color: background,
      borderRadius: BorderRadius.circular(RzRadius.control),
    ),
    child: Padding(
      padding: const EdgeInsets.symmetric(
        horizontal: _paddingH,
        vertical: OrderStatusChip.paddingV,
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: <Widget>[
          Icon(icon, size: _iconSize, color: foreground),
          const SizedBox(width: _iconGap),
          Flexible(
            child: Text(
              text,
              maxLines: maxLines,
              overflow: TextOverflow.ellipsis,
              style: RzType.footnote.copyWith(color: foreground),
            ),
          ),
        ],
      ),
    ),
  );
}

/// How long the order waits, going on by the server's clock and turning amber and red; the time it came when nothing
/// waits any more.
class WaitChip extends StatelessWidget {
  const WaitChip({super.key, required this.order, required this.clock});

  final PartnerOrder order;
  final ServerClock clock;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final AppL10n tr = context.tr;
    final DateTime? since = waitsSince(order);
    if (since == null) {
      return OrderChip(
        icon: Icons.schedule,
        text: momentWord(order.createdAt, clock.now()),
        background: c.surface2,
        foreground: c.fgMuted,
      );
    }
    return TimeBuilder<(String, WaitTone)>(
      value: () {
        final Duration waited = clock.now().difference(since);
        return (spanWord(tr, waited), waitTone(order, waited));
      },
      builder: (BuildContext context, (String, WaitTone) now) {
        final (Color bg, Color fg) = switch (now.$2) {
          WaitTone.calm => (c.infoSoft, c.infoSoftFg),
          WaitTone.warning => (c.warningSoft, c.warningSoftFg),
          WaitTone.late => (c.dangerSoft, c.dangerSoftFg),
        };
        return Semantics(
          label: tr.t('orders.waits', <String, Object?>{'time': now.$1}),
          excludeSemantics: true,
          child: OrderChip(
            icon: Icons.timer_outlined,
            text: now.$1,
            background: bg,
            foreground: fg,
          ),
        );
      },
    );
  }
}

/// A button that is busy from the press until its answer: it cannot be pressed twice.
class BusyButton extends StatelessWidget {
  const BusyButton({
    super.key,
    required this.label,
    required this.onPressed,
    this.busy = false,
    this.busyLabel,
    this.icon,
    this.danger = false,
    this.outlined = false,
  });

  final String label;
  final VoidCallback? onPressed;
  final bool busy;
  final String? busyLabel;
  final IconData? icon;
  final bool danger;
  final bool outlined;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final Widget child = Row(
      mainAxisAlignment: MainAxisAlignment.center,
      mainAxisSize: MainAxisSize.min,
      children: <Widget>[
        if (busy)
          SizedBox.square(
            dimension: 22,
            child: CircularProgressIndicator(strokeWidth: 3, color: c.fgMuted),
          )
        else if (icon != null)
          Icon(icon, size: 22),
        if (busy || icon != null) const SizedBox(width: 10),
        Flexible(
          child: Text(
            busy ? busyLabel ?? label : label,
            textAlign: TextAlign.center,
          ),
        ),
      ],
    );
    final VoidCallback? press = busy ? null : onPressed;
    return outlined
        ? OutlinedButton(
            onPressed: press,
            style: OutlinedButton.styleFrom(
              minimumSize: const Size(48, 52),
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
              textStyle: RzType.body.copyWith(fontWeight: FontWeight.w700),
              foregroundColor: danger ? c.danger : c.fg,
              side: BorderSide(color: danger ? c.danger : c.line),
            ),
            child: child,
          )
        : FilledButton(
            onPressed: press,
            style: FilledButton.styleFrom(
              minimumSize: const Size(48, 60),
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
              textStyle: RzType.headline,
              backgroundColor: danger ? c.danger : null,
              foregroundColor: danger ? c.onDanger : null,
            ),
            child: child,
          );
  }
}

/// What the finger is about to press has just become something else: for a moment a press does nothing, so that it is
/// never about what was there before.
class PressGuard {
  static const Duration moment = Duration(milliseconds: 600);

  Timer? _timer;

  bool get isClosed => _timer?.isActive ?? false;

  void close() {
    _timer?.cancel();
    _timer = Timer(moment, () {});
  }

  void dispose() => _timer?.cancel();
}

/// The title of a page about one order: what is done there, and with which order.
class OrderTitle extends StatelessWidget {
  const OrderTitle({super.key, required this.title, required this.code});

  final String title;

  /// `null`: not read yet.
  final String? code;

  /// A bar high enough for both lines, also when the phone's text is large.
  static double barHeight(BuildContext context) =>
      MediaQuery.textScalerOf(context).scale(60).clamp(60, 80);

  @override
  Widget build(BuildContext context) => code == null
      ? Text(title)
      // Two lines of a large text still fit the bar
      : FittedBox(
          fit: BoxFit.scaleDown,
          alignment: AlignmentDirectional.centerStart,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: <Widget>[
              Text(title),
              Text(
                code!,
                key: const Key('order-title-code'),
                style: RzType.body.copyWith(color: context.rz.fgMuted),
              ),
            ],
          ),
        );
}

/// Closes [route] with the answer of its page, also when another page lies over it, and nothing else: the person may
/// have left it already.
void closeRoute(Route<Object?>? route) {
  final NavigatorState? navigator = route?.navigator;
  if (route == null || navigator == null || !route.isActive) return;
  route.isCurrent ? navigator.pop() : navigator.removeRoute(route);
}

/// The bar at the bottom of an order screen: a notice, then the buttons.
class BottomPanel extends StatelessWidget {
  const BottomPanel({super.key, required this.children});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    if (children.isEmpty) return const SizedBox.shrink();
    return DecoratedBox(
      decoration: BoxDecoration(
        color: c.surface,
        border: Border(top: BorderSide(color: c.line)),
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: children,
          ),
        ),
      ),
    );
  }
}

/// One question with one way on: `true` when the person said yes.
Future<bool> askSure(
  BuildContext context, {
  required String title,
  String? text,
  required String yes,
  required String no,
  bool danger = false,
}) async =>
    await showDialog<bool>(
      context: context,
      builder: (BuildContext context) => AlertDialog(
        title: Text(title),
        content: text == null ? null : Text(text),
        scrollable: true,
        actions: <Widget>[
          TextButton(
            key: const Key('sure-no'),
            style: TextButton.styleFrom(minimumSize: const Size(64, 48)),
            onPressed: () => Navigator.of(context).pop(false),
            child: Text(no),
          ),
          FilledButton(
            key: const Key('sure-yes'),
            style: FilledButton.styleFrom(
              minimumSize: const Size(64, 48),
              backgroundColor: danger ? context.rz.danger : null,
              foregroundColor: danger ? context.rz.onDanger : null,
            ),
            onPressed: () => Navigator.of(context).pop(true),
            child: Text(yes),
          ),
        ],
      ),
    ) ??
    false;

/// Opens a link in another app (`PartnerServices.openLink`); `false`: none did.
typedef OpenLink = Future<bool> Function(Uri link);

/// A person with a phone number. A whole number is a button that opens the phone's dialler; one the server masked is
/// only shown, exactly as it came.
class PhoneRow extends StatelessWidget {
  const PhoneRow({
    super.key,
    required this.callKey,
    required this.name,
    required this.phone,
    required this.open,
  });

  final Key callKey;
  final String name;
  final String? phone;
  final OpenLink open;

  Future<void> _call(BuildContext context, Uri link) async {
    final ScaffoldMessengerState messenger = ScaffoldMessenger.of(context);
    final String failed = context.tr.t('orders.call.failed', <String, Object?>{
      'phone': phone,
    });
    bool opened = false;
    try {
      opened = await open(link);
    } on Object {
      // A phone without a dialler: the number is there to be typed
    }
    if (!opened) messenger.showSnackBar(SnackBar(content: Text(failed)));
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final Uri? link = telUri(phone);
    final String call = context.tr.t('orders.call');
    return Row(
      children: <Widget>[
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Text(name, style: RzType.headline.copyWith(color: c.fg)),
              if (phone != null && phone!.isNotEmpty)
                Text(phone!, style: RzType.body.copyWith(color: c.fgMuted)),
            ],
          ),
        ),
        if (link != null) ...<Widget>[
          const SizedBox(width: 12),
          IconButton.filledTonal(
            key: callKey,
            tooltip: '$call: $name',
            style: IconButton.styleFrom(minimumSize: const Size.square(56)),
            onPressed: () => _call(context, link),
            icon: const Icon(Icons.call),
          ),
        ],
      ],
    );
  }
}

/// A whole page that says why there is nothing to do here, with one way back.
class OrderClosedPanel extends StatelessWidget {
  const OrderClosedPanel({
    super.key,
    required this.title,
    this.text,
    this.icon = Icons.receipt_long_outlined,
  });

  final String title;
  final String? text;
  final IconData icon;

  @override
  Widget build(BuildContext context) => Center(
    child: SingleChildScrollView(
      child: EmptyState(
        icon: icon,
        title: title,
        message: text,
        actionLabel: context.tr.t('orders.back'),
        onAction: () => Navigator.of(context).maybePop(),
      ),
    ),
  );
}

/// Nothing could be read yet: why, and "try again".
class ReadFailedPanel extends StatelessWidget {
  const ReadFailedPanel({
    super.key,
    required this.problem,
    required this.onRetry,
  });

  final PartnerException problem;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) => Center(
    child: SingleChildScrollView(
      child: EmptyState(
        icon: isOffline(problem) ? Icons.wifi_off_rounded : Icons.error_outline,
        title: readErrorText(context.tr, problem),
        actionLabel: context.tr.t('common.retry'),
        onAction: onRetry,
      ),
    ),
  );
}

class LoadingPanel extends StatelessWidget {
  const LoadingPanel({super.key});

  @override
  Widget build(BuildContext context) => Center(
    child: Semantics(
      label: context.tr.t('orders.loading'),
      child: const CircularProgressIndicator(),
    ),
  );
}
