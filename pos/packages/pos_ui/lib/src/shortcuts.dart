import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import 'scan_listener.dart';

/// F1, Ctrl+/: the list of keys.
class PosHelpIntent extends Intent {
  const PosHelpIntent();
}

/// F2: focus the dish search.
class PosSearchIntent extends Intent {
  const PosSearchIntent();
}

/// F3: the hall map.
class PosFloorIntent extends Intent {
  const PosFloorIntent();
}

/// F4: the next customer.
class PosNewSaleIntent extends Intent {
  const PosNewSaleIntent();
}

/// F5: send the held dishes to the kitchen.
class PosSendHeldIntent extends Intent {
  const PosSendHeldIntent();
}

/// F6: pick cash (picks only).
class PosCashTenderIntent extends Intent {
  const PosCashTenderIntent();
}

/// F7: pick card (picks only).
class PosCardTenderIntent extends Intent {
  const PosCardTenderIntent();
}

/// F8: open the payment window (takes no money).
class PosOpenPaymentIntent extends Intent {
  const PosOpenPaymentIntent();
}

/// F9: print the pre-check or a copy of the receipt.
class PosPrintIntent extends Intent {
  const PosPrintIntent();
}

/// Ctrl+Enter: the only key that takes money.
class PosConfirmPaymentIntent extends Intent {
  const PosConfirmPaymentIntent();
}

/// Ctrl+1..9: the section at [index] (from 0).
class PosSectionIntent extends Intent {
  const PosSectionIntent(this.index);
  final int index;
}

/// Up / Down: the cart line above ([delta] -1) or below (+1).
class PosCartSelectIntent extends Intent {
  const PosCartSelectIntent(this.delta);
  final int delta;
}

/// Ctrl+Plus / Ctrl+Minus: the selected line's quantity.
class PosCartStepIntent extends Intent {
  const PosCartStepIntent(this.delta);
  final int delta;
}

/// Ctrl+Delete: remove the selected line.
class PosCartRemoveIntent extends Intent {
  const PosCartRemoveIntent();
}

/// Ctrl+N: clear the cart.
class PosClearCartIntent extends Intent {
  const PosClearCartIntent();
}

/// Ctrl+L: lock the screen.
class PosLockIntent extends Intent {
  const PosLockIntent();
}

/// Esc: back. A dialog is closed by Flutter's own Esc.
class PosBackIntent extends Intent {
  const PosBackIntent();
}

/// One row of the key table: what the help shows and what is bound.
class PosShortcut {
  const PosShortcut({
    required this.keys,
    required this.label,
    required this.scope,
    required this.bindings,
  });

  /// As shown to the cashier.
  final String keys;

  /// Uzbek action name.
  final String label;

  /// Uzbek name of where it works.
  final String scope;

  final Map<ShortcutActivator, Intent> bindings;
}

