// The courier app's lib/src/shell/message_page.dart, unchanged: step U moves both copies to rizqim_mobile (docs/PHASE8_PLAN.md section 7).
import 'package:flutter/material.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

/// A button of a [MessagePage].
@immutable
class MessageAction {
  const MessageAction({required this.key, required this.label, this.onPressed});

  final Key key;
  final String label;

  /// `null`: cannot be pressed now.
  final VoidCallback? onPressed;
}

/// A whole screen that says one thing: what is the matter, what to do, and the buttons for it. The text scrolls, the
/// buttons stay at the bottom.
class MessagePage extends StatelessWidget {
  const MessagePage({
    super.key,
    required this.icon,
    required this.title,
    required this.text,
    this.extra,
    this.primary,
    this.secondary,
    this.tertiary,
  });

  final IconData icon;
  final String title;
  final String text;
  final Widget? extra;
  final MessageAction? primary;
  final MessageAction? secondary;
  final MessageAction? tertiary;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return Scaffold(
      body: SafeArea(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            Expanded(
              child: Center(
                child: SingleChildScrollView(
                  padding: const EdgeInsets.all(24),
                  child: Column(
                    children: <Widget>[
                      DecoratedBox(
                        decoration: BoxDecoration(
                          color: c.brandSoft,
                          shape: BoxShape.circle,
                        ),
                        child: Padding(
                          padding: const EdgeInsets.all(18),
                          child: Icon(icon, size: 36, color: c.brandSoftFg),
                        ),
                      ),
                      const SizedBox(height: 20),
                      Text(
                        title,
                        textAlign: TextAlign.center,
                        style: RzType.title.copyWith(color: c.fg),
                      ),
                      const SizedBox(height: 8),
                      Text(
                        text,
                        textAlign: TextAlign.center,
                        style: RzType.body.copyWith(color: c.fgMuted),
                      ),
                      if (extra != null) ...<Widget>[
                        const SizedBox(height: 16),
                        extra!,
                      ],
                    ],
                  ),
                ),
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: <Widget>[
                  if (primary case final MessageAction a)
                    FilledButton(
                      key: a.key,
                      onPressed: a.onPressed,
                      child: Text(a.label, textAlign: TextAlign.center),
                    ),
                  if (secondary case final MessageAction a) ...<Widget>[
                    const SizedBox(height: 8),
                    OutlinedButton(
                      key: a.key,
                      onPressed: a.onPressed,
                      child: Text(a.label, textAlign: TextAlign.center),
                    ),
                  ],
                  if (tertiary case final MessageAction a) ...<Widget>[
                    const SizedBox(height: 4),
                    TextButton(
                      key: a.key,
                      onPressed: a.onPressed,
                      style: TextButton.styleFrom(
                        minimumSize: const Size(64, 48),
                      ),
                      child: Text(a.label, textAlign: TextAlign.center),
                    ),
                  ],
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
