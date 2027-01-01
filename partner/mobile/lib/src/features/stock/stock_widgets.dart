import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/notice.dart';
import '../orders/order_widgets.dart' show isTight;

/// White with a thin edge and round corners; pressed as a whole when there is [onTap].
class StockCard extends StatelessWidget {
  const StockCard({super.key, required this.child, this.onTap});

  final Widget child;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return Material(
      color: c.surface,
      clipBehavior: Clip.antiAlias,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(RzRadius.card),
        side: BorderSide(color: c.line),
      ),
      child: onTap == null ? child : InkWell(onTap: onTap, child: child),
    );
  }
}

/// Rows in one card, a line between them.
class StockList extends StatelessWidget {
  const StockList({super.key, required this.children});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) => StockCard(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        for (final (int i, Widget row) in children.indexed) ...<Widget>[
          if (i > 0) Divider(height: 1, thickness: 1, color: context.rz.line),
          row,
        ],
      ],
    ),
  );
}

/// What something is on the left, a number on the right; with large letters the number goes under it.
class TwoSides extends StatelessWidget {
  const TwoSides({super.key, required this.left, required this.right});

  final Widget left;
  final Widget right;

  @override
  Widget build(BuildContext context) => isTight(context)
      ? Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            left,
            Align(alignment: AlignmentDirectional.centerEnd, child: right),
          ],
        )
      : Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 12,
          children: <Widget>[
            Expanded(child: left),
            right,
          ],
        );
}

/// The way out of a step that is not the way on.
class QuietButton extends StatelessWidget {
  const QuietButton({
    super.key,
    required this.label,
    required this.onPressed,
    this.icon,
    this.color,
    this.inset = 12,
  });

  final String label;

  /// 0: under a text, on its edge.
  final double inset;
  final VoidCallback? onPressed;
  final IconData? icon;
  final Color? color;

  @override
  Widget build(BuildContext context) => TextButton(
    onPressed: onPressed,
    style: TextButton.styleFrom(
      foregroundColor: color ?? context.rz.fgMuted,
      minimumSize: const Size(64, 48),
      padding: EdgeInsets.symmetric(horizontal: inset, vertical: 8),
      textStyle: RzType.body.copyWith(fontWeight: FontWeight.w700),
    ),
    child: Row(
      mainAxisSize: MainAxisSize.min,
      mainAxisAlignment: MainAxisAlignment.center,
      children: <Widget>[
        if (icon != null) ...<Widget>[
          Icon(icon, size: 20),
          const SizedBox(width: 8),
        ],
        Flexible(child: Text(label, textAlign: TextAlign.center)),
      ],
    ),
  );
}

/// What came of a press, each once.
List<Widget> problemNotices(Iterable<String> texts) => <Widget>[
  for (final String text in texts.toSet())
    Notice(tone: NoticeTone.danger, text: text),
];

/// Whether the keyboard is open. A Scaffold keeps that from what is inside it, so this stands above.
class Typing extends InheritedWidget {
  Typing({super.key, required BuildContext context, required super.child})
    : isOn = MediaQuery.viewInsetsOf(context).bottom > 0;

  final bool isOn;

  static bool of(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<Typing>()?.isOn ?? false;

  @override
  bool updateShouldNotify(Typing old) => old.isOn != isOn;
}

/// A phone on its side, half a screen: of this [height] no room is left for a field above the buttons, and they scroll
/// with the rest. Without a keyboard there are more of them, and large letters make them higher.
bool isLowView(BuildContext context, double height, {required bool typing}) =>
    height < (typing ? 200 : MediaQuery.textScalerOf(context).scale(200));

/// One step of the way from the photos into the stock: what scrolls, and under it, always in reach of the thumb and
/// above the keyboard, the way on.
class StepFrame extends StatelessWidget {
  const StepFrame({
    super.key,
    required this.children,
    this.scroll,
    this.problems = const <String>[],
    this.actions = const <Widget>[],
  });

  final List<Widget> children;
  final ScrollController? scroll;