/// The one table of keys: the [Shortcuts] map and the help dialog are both built from it. Only function keys, Ctrl
/// chords, Esc and (on a focused cart) arrows: scanners and number entry own letters, digits, +, - and Enter.
const List<PosShortcut> posShortcuts = <PosShortcut>[
  PosShortcut(
    keys: 'F1, Ctrl+/',
    label: "Yordam: tugmalar ro'yxati",
    scope: 'Hamma joyda',
    bindings: <ShortcutActivator, Intent>{
      SingleActivator(LogicalKeyboardKey.f1, includeRepeats: false):
          PosHelpIntent(),
      SingleActivator(
        LogicalKeyboardKey.slash,
        control: true,
        includeRepeats: false,
      ): PosHelpIntent(),
    },
  ),
  PosShortcut(
    keys: 'F2',
    label: "Taom qidirish maydoniga o'tish",
    scope: 'Tez kassa, buyurtma',
    bindings: <ShortcutActivator, Intent>{
      SingleActivator(LogicalKeyboardKey.f2, includeRepeats: false):
          PosSearchIntent(),
    },
  ),
  PosShortcut(
    keys: 'F3',
    label: 'Zal (stol tanlash)',
    scope: "Bo'limlar",
    bindings: <ShortcutActivator, Intent>{
      SingleActivator(LogicalKeyboardKey.f3, includeRepeats: false):
          PosFloorIntent(),
    },
  ),
  PosShortcut(
    keys: 'F4',
    label: 'Keyingi mijoz',
    scope: 'Tez kassa',
    bindings: <ShortcutActivator, Intent>{
      SingleActivator(LogicalKeyboardKey.f4, includeRepeats: false):
          PosNewSaleIntent(),
    },
  ),
  PosShortcut(
    keys: 'F5',
    label: 'Hozir yuborish (oshxonaga)',
    scope: 'Buyurtma',
    bindings: <ShortcutActivator, Intent>{
      SingleActivator(LogicalKeyboardKey.f5, includeRepeats: false):
          PosSendHeldIntent(),
    },
  ),
  PosShortcut(
    keys: 'F6 / F7',
    label: 'Naqd / Karta ni tanlash (pul olinmaydi)',
    scope: "To'lov",
    bindings: <ShortcutActivator, Intent>{
      SingleActivator(LogicalKeyboardKey.f6, includeRepeats: false):
          PosCashTenderIntent(),
      SingleActivator(LogicalKeyboardKey.f7, includeRepeats: false):
          PosCardTenderIntent(),
    },
  ),
  PosShortcut(
    keys: 'F8',
    label: "To'lov oynasini ochish (pul olinmaydi)",
    scope: 'Tez kassa, buyurtma, schyot',
    bindings: <ShortcutActivator, Intent>{
      SingleActivator(LogicalKeyboardKey.f8, includeRepeats: false):
          PosOpenPaymentIntent(),
    },
  ),
  PosShortcut(
    keys: 'F9',
    label: 'Pre-chek yoki chek nusxasini chop etish',
    scope: 'Schyot',
    bindings: <ShortcutActivator, Intent>{
      SingleActivator(LogicalKeyboardKey.f9, includeRepeats: false):
          PosPrintIntent(),
    },
  ),
  PosShortcut(
    keys: 'Ctrl+Enter',
    label: "To'lash (tasdiqlash)",
    scope: "To'lov",
    bindings: <ShortcutActivator, Intent>{
      SingleActivator(
        LogicalKeyboardKey.enter,
        control: true,
        includeRepeats: false,
      ): PosConfirmPaymentIntent(),
      SingleActivator(
        LogicalKeyboardKey.numpadEnter,
        control: true,
        includeRepeats: false,
      ): PosConfirmPaymentIntent(),
    },
  ),
  PosShortcut(
    keys: 'Ctrl+1…9',
    label: "Bo'limlar orasida o'tish",
    scope: "Bo'limlar",
    bindings: <ShortcutActivator, Intent>{
      SingleActivator(
        LogicalKeyboardKey.digit1,
        control: true,
        includeRepeats: false,
      ): PosSectionIntent(
        0,
      ),
      SingleActivator(
        LogicalKeyboardKey.digit2,
        control: true,
        includeRepeats: false,
      ): PosSectionIntent(
        1,
      ),
      SingleActivator(
        LogicalKeyboardKey.digit3,
        control: true,
        includeRepeats: false,
      ): PosSectionIntent(
        2,
      ),
      SingleActivator(
        LogicalKeyboardKey.digit4,
        control: true,
        includeRepeats: false,
      ): PosSectionIntent(
        3,
      ),
      SingleActivator(
        LogicalKeyboardKey.digit5,
        control: true,
        includeRepeats: false,
      ): PosSectionIntent(
        4,
      ),
      SingleActivator(
        LogicalKeyboardKey.digit6,
        control: true,
        includeRepeats: false,
      ): PosSectionIntent(
        5,
      ),
      SingleActivator(
        LogicalKeyboardKey.digit7,
        control: true,
        includeRepeats: false,
      ): PosSectionIntent(
        6,
      ),
      SingleActivator(
        LogicalKeyboardKey.digit8,
        control: true,
        includeRepeats: false,
      ): PosSectionIntent(
        7,
      ),
      SingleActivator(
        LogicalKeyboardKey.digit9,
        control: true,
        includeRepeats: false,
      ): PosSectionIntent(
        8,
      ),
    },
  ),
  PosShortcut(
    keys: '↑ / ↓',
    label: 'Savat qatorini tanlash',
    scope: 'Savat',
    bindings: <ShortcutActivator, Intent>{
      SingleActivator(LogicalKeyboardKey.arrowUp): PosCartSelectIntent(-1),
      SingleActivator(LogicalKeyboardKey.arrowDown): PosCartSelectIntent(1),
    },
  ),
  PosShortcut(
    keys: 'Ctrl+Plus / Ctrl+Minus',
    label: 'Miqdor +1 / −1',
    scope: 'Savat',
    bindings: <ShortcutActivator, Intent>{
      SingleActivator(
        LogicalKeyboardKey.equal,
        control: true,
        includeRepeats: false,
      ): PosCartStepIntent(
        1,
      ),
      SingleActivator(
        LogicalKeyboardKey.equal,
        control: true,
        shift: true,
        includeRepeats: false,
      ): PosCartStepIntent(
        1,
      ),
      SingleActivator(
        LogicalKeyboardKey.add,
        control: true,
        includeRepeats: false,
      ): PosCartStepIntent(
        1,
      ),
      SingleActivator(
        LogicalKeyboardKey.numpadAdd,
        control: true,
        includeRepeats: false,
      ): PosCartStepIntent(
        1,
      ),
      SingleActivator(
        LogicalKeyboardKey.minus,
        control: true,
        includeRepeats: false,
      ): PosCartStepIntent(
        -1,
      ),
      SingleActivator(
        LogicalKeyboardKey.numpadSubtract,
        control: true,
        includeRepeats: false,
      ): PosCartStepIntent(
        -1,
      ),
    },
  ),
  PosShortcut(
    keys: 'Ctrl+Delete',
    label: 'Qatorni olib tashlash',
    scope: 'Savat',
    bindings: <ShortcutActivator, Intent>{
      SingleActivator(
        LogicalKeyboardKey.delete,
        control: true,
        includeRepeats: false,
      ): PosCartRemoveIntent(),
    },
  ),
  PosShortcut(
    keys: 'Ctrl+N',
    label: "Tozalash (savat bo'sh bo'lmasa so'raydi)",
    scope: 'Tez kassa',
    bindings: <ShortcutActivator, Intent>{
      SingleActivator(
        LogicalKeyboardKey.keyN,
        control: true,
        includeRepeats: false,
      ): PosClearCartIntent(),
    },
  ),
  PosShortcut(
    keys: 'Ctrl+L',
    label: 'Ekranni qulflash (PIN)',
    scope: 'Hamma joyda',
    bindings: <ShortcutActivator, Intent>{
      SingleActivator(
        LogicalKeyboardKey.keyL,
        control: true,
        includeRepeats: false,
      ): PosLockIntent(),
    },
  ),
  PosShortcut(
    keys: 'Esc',
    label: "Orqaga / oynani yopish (to'lov boshlangan bo'lsa so'raydi)",
    scope: 'Hamma joyda',
    bindings: <ShortcutActivator, Intent>{
      SingleActivator(LogicalKeyboardKey.escape, includeRepeats: false):
          PosBackIntent(),
    },
  ),
];

