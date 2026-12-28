import 'package:flutter/widgets.dart';

import 'courier_platform.dart';
import 'device_settings.dart';

/// Counts the private screens that are open: the phone is told when the first one opens and when the last one is gone.
class PrivateScreens {
  PrivateScreens(this._security);

  final ScreenSecurity _security;
  int _open = 0;

  void opened() {
    if (_open++ == 0) _security.secureScreen(on: true).ignore();
  }

  void closed() {
    if (--_open == 0) _security.secureScreen(on: false).ignore();
  }
}

/// A screen with a customer or money on it (`CourierRoute.private`). Private from before its first frame until it has
/// left the screen, also while another one lies on top of it.
class PrivateScreen extends StatefulWidget {
  const PrivateScreen({super.key, required this.child});

  final Widget child;

  @override
  State<PrivateScreen> createState() => _PrivateScreenState();
}

class _PrivateScreenState extends State<PrivateScreen> {
  PrivateScreens? _screens;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_screens != null) return;
    _screens = PlatformScope.of(context).screen..opened();
  }

  @override
  void dispose() {
    _screens?.closed();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => widget.child;
}