  /// Said beside the buttons, wherever the page is scrolled to.
  final List<String> problems;
  final List<Widget> actions;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    // While something is typed the keyboard leaves no room for more than the button
    final bool typing = Typing.of(context);
    return LayoutBuilder(
      builder: (BuildContext context, BoxConstraints box) {
        final bool low = isLowView(context, box.maxHeight, typing: typing);
        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            Expanded(
              child: SingleChildScrollView(
                controller: scroll,
                padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: <Widget>[
                    ...children,
                    if (low)
                      for (final Widget one in <Widget>[
                        ...problemNotices(problems),
                        ...actions,
                      ])
                        Padding(
                          padding: const EdgeInsets.only(top: 10),
                          child: one,
                        ),
                  ],
                ),
              ),
            ),
            if (!low && (actions.isNotEmpty || problems.isNotEmpty))
              DecoratedBox(
                decoration: BoxDecoration(
                  color: c.surface,
                  border: Border(top: BorderSide(color: c.line)),
                ),
                child: SafeArea(
                  top: false,
                  child: Padding(
                    padding: EdgeInsets.symmetric(
                      horizontal: 16,
                      vertical: typing ? 6 : 12,
                    ),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: 10,
                      children: <Widget>[
                        if (!typing && problems.isNotEmpty)
                          ConstrainedBox(
                            constraints: BoxConstraints(
                              maxHeight: box.maxHeight * 0.35,
                            ),
                            child: SingleChildScrollView(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.stretch,
                                spacing: 8,
                                children: problemNotices(problems),
                              ),
                            ),
                          ),
                        ...actions,
                      ],
                    ),
                  ),
                ),
              ),
          ],
        );
      },
    );
  }
}

/// The name of a step and a line about it, with something small beside them.
class StepHeading extends StatelessWidget {
  const StepHeading({super.key, required this.title, this.text, this.beside});

  final String title;
  final String? text;
  final Widget? beside;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    return Row(
      children: <Widget>[
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Semantics(
                header: true,
                child: Text(title, style: RzType.title.copyWith(color: c.fg)),
              ),
              if (text != null)
                Text(text!, style: RzType.body.copyWith(color: c.fgMuted)),
            ],
          ),
        ),
        if (beside != null) ...<Widget>[const SizedBox(width: 12), beside!],
      ],
    );
  }
}

/// Photo [n] of the import: ours, or fetched. [builder] gets `null` until it is here.
class PaperImage extends StatefulWidget {
  const PaperImage({
    super.key,
    required this.desk,
    required this.n,
    required this.builder,
  });

  final StockDesk desk;
  final int n;
  final Widget Function(BuildContext context, Uint8List? jpeg) builder;

  @override
  State<PaperImage> createState() => _PaperImageState();
}

class _PaperImageState extends State<PaperImage> {
  @override
  void initState() {
    super.initState();
    _read();
  }

  @override
  void didUpdateWidget(PaperImage old) {
    super.didUpdateWidget(old);
    if (old.n != widget.n || widget.desk.pictureHere(widget.n) == null) {
      _read();
    }
  }

  bool _reading = false;

  Future<void> _read() async {
    if (_reading || widget.desk.pictureHere(widget.n) != null) return;
    _reading = true;
    try {
      await widget.desk.picture(widget.n);
    } on PartnerException {
      // The step that needs it says so; here its place stays empty
    }
    _reading = false;
    if (mounted) setState(() {});
  }

  @override
  Widget build(BuildContext context) =>
      widget.builder(context, widget.desk.pictureHere(widget.n));
}

/// A photo in its place, no more of it in the memory than is shown.
class PaperThumb extends StatelessWidget {
  const PaperThumb({
    super.key,
    required this.jpeg,
    required this.width,
    this.alignment = Alignment.topCenter,
    this.label,
  });

  final Uint8List? jpeg;

  /// About how wide it is drawn.
  final double width;
  final Alignment alignment;
  final String? label;

  @override
  Widget build(BuildContext context) => ColoredBox(
    color: Color.alphaBlend(context.rz.surface2, context.rz.surface),
    child: jpeg == null
        ? const SizedBox.expand()
        : Image.memory(
            jpeg!,
            fit: BoxFit.cover,
            alignment: alignment,
            width: double.infinity,
            height: double.infinity,
            gaplessPlayback: true,
            semanticLabel: label,
            excludeFromSemantics: label == null,
            cacheWidth: (width * MediaQuery.devicePixelRatioOf(context)).ceil(),
          ),
  );
}

/// The store's clock and time zone, for the sentences that name a day.
({DateTime now, String timezone}) storeClock(PartnerServices services) => (
  now: services.data.clock.now(),
  timezone: services.data.session.bootstrap?.timezone ?? 'Asia/Tashkent',
);

/// The branch by its name for a person of several; `null`: there is only one.
String? branchLine(AppL10n tr, PartnerData data, int branchId) {
  final Bootstrap? me = data.session.bootstrap;
  if (me == null || me.branches.length < 2) return null;
  for (final PartnerBranch b in me.branches) {
    if (b.id == branchId) {
      return tr.t('stock.receipt.formBranch', <String, Object?>{
        'name': b.name,
      });
    }
  }
  return null;
}