final Map<ShortcutActivator, Intent> _bindings = <ShortcutActivator, Intent>{
  for (final PosShortcut s in posShortcuts) ...s.bindings,
};

/// An action that exists only while [enabled] says so: a disabled one lets the key pass on.
class PosShortcutAction<T extends Intent> extends Action<T> {
  PosShortcutAction(this.onInvoke, {this.enabled});

  final void Function(T intent) onInvoke;
  final bool Function()? enabled;

  @override
  bool isEnabled(T intent) => enabled?.call() ?? true;

  @override
  Object? invoke(T intent) {
    onInvoke(intent);
    return null;
  }
}

/// Ignores every shortcut while [blocked] (a scan burst in flight, or the page is under a dialog).
class PosShortcutManager extends ShortcutManager {
  PosShortcutManager({required this.blocked}) : super(shortcuts: _bindings);

  final bool Function() blocked;

  @override
  KeyEventResult handleKeypress(BuildContext context, KeyEvent event) =>
      blocked() ? KeyEventResult.ignored : super.handleKeypress(context, event);
}

/// Whether the pages below are on screen (a tab of an `IndexedStack` that is not shown is not).
class PosShortcutActivity extends InheritedWidget {
  const PosShortcutActivity({
    super.key,
    required this.active,
    required super.child,
  });

