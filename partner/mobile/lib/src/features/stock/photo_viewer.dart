import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import 'stock_widgets.dart';

/// A whole photo over the whole screen: two fingers or a double tap make it larger, a finger moves it. [line] has a
/// frame on its photo.
Future<void> openPhotoViewer(
  BuildContext context, {
  required StockDesk desk,
  required int n,
  StockLine? line,
}) => Navigator.of(context).push<void>(
  MaterialPageRoute<void>(
    fullscreenDialog: true,
    builder: (BuildContext context) =>
        _PhotoViewer(desk: desk, start: n, line: line),
  ),
);

class _PhotoViewer extends StatefulWidget {
  const _PhotoViewer({
    required this.desk,
    required this.start,
    required this.line,
  });

  final StockDesk desk;
  final int start;
  final StockLine? line;

  @override
  State<_PhotoViewer> createState() => _PhotoViewerState();
}

class _PhotoViewerState extends State<_PhotoViewer> {
  static const double _max = 6;

  final TransformationController _view = TransformationController();
  late final StreamSubscription<void> _changes;
  late int _n = widget.start;
  Offset _tap = Offset.zero;
  bool _closed = false;

  @override
  void initState() {
    super.initState();
    _changes = widget.desk.changes.listen((void _) {
      // The photos went with their import
      if (!_closed && widget.desk.step != StockStep.check) _close();
    });
  }

  @override
  void dispose() {
    unawaited(_changes.cancel());
    _view.dispose();
    super.dispose();
  }

  void _close() {
    _closed = true;
    Navigator.of(context).pop();
  }

  void _zoom() {
    if (_view.value.getMaxScaleOnAxis() > 1.2) {
      _view.value = Matrix4.identity();
      return;
    }
    const double by = 2.5;
    _view.value = Matrix4.identity()
      ..translateByDouble(-_tap.dx * (by - 1), -_tap.dy * (by - 1), 0, 1)
      ..scaleByDouble(by, by, 1, 1);
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final List<StockPhoto> photos =
        widget.desk.current?.photos ?? const <StockPhoto>[];
    StockPhoto? photo;
    for (final StockPhoto p in photos) {
      if (p.n == _n) photo = p;
    }
    final PhotoBox? box = widget.line?.photo == _n ? widget.line?.box : null;
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light,
      child: Material(
        color: Colors.black,
        child: SafeArea(
          child: Stack(
            children: <Widget>[
              Column(
                children: <Widget>[
                  Expanded(
                    child: GestureDetector(
                      onDoubleTapDown: (TapDownDetails d) =>
                          _tap = d.localPosition,
                      onDoubleTap: _zoom,
                      child: InteractiveViewer(
                        key: const Key('photo-stage'),
                        transformationController: _view,
                        maxScale: _max,
                        minScale: 1,
                        child: SizedBox.expand(
                          child: Center(
                            child: AspectRatio(
                              aspectRatio:
                                  photo == null ||
                                      photo.width < 1 ||
                                      photo.height < 1
                                  ? 3 / 4
                                  : photo.width / photo.height,
                              child: PaperImage(
                                key: ValueKey<int>(_n),
                                desk: widget.desk,
                                n: _n,
                                builder: _photo(
                                  tr.t('stock.photoAlt', <String, Object?>{
                                    'n': _n,
                                  }),
                                  box,
                                ),
                              ),
                            ),
                          ),
                        ),
                      ),
                    ),
                  ),
                  if (photos.length > 1)
                    Padding(
                      padding: const EdgeInsets.all(12),
                      child: Wrap(
                        alignment: WrapAlignment.center,
                        spacing: 8,
                        runSpacing: 8,
                        children: <Widget>[
                          for (final StockPhoto p in photos)
                            Semantics(
                              selected: p.n == _n,
                              child: OutlinedButton(
                                key: Key('photo-${p.n}'),
                                onPressed: () => setState(() {
                                  _n = p.n;
                                  _view.value = Matrix4.identity();
                                }),
                                style: OutlinedButton.styleFrom(
                                  minimumSize: const Size(64, 48),
                                  shape: const StadiumBorder(),
                                  side: const BorderSide(color: Colors.white),
                                  backgroundColor: p.n == _n
                                      ? Colors.white
                                      : Colors.black,
                                  foregroundColor: p.n == _n
                                      ? Colors.black
                                      : Colors.white,
                                  textStyle: RzType.body.copyWith(
                                    fontWeight: FontWeight.w700,
                                  ),
                                ),
                                child: Text(
                                  tr.t('stock.photo.photoN', <String, Object?>{
                                    'n': p.n,
                                  }),
                                ),
                              ),
                            ),
                        ],
                      ),
                    ),
                ],
              ),
              Align(
                alignment: AlignmentDirectional.topEnd,
                child: Padding(
                  padding: const EdgeInsets.all(12),
                  child: IconButton(
                    key: const Key('photo-close'),
                    tooltip: tr.t('common.close'),
                    onPressed: _close,
                    style: IconButton.styleFrom(
                      backgroundColor: Colors.white,
                      foregroundColor: Colors.black,
                      minimumSize: const Size(48, 48),
                    ),
                    icon: const Icon(Icons.close),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget Function(BuildContext, Uint8List?) _photo(
    String label,
    PhotoBox? box,
  ) => (BuildContext context, Uint8List? jpeg) {
    if (jpeg == null) {
      return const Center(
        child: CircularProgressIndicator(color: Colors.white),
      );
    }
    final PhotoBox? frame = box == null ? null : frameOf(box);
    return LayoutBuilder(
      builder: (BuildContext context, BoxConstraints size) => Stack(
        children: <Widget>[
          Positioned.fill(
            // All of it is in the memory: it is read at six times its size
            child: Image.memory(jpeg, fit: BoxFit.fill, semanticLabel: label),
          ),
          if (frame != null)
            Positioned(
              left: frame.x * size.maxWidth,
              top: frame.y * size.maxHeight,
              width: frame.w * size.maxWidth,
              height: frame.h * size.maxHeight,
              child: ListenableBuilder(
                listenable: _view,
                builder: (BuildContext context, Widget? _) => DecoratedBox(
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(6),
                    border: Border.all(
                      color: context.rz.brand,
                      width: 3 / _view.value.getMaxScaleOnAxis(),
                    ),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  };
}
