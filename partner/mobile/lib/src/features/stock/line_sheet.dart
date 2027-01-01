import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../orders/order_widgets.dart' show BusyButton, isTight;
import 'decimal_field.dart';
import 'stock_widgets.dart';
import 'stock_words.dart';
import 'unit_choice.dart';

/// "Qatorni tuzatish": one line as it goes into the stock.
Future<void> openLineSheet(
  BuildContext context, {
  required StockDesk desk,
  required StockLine line,
}) => showModalBottomSheet<void>(
  context: context,
  isScrollControlled: true,
  useSafeArea: true,
  showDragHandle: true,
  builder: (BuildContext context) => _LineSheet(desk: desk, line: line),
);

class _LineSheet extends StatefulWidget {
  const _LineSheet({required this.desk, required this.line});

  final StockDesk desk;
  final StockLine line;

  @override
  State<_LineSheet> createState() => _LineSheetState();
}

/// The fields whose refusal is said beside them.
final RegExp _placed = RegExp(
  r'^(ingredient_id|new(\.name)?|quantity|amount|pack_each)$',
);

class _LineSheetState extends State<_LineSheet> {
  /// How many ingredients are offered for what is typed.
  static const int _shown = 6;

  LineEdit _change = const LineEdit();
  late final TextEditingController _name = TextEditingController(
    text: _row.target.name,
  );
  late final AppLifecycleListener _life;
  late final StreamSubscription<void> _changes;
  List<StockTarget> _all = const <StockTarget>[];
  bool _searching = false;
  bool _checked = false;
  bool _done = false;

  StockDesk get _desk => widget.desk;
  StockLine get _line => widget.line;
  StockRow get _row => StockRow(_line, _desk.edits.withEdit(_line, _change));

  /// While its field is empty the number of the paper is no answer: it is typed again, or the sheet is left.
  bool get _emptied =>
      _change.quantity != null && !Decimals.isMore(_change.quantity!.text);

  /// Typed, but nothing of the list chosen: it is not known which ingredient is meant.
  bool get _unclear {
    final StockTarget target = _row.target;
    return _name.text.trim().isEmpty ||
        (!target.isNew && plainName(_name.text) != plainName(target.name));
  }

  @override
  void initState() {
    super.initState();
    // Android may close the app in the background: what was typed is kept as if the sheet were left
    _life = AppLifecycleListener(onHide: _keep);
    _changes = _desk.changes.listen((void _) {
      // Another phone finished the list, or the photos are gone
      if (mounted && _desk.step != StockStep.check) {
        _done = true;
        Navigator.of(context).pop();
      }
    });
    unawaited(
      _desk.ingredients().then((List<StockTarget> all) {
        if (mounted) setState(() => _all = all);
      }),
    );
  }

  @override
  void dispose() {
    _life.dispose();
    unawaited(_changes.cancel());
    _name.dispose();
    super.dispose();
  }

  void _set(LineEdit part) =>
      setState(() => _change = _change.withChange(part));

  /// An emptied field is no answer: what was there stays. Anything else that somebody typed is never dropped without a
  /// word.
  void _keep() {
    final LineEdit kept = _emptied ? _change.withoutQuantity() : _change;
    if (!kept.isEmpty) _desk.edit(_line, kept);
  }

  void _save() {
    setState(() => _checked = true);
    if (_unclear || _emptied || _row.open.isNotEmpty) return;
    _desk.edit(_line, _change.withChange(const LineEdit(answered: true)));
    _close();
  }

  void _skip() {
    _keep();
    _desk.edit(_line, const LineEdit(skip: true));
    _close();
  }

  void _close() {
    _done = true;
    Navigator.of(context).pop();
  }

