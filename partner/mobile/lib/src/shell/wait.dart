// The courier app's lib/src/shell/wait.dart, unchanged: step U moves both copies to rizqim_mobile (docs/PHASE8_PLAN.md section 7).
import 'dart:async';

import 'package:flutter/widgets.dart';

/// [wait] as a clock face (`1:35`, from an hour on `1:59:59`), rounded up: it never says 0:00 while there is
/// still something to wait.
String waitLabel(Duration wait) {
  final int seconds = (wait.inMilliseconds / 1000).ceil();
  String two(int n) => n.toString().padLeft(2, '0');
  return seconds < 3600
      ? '${seconds ~/ 60}:${two(seconds % 60)}'
      : '${seconds ~/ 3600}:${two(seconds ~/ 60 % 60)}:${two(seconds % 60)}';
}

/// Rebuilds every second while [left] says there is something to wait for (429, the next SMS code).
class WaitBuilder extends StatefulWidget {
  const WaitBuilder({super.key, required this.left, required this.builder});

  /// What is left now; `null`: nothing.
  final Duration? Function() left;
  final Widget Function(BuildContext context, Duration? left) builder;

  @override
  State<WaitBuilder> createState() => _WaitBuilderState();
}

class _WaitBuilderState extends State<WaitBuilder> {
  Timer? _timer;

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final Duration? left = widget.left();
    if (left == null) {
      _timer?.cancel();
      _timer = null;
    } else {
      _timer ??= Timer.periodic(
        const Duration(seconds: 1),
        (Timer _) => setState(() {}),
      );
    }
    return widget.builder(context, left);
  }
}
