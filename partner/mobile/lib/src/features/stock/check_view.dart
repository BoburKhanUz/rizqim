import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/error_text.dart';
import '../../shell/notice.dart';
import 'line_row.dart';
import 'line_sheet.dart';
import 'photo_viewer.dart';
import 'stock_widgets.dart';
import 'stock_words.dart';

/// "Kirimni tekshirish": what was read, what is doubtful about it in yellow, and one button. The panel's
/// `Checking.tsx` as it is on a phone.
class CheckView extends StatefulWidget {
  const CheckView({super.key, required this.desk, required this.onDiscard});

  final StockDesk desk;

  /// Asks first unless [asked].
  final Future<void> Function({bool asked}) onDiscard;

  @override
  State<CheckView> createState() => _CheckViewState();
}

class _CheckViewState extends State<CheckView> {
  /// A place that waits to be filled: its field.
  final Map<(String, OpenPlace), FocusNode> _fields =
      <(String, OpenPlace), FocusNode>{};
  final Map<String, GlobalKey> _rows = <String, GlobalKey>{};
  PartnerException? _noPhotos;
  bool _leaving = false;

  StockDesk get _desk => widget.desk;

  @override
  void initState() {
    super.initState();
    unawaited(_readPhotos());
  }

  @override
  void dispose() {
    for (final FocusNode f in _fields.values) {
      f.dispose();
    }
    super.dispose();
  }

  Future<void> _readPhotos() async {
    if (_noPhotos != null) setState(() => _noPhotos = null);
    try {
      for (final StockPhoto photo
          in _desk.current?.photos ?? const <StockPhoto>[]) {
        await _desk.picture(photo.n);
      }
    } on PartnerException catch (e) {
      _noPhotos = e;
    }
    if (mounted) setState(() {});
  }

  FocusNode _field(StockLine line, OpenPlace place) =>
      _fields[(line.key, place)] ??= FocusNode();

  GlobalKey _row(StockLine line) => _rows[line.key] ??= GlobalKey();

  /// Every open place, as they stand in the list.
  List<(String, OpenPlace)> get _open => <(String, OpenPlace)>[
    for (final StockRow row in _desk.tally.rows)
      for (final OpenPlace place in row.open) (row.line.key, place),
  ];

  /// From one field to the next one that is still empty; from the last one the keyboard goes, the button is there.
  void _next(StockLine line, OpenPlace from) {
    final List<(String, OpenPlace)> all = <(String, OpenPlace)>[
      for (final StockRow row in _desk.tally.rows)
        for (final OpenPlace place in OpenPlace.values) (row.line.key, place),
    ];
    final int at = all.indexOf((line.key, from));
    final List<(String, OpenPlace)> open = _open..remove((line.key, from));
    if (open.isEmpty) return FocusManager.instance.primaryFocus?.unfocus();
    _fill(
      open.firstWhere(
        ((String, OpenPlace) p) => all.indexOf(p) > at,
        orElse: () => open.first,
      ),
    );
  }

  void _fill((String, OpenPlace) place) {
    final FocusNode? field = _fields[place];
    if (field == null) return;
    field.requestFocus();
    _show(place.$1);
  }

  void _show(String key) {
    final BuildContext? row = _rows[key]?.currentContext;
    if (row == null) return;
    final bool calm = MediaQuery.disableAnimationsOf(context);
    unawaited(
      Scrollable.ensureVisible(
        row,
        alignment: 0.3,
        duration: calm ? Duration.zero : const Duration(milliseconds: 250),
      ),
    );
  }

  Future<void> _press() async {
    final StockTally tally = _desk.tally;
    if (tally.rows.isEmpty) return _leave();
    if (tally.open > 0) return _fill(_open.first);
    FocusManager.instance.primaryFocus?.unfocus();
    await _desk.apply();
    if (!mounted) return;
    // After a refusal: the line it is about, once
    final String? first = _desk.takeFirst();
    if (first == null) return;
    WidgetsBinding.instance.addPostFrameCallback((Duration _) {
      if (mounted) _show(first);
    });
  }