  void _choose(StockTarget target) {
    FocusManager.instance.primaryFocus?.unfocus();
    _name.text = target.name;
    _searching = false;
    _set(LineEdit(target: target, each: const Typed(null)));
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final StockRow row = _row;
    final Map<String, String> errors =
        _desk.byLine[_line.key] ?? const <String, String>{};
    final double keyboard = MediaQuery.viewInsetsOf(context).bottom;
    final bool low =
        MediaQuery.sizeOf(context).height -
            keyboard -
            kMinInteractiveDimension <
        lowView;
    String? needed(bool isOpen) =>
        _checked && isOpen ? tr.t('stock.quantityNeeded') : null;
    return PopScope<Object?>(
      onPopInvokedWithResult: (bool didPop, Object? _) {
        if (didPop && !_done) _keep();
      },
      child: Padding(
        padding: EdgeInsets.only(bottom: keyboard),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            Flexible(
              child: SingleChildScrollView(
                padding: const EdgeInsets.symmetric(horizontal: 20),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: <Widget>[
                    Semantics(
                      header: true,
                      child: Text(
                        tr.t('stock.edit'),
                        style: RzType.title.copyWith(color: c.fg),
                      ),
                    ),
                    const SizedBox(height: 12),
                    _Strip(desk: _desk, line: _line),
                    for (final MapEntry<String, String> e in errors.entries)
                      if (!_placed.hasMatch(e.key)) ...<Widget>[
                        ...problemNotices(<String>[e.value]),
                        const SizedBox(height: 12),
                      ],
                    _Labelled(
                      label: tr.t('stock.ingredient'),
                      error: _checked && _unclear
                          ? tr.t(
                              _name.text.trim().isEmpty
                                  ? 'stock.ingredientNeeded'
                                  : 'stock.ingredientChoose',
                            )
                          : errors['ingredient_id'] ??
                                errors['new.name'] ??
                                errors['new'],
                      field: (InputDecoration decoration) => TextField(
                        key: const Key('sheet-name'),
                        controller: _name,
                        decoration: decoration,
                        style: RzType.headline.copyWith(color: c.fg),
                        inputFormatters: <TextInputFormatter>[
                          LengthLimitingTextInputFormatter(120),
                        ],
                        textInputAction: TextInputAction.done,
                        // The names that are found stand under it
                        scrollPadding: const EdgeInsets.fromLTRB(
                          20,
                          40,
                          20,
                          160,
                        ),
                        onChanged: (String text) {
                          _searching = true;
                          final String name = text.trim();
                          if (!row.target.isNew) return setState(() {});
                          // Its last letter is no name
                          name.isEmpty
                              ? setState(
                                  () => _change = _change.withoutTarget(),
                                )
                              : _set(LineEdit(target: StockTarget(name: name)));
                        },
                      ),
                    ),
                    if (_searching) ..._found(tr, c, row),
                    const SizedBox(height: 14),
                    _Labelled(
                      label: tr.t('stock.quantity'),
                      error:
                          needed(
                            _emptied || row.open.contains(OpenPlace.quantity),
                          ) ??
                          errors['quantity'],
                      beside: row.units.length > 1
                          ? UnitChoice(
                              units: row.units,
                              value: row.unit.unit,
                              name: row.target.name,
                              onChoose: (StockUnit unit) => _set(
                                LineEdit(unit: unit, each: const Typed(null)),
                              ),
                            )
                          : Text(
                              unitText(tr, row.unit.unit),
                              style: RzType.body.copyWith(
                                color: c.fg,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                      field: (InputDecoration decoration) => DecimalField(
                        key: const Key('sheet-quantity'),
                        value: _emptied ? _change.quantity!.text : row.quantity,
                        decoration: decoration,
                        onChanged: (String? v) =>
                            _set(LineEdit(quantity: Typed(v))),
                      ),
                    ),
                    if (row.asksEach case final EachAsk ask) ...<Widget>[
                      const SizedBox(height: 14),
                      _Labelled(
                        label: eachQuestion(tr, ask),
                        error:
                            needed(row.open.contains(OpenPlace.each)) ??
                            errors['pack_each'],
                        field: (InputDecoration decoration) => DecimalField(
                          key: const Key('sheet-each'),
                          value: row.eachTyped,
                          decoration: decoration,
                          onChanged: (String? v) {
                            if (_emptied) _change = _change.withoutQuantity();
                            _set(LineEdit(each: Typed(v)));
                          },
                        ),
                      ),
                    ],
                    const SizedBox(height: 14),
                    _Labelled(
                      label: tr.t('stock.amount'),
                      error: errors['amount'],
                      field: (InputDecoration decoration) => DecimalField(
                        key: const Key('sheet-amount'),
                        value: _change.amount == null
                            ? Decimals.tidy(row.amount)
                            : _change.amount!.text,
                        decimals: 2,
                        decoration: decoration,
                        onChanged: (String? v) =>
                            _set(LineEdit(amount: Typed(v))),
                      ),
                    ),
                    const SizedBox(height: 16),
                    if (low) _buttons(tr, skip: keyboard == 0),
                  ],
                ),
              ),
            ),
            if (!low)
              SafeArea(
                top: false,
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(20, 6, 20, 8),
                  child: _buttons(tr, skip: keyboard == 0),
                ),
              ),
          ],
        ),
      ),
    );
  }

  Widget _buttons(AppL10n tr, {required bool skip}) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: 4,
    children: <Widget>[
      BusyButton(
        key: const Key('sheet-save'),
        label: tr.t('stock.photo.save'),
        onPressed: _save,
      ),
      if (skip)
        QuietButton(
          key: const Key('sheet-skip'),
          label: tr.t('stock.skip'),
          onPressed: _skip,
        ),
    ],
  );

  /// The ingredients of the store with what is typed in their name, and a new one of that name.
  List<Widget> _found(AppL10n tr, RzColors c, StockRow row) {
    final String typed = _name.text.trim();
    final String wanted = plainName(typed);
    final bool isNew =
        wanted.isNotEmpty &&
        !_all.any((StockTarget one) => plainName(one.name) == wanted);
    final List<StockTarget> choices = <StockTarget>[
      ...matchingIngredients(_all, typed).take(_shown),
      if (isNew) StockTarget(name: typed),
    ];
    if (choices.isEmpty) return const <Widget>[];
    return <Widget>[
      const SizedBox(height: 6),
      StockList(
        children: <Widget>[
          for (final StockTarget one in choices)
            InkWell(
              key: Key('sheet-choose-${one.id ?? 'new'}'),
              onTap: () => _choose(one),
              child: ConstrainedBox(
                constraints: const BoxConstraints(minHeight: 48),
                child: Padding(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 14,
                    vertical: 8,
                  ),
                  child: Align(
                    alignment: AlignmentDirectional.centerStart,
                    heightFactor: 1,
                    child: Text(
                      one.isNew
                          ? tr.t('stock.ingredientNew', <String, Object?>{
                              'name': one.name,
                            })
                          : one.name,
                      style: RzType.body.copyWith(
                        color: one.isNew ? c.brandSoftFg : c.fg,
                        fontWeight: one.isNew ? FontWeight.w700 : null,
                      ),
                    ),
                  ),
                ),
              ),
            ),
        ],
      ),
    ];
  }
}

