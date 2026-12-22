import 'dart:async';

import 'package:flutter/material.dart';
import 'package:pos_ui/pos_ui.dart';

import 'pos_scope.dart';

/// The keys that work on every working screen: help (F1, Ctrl+/), lock (Ctrl+L) and back (Esc). Put over the shell and
/// over every pushed page; a page's own [PosShortcutPage] overrides what it needs.
class CashierShortcuts extends StatelessWidget {
  const CashierShortcuts({
    super.key,
    required this.child,
    this.actions = const <Type, Action<Intent>>{},
  });

  final Widget child;
  final Map<Type, Action<Intent>> actions;

  @override
  Widget build(BuildContext context) => PosShortcutPage(
    actions: <Type, Action<Intent>>{
      PosHelpIntent: PosShortcutAction<PosHelpIntent>(
        (_) => unawaited(showShortcutHelp(context)),
      ),
      PosLockIntent: PosShortcutAction<PosLockIntent>(
        (_) => unawaited(PosScope.of(context).session.lock()),
      ),
      PosBackIntent: PosShortcutAction<PosBackIntent>(
        (_) => unawaited(Navigator.of(context).maybePop()),
        enabled: () => Navigator.of(context).canPop(),
      ),
      ...actions,
    },
    child: child,
  );
}

Future<void> showShortcutHelp(BuildContext context) => showDialog<void>(
  context: context,
  builder: (BuildContext _) => const ShortcutHelpDialog(),
);