  /// Every line is left out: there is nothing more to ask about.
  Future<void> _leave() async {
    setState(() => _leaving = true);
    await widget.onDiscard(asked: true);
    if (mounted) setState(() => _leaving = false);
  }

  /// At the line something is asked about first.
  void _photo() {
    final StockImport current = _desk.current!;
    StockLine? asked;
    for (final StockRow row in _desk.tally.rows) {
      if (row.asks) {
        asked = row.line;
        break;
      }
    }
    unawaited(
      openPhotoViewer(
        context,
        desk: _desk,
        line: asked,
        n: asked?.photo ?? current.photos.firstOrNull?.n ?? 1,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final PartnerServices services = PartnerScope.of(context);
    final (:DateTime now, :String timezone) = storeClock(services);
    final StockImport current = _desk.current!;
    final StockTally tally = _desk.tally;
    final String? where = branchLine(tr, services.data, current.branchId);
    final String? paper = paperLine(tr, tally, current.paper.total);
    final List<String> notes = <String>[
      if (current.sameAs case final SameReceipt same)
        '${sameAsText(tr, same, now: now, timezone: timezone)} '
            '${tr.t('stock.sameTwice')}',
      if (current.linesCut > 0)
        tr.t('stock.linesCut', <String, Object?>{'n': current.linesCut}),
      if (tally.rows.length > current.linesMax)
        tr.t('stock.tooManyLines', <String, Object?>{'n': current.linesMax}),
    ];
    return StepFrame(
      problems: <String>[
        if (_desk.trouble case final StockTrouble t)
          ...troubleTexts(
            tr,
            t,
            current: current,
            now: now,
            timezone: timezone,
          ),
      ],
      actions: <Widget>[
        _MainButton(
          label: mainWords(tr, tally),
          isWaiting: tally.open > 0,
          isBusy: _desk.sending || _leaving,
          onPressed: () => unawaited(_press()),
        ),
      ],
      children: <Widget>[
        StepHeading(
          title: tr.t('stock.found', <String, Object?>{
            'n': current.lines.length,
          }),
          text: <String>[
            subtitle(tr, tally),
            if (where != null) '$where.',
          ].join(' '),
          beside: OutlinedButton(
            key: const Key('check-photo'),
            onPressed: _photo,
            style: OutlinedButton.styleFrom(
              minimumSize: const Size(64, 48),
              backgroundColor: c.surface,
              foregroundColor: c.fg,
              side: BorderSide(color: c.line),
              textStyle: RzType.body.copyWith(fontWeight: FontWeight.w700),
            ),
            child: Text(tr.t('stock.photo')),
          ),
        ),
        const SizedBox(height: 14),
        // What was sent is what stands here: nothing in it is changed on the way
        AbsorbPointer(
          absorbing: _desk.sending,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              if (_noPhotos case final PartnerException e) ...<Widget>[
                Notice(
                  tone: NoticeTone.warning,
                  text:
                      '${tr.t('stock.photo.photosFailed')}. '
                      '${errorText(tr, e)} ${tr.t('stock.photo.photosRetry')}',
                  actionKey: const Key('photos-retry'),
                  actionLabel: tr.t('common.retry'),
                  onAction: () => unawaited(_readPhotos()),
                ),
                const SizedBox(height: 12),
              ],
              for (final String note in notes) ...<Widget>[
                Notice(tone: NoticeTone.warning, text: note),
                const SizedBox(height: 12),
              ],
              if (tally.rows.isNotEmpty)
                StockList(
                  children: <Widget>[
                    for (final StockRow row in tally.rows)
                      LineRow(
                        key: _row(row.line),
                        row: row,
                        errors: _desk.byLine[row.line.key],
                        field: (OpenPlace p) => _field(row.line, p),
                        onEdit: (LineEdit e) => _desk.edit(row.line, e),
                        onNext: (OpenPlace p) => _next(row.line, p),
                        onOpen: () => unawaited(
                          openLineSheet(context, desk: _desk, line: row.line),
                        ),
                      ),
                  ],
                ),
              if (Decimals.isMore(tally.total)) ...<Widget>[
                const SizedBox(height: 14),
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 4),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: <Widget>[
                      TwoSides(
                        left: Text(
                          tr.t('stock.total'),
                          style: RzType.headline.copyWith(color: c.fg),
                        ),
                        right: Text(
                          sumText(tr, tally.total),
                          key: const Key('check-total'),
                          style: RzType.headline.copyWith(color: c.fg),
                        ),
                      ),
                      if (paper != null) ...<Widget>[
                        const SizedBox(height: 4),
                        Text(
                          paper,
                          style: RzType.body.copyWith(color: c.fgMuted),
                        ),
                      ],
                    ],
                  ),
                ),
              ],
              if (tally.skipped.isNotEmpty) ...<Widget>[
                const SizedBox(height: 20),
                Semantics(
                  header: true,
                  child: Text(
                    tr.t('stock.skipped'),
                    style: RzType.body.copyWith(
                      color: c.fg,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
                const SizedBox(height: 8),
                StockList(
                  children: <Widget>[
                    for (final StockRow row in tally.skipped)
                      _SkippedRow(
                        row: row,
                        onBack: () =>
                            _desk.edit(row.line, const LineEdit(skip: false)),
                      ),
                  ],
                ),
              ],
              const SizedBox(height: 16),
              Center(
                child: QuietButton(
                  key: const Key('check-discard'),
                  label: tr.t('stock.photo.discard'),
                  onPressed: () => unawaited(widget.onDiscard()),
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

/// Yellow while something is missing: a press leads there instead of into the stock.
class _MainButton extends StatelessWidget {
  const _MainButton({
    required this.label,
    required this.isWaiting,
    required this.isBusy,
    required this.onPressed,
  });

  final String label;
  final bool isWaiting;
  final bool isBusy;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final bool typing = MediaQuery.viewInsetsOf(context).bottom > 0;
    return FilledButton(
      key: const Key('check-main'),
      onPressed: isBusy ? null : onPressed,
      style: FilledButton.styleFrom(
        minimumSize: Size(48, typing ? 48 : 60),
        padding: EdgeInsets.symmetric(horizontal: 16, vertical: typing ? 4 : 8),
        textStyle: RzType.headline,
        backgroundColor: isWaiting
            ? Color.alphaBlend(c.warningSoft, c.surface)
            : null,
        foregroundColor: isWaiting ? c.warningSoftFg : null,
      ),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.center,
        children: <Widget>[
          if (isBusy) ...<Widget>[
            SizedBox.square(
              dimension: 22,
              child: CircularProgressIndicator(
                strokeWidth: 3,
                color: c.fgMuted,
              ),
            ),
            const SizedBox(width: 10),
          ],
          Flexible(child: Text(label, textAlign: TextAlign.center)),
        ],
      ),
    );
  }
}

class _SkippedRow extends StatelessWidget {
  const _SkippedRow({required this.row, required this.onBack});

  final StockRow row;
  final VoidCallback onBack;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final StockOut? out = row.line.leaveOut;
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 4, 4, 4),
      child: TwoSides(
        left: Padding(
          padding: const EdgeInsets.symmetric(vertical: 8),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Text(
                row.target.name,
                style: RzType.body.copyWith(color: c.fgMuted),
              ),
              if (out != null)
                Text(
                  outText(tr, out),
                  style: RzType.footnote.copyWith(color: c.fgMuted),
                ),
            ],
          ),
        ),
        right: Semantics(
          label: tr.t('stock.photo.bringBackName', <String, Object?>{
            'name': row.target.name,
          }),
          button: true,
          excludeSemantics: true,
          onTap: onBack,
          child: QuietButton(
            key: Key('line-back-${row.line.key}'),
            color: c.brandSoftFg,
            label: tr.t(out == null ? 'stock.photo.bringBack' : 'stock.takeIn'),
            onPressed: onBack,
          ),
        ),
      ),
    );
  }
}