/// A field under its name; what is wrong with it under the field.
class _Labelled extends StatelessWidget {
  const _Labelled({
    required this.label,
    required this.field,
    this.error,
    this.beside,
  });

  final String label;
  final String? error;
  final Widget? beside;
  final Widget Function(InputDecoration decoration) field;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final Widget input = Semantics(
      container: true,
      label: label,
      child: field(
        InputDecoration(
          enabledBorder: error == null
              ? null
              : OutlineInputBorder(
                  borderRadius: BorderRadius.circular(RzRadius.control),
                  borderSide: BorderSide(color: c.danger),
                ),
        ),
      ),
    );
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        ExcludeSemantics(
          child: Text(
            label,
            style: RzType.footnote.copyWith(
              color: c.fgMuted,
              fontWeight: FontWeight.w700,
            ),
          ),
        ),
        const SizedBox(height: 4),
        if (beside == null)
          input
        else if (isTight(context)) ...<Widget>[
          input,
          const SizedBox(height: 8),
          Align(alignment: AlignmentDirectional.centerStart, child: beside),
        ] else
          LayoutBuilder(
            builder: (BuildContext context, BoxConstraints box) => Row(
              spacing: 10,
              children: <Widget>[
                Expanded(child: input),
                ConstrainedBox(
                  constraints: BoxConstraints(maxWidth: box.maxWidth - 110),
                  child: beside,
                ),
              ],
            ),
          ),
        if (error != null)
          Padding(
            padding: const EdgeInsets.only(top: 4),
            child: Semantics(
              liveRegion: true,
              child: Text(
                error!,
                style: RzType.footnote.copyWith(
                  color: c.dangerSoftFg,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ),
          ),
      ],
    );
  }
}

/// The line cut out of its photo; nothing where its place is not known.
class _Strip extends StatelessWidget {
  const _Strip({required this.desk, required this.line});

  final StockDesk desk;
  final StockLine line;

  @override
  Widget build(BuildContext context) {
    final PhotoBox? box = line.box;
    StockPhoto? photo;
    for (final StockPhoto p in desk.current?.photos ?? const <StockPhoto>[]) {
      if (p.n == line.photo) photo = p;
    }
    if (box == null || photo == null || photo.width < 1 || photo.height < 1) {
      return const SizedBox.shrink();
    }
    final PhotoBox part = stripOf(box);
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(RzRadius.control),
        child: AspectRatio(
          aspectRatio: (part.w * photo.width) / (part.h * photo.height),
          child: LayoutBuilder(
            builder: (BuildContext context, BoxConstraints view) {
              final double width = view.maxWidth / part.w;
              final double height = view.maxHeight / part.h;
              return Stack(
                children: <Widget>[
                  Positioned(
                    left: -part.x * width,
                    top: -part.y * height,
                    width: width,
                    height: height,
                    child: PaperImage(
                      desk: desk,
                      n: line.photo,
                      builder: (BuildContext context, Uint8List? jpeg) =>
                          PaperThumb(jpeg: jpeg, width: width),
                    ),
                  ),
                ],
              );
            },
          ),
        ),
      ),
    );
  }
}
