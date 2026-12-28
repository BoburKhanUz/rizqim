import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

/// A button for what cannot be taken back: it acts only after a finger stayed on it for [duration]. A tap, a slip, a
/// finger that leaves it early do nothing.
class HoldButton extends StatefulWidget {
  const HoldButton({
    super.key,
    required this.label,
    required this.holdingLabel,
    required this.semanticsHint,
    required this.onHeld,
    this.onAccessibleHold,
    this.busy = false,
    this.duration = const Duration(seconds: 2),
  });

  final String label;
  final String holdingLabel;
  final String semanticsHint;

  /// `null`: off.
  final VoidCallback? onHeld;

  /// A screen reader's "double-tap and hold" arrives as one signal, not as a finger that stays: what to do then
  /// (ask once more).
  final VoidCallback? onAccessibleHold;
  final bool busy;
  final Duration duration;

  @override
  State<HoldButton> createState() => _HoldButtonState();
}

class _HoldButtonState extends State<HoldButton>
    with SingleTickerProviderStateMixin {
  late final AnimationController _held = AnimationController(
    vsync: this,
    duration: widget.duration,
    reverseDuration: const Duration(milliseconds: 200),
    // "Remove animations" in the phone's settings must not make two seconds into none
    animationBehavior: AnimationBehavior.preserve,
  )..addStatusListener(_onStatus);

  int? _finger;

  bool get _on => widget.onHeld != null && !widget.busy;

  void _onStatus(AnimationStatus status) {
    if (status != AnimationStatus.completed) return;
    _finger = null;
    _held.value = 0;
    if (!_on) return;
    HapticFeedback.heavyImpact();
    widget.onHeld!();
  }

  void _down(PointerDownEvent e) {
    if (!_on || _finger != null) return;
    _finger = e.pointer;
    HapticFeedback.selectionClick();
    _held.forward(from: 0);
  }

  void _move(PointerMoveEvent e) {
    if (e.pointer != _finger) return;
    final RenderBox box = context.findRenderObject()! as RenderBox;
    if (!box.size.contains(e.localPosition)) _letGo(e);
  }

  void _letGo(PointerEvent e) {
    if (e.pointer != _finger) return;
    _finger = null;
    _held.reverse();
  }

  @override
  void didUpdateWidget(HoldButton old) {
    super.didUpdateWidget(old);
    // What the finger is holding on to is not there any more
    if (!_on && _finger != null) {
      _finger = null;
      _held.value = 0;
    }
  }

  @override
  void dispose() {
    _held.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final Color fg = _on ? c.onDanger : c.fgMuted;
    return Semantics(
      button: true,
      enabled: _on,
      label: widget.label,
      hint: widget.semanticsHint,
      onLongPress: _on ? widget.onAccessibleHold : null,
      excludeSemantics: true,
      child: Listener(
        behavior: HitTestBehavior.opaque,
        onPointerDown: _down,
        onPointerMove: _move,
        onPointerUp: _letGo,
        onPointerCancel: _letGo,
        child: ClipRRect(
          borderRadius: BorderRadius.circular(RzRadius.card),
          child: AnimatedBuilder(
            animation: _held,
            builder: (BuildContext context, Widget? _) => Stack(
              children: <Widget>[
                Positioned.fill(
                  child: ColoredBox(color: _on ? c.danger : c.surface2),
                ),
                Positioned.fill(
                  child: FractionallySizedBox(
                    alignment: AlignmentDirectional.centerStart,
                    widthFactor: _held.value,
                    child: ColoredBox(
                      color: Colors.black.withValues(alpha: 0.28),
                    ),
                  ),
                ),
                ConstrainedBox(
                  constraints: const BoxConstraints(minHeight: 64),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 16,
                      vertical: 8,
                    ),
                    child: Row(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: <Widget>[
                        if (widget.busy)
                          SizedBox.square(
                            dimension: 22,
                            child: CircularProgressIndicator(
                              strokeWidth: 3,
                              color: fg,
                            ),
                          )
                        else
                          Icon(Icons.touch_app_outlined, color: fg),
                        const SizedBox(width: 10),
                        Flexible(
                          child: Text(
                            _held.isForwardOrCompleted
                                ? widget.holdingLabel
                                : widget.label,
                            textAlign: TextAlign.center,
                            style: RzType.headline.copyWith(color: fg),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
