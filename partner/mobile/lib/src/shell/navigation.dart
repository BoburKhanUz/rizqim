import 'package:flutter/widgets.dart';

import '../services.dart';

/// Shows the shell's section [route] (`shellTabs`), closing whatever is above it.
void openTab(BuildContext context, String route) {
  PartnerScope.of(context).tab.value = route;
  Navigator.of(context).popUntil((Route<Object?> r) => r.isFirst);
}