  final bool active;

  static bool of(BuildContext context) =>
      context
          .dependOnInheritedWidgetOfExactType<PosShortcutActivity>()
          ?.active ??
      true;

  @override
  bool updateShouldNotify(PosShortcutActivity old) => active != old.active;
}

/// A page with keys: the table's [Shortcuts], this page's [actions] and a focus scope that owns the focus, so the keys
/// reach the page. An inner page's actions win over an outer one's. A page that is not shown holds no focus, and
/// nothing fires while another route (a dialog, a sheet, another page) is over this one.
class PosShortcutPage extends StatefulWidget {
  const PosShortcutPage({
    super.key,
    required this.actions,
    required this.child,
  });

  final Map<Type, Action<Intent>> actions;
  final Widget child;

  @override
  State<PosShortcutPage> createState() => _PosShortcutPageState();
}

class _PosShortcutPageState extends State<PosShortcutPage> {
  final FocusScopeNode _scope = FocusScopeNode(debugLabel: 'PosShortcutPage');
  late final PosShortcutManager _manager = PosShortcutManager(
    blocked: () => !_current || KeyboardScanListener.scanInFlight(context),
  );
  bool _current = true;
  bool _active = true;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _current = ModalRoute.isCurrentOf(context) ?? true;
    final bool active = PosShortcutActivity.of(context);
    if (active && !_active) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted && _active) _scope.requestFocus();
      });
    }
    _active = active;
  }

  @override
  void dispose() {
    _scope.dispose();
    _manager.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => ExcludeFocus(
    excluding: !_active,
    child: Shortcuts.manager(
      manager: _manager,
      child: Actions(
        actions: widget.actions,
        child: FocusScope(
          node: _scope,
          autofocus: _active,
          child: widget.child,
        ),
      ),
    ),
  );
}

/// The list of keys ([posShortcuts]); Esc closes it.
class ShortcutHelpDialog extends StatelessWidget {
  const ShortcutHelpDialog({super.key});

  @override
  Widget build(BuildContext context) {
    final TextTheme text = Theme.of(context).textTheme;
    return AlertDialog(
      title: const Text('Klaviatura tugmalari'),
      content: SizedBox(
        width: 640,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: <Widget>[
              for (final PosShortcut s in posShortcuts)
                Padding(
                  key: ValueKey<String>('shortcut-${s.keys}'),
                  padding: const EdgeInsets.symmetric(vertical: 4),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: <Widget>[
                      SizedBox(
                        width: 200,
                        child: Text(s.keys, style: text.titleSmall),
                      ),
                      Expanded(child: Text(s.label)),
                      const SizedBox(width: 8),
                      SizedBox(
                        width: 130,
                        child: Text(s.scope, style: text.bodySmall),
                      ),
                    ],
                  ),
                ),
            ],
          ),
        ),
      ),
      actions: <Widget>[
        TextButton(
          autofocus: true,
          onPressed: () => Navigator.of(context).pop(),
          child: const Text('Yopish'),
        ),
      ],
    );
  }
}
