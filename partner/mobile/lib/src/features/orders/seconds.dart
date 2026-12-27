import 'dart:async';

import 'package:flutter/widgets.dart';

/// The one second hand of the order screens: however many orders wait on the screen, one timer. It stands still while
/// nobody looks at it and while the app is in the background; back in front everything is brought up to date at once.
class Seconds with WidgetsBindingObserver {
  Seconds._();

  static final Seconds shared = Seconds._();

  final List<VoidCallback> _listeners = <VoidCallback>[];
  Timer? _timer;

  bool get isRunning => _timer != null;

  void add(VoidCallback listener) {
    if (_listeners.isEmpty) {
      WidgetsBinding.instance.addObserver(this);
      _run(WidgetsBinding.instance.lifecycleState);
    }
    _listeners.add(listener);
  }

  void remove(VoidCallback listener) {
    if (!_listeners.remove(listener) || _listeners.isNotEmpty) return;
    WidgetsBinding.instance.removeObserver(this);
    _stop();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    final bool stood = !isRunning;
    _run(state);
    if (stood && isRunning) _tick();
  }

  void _run(AppLifecycleState? state) {
    switch (state) {
      // Inactive: still seen (a call on top, two apps side by side)
      case null || AppLifecycleState.resumed || AppLifecycleState.inactive:
        _timer ??= Timer.periodic(
          const Duration(seconds: 1),
          (Timer _) => _tick(),
        );
      case AppLifecycleState.hidden ||
          AppLifecycleState.paused ||
          AppLifecycleState.detached:
        _stop();
    }
  }

  void _stop() {
    _timer?.cancel();
    _timer = null;
  }

  void _tick() {
    for (final VoidCallback listener in _listeners.toList()) {
      if (_listeners.contains(listener)) listener();
    }
  }
}
