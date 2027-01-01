import 'dart:async';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../orders/order_widgets.dart' show BusyButton, askSure;
import 'import_page.dart';
import 'photos/paper_photos.dart';
import 'photos/photo_shrink.dart';
import 'photos/photo_source.dart';
import 'routes.dart';
import 'stock_widgets.dart';
import 'stock_words.dart';

class PapersArgs {
  const PapersArgs(
    this.branchId, {
    this.pages = const <PaperPhoto>[],
    this.picked = const <PickedPhoto>[],
    this.sentKey,
  });

  final int branchId;

  /// Ready already: they came back after the app had been closed.
  final List<PaperPhoto> pages;
  final List<PickedPhoto> picked;

  /// They were on their way with this key then.
  final String? sentKey;
}

/// "Qog'oz rasmlari": the one to four photos of a paper, before they are read.
class PapersPage extends StatefulWidget {
  const PapersPage({super.key, required this.args});

  final PapersArgs args;

  @override
  State<PapersPage> createState() => _PapersPageState();
}

/// A place in the grid; without a photo it is being made ready.
class _Place {
  _Place([this.photo]);
  PaperPhoto? photo;
}

class _PapersPageState extends State<PapersPage> {
  late final List<_Place> _places = <_Place>[
    for (final PaperPhoto page in widget.args.pages) _Place(page),
  ];
  PartnerServices? _services;
  late StockDesk _desk;
  List<String> _problems = const <String>[];
  bool _sending = false;

  /// Photos are being made ready, also one that was removed meanwhile.
  bool _opening = false;

  /// The server has the photos, or the page is left: nothing of them is kept any more.
  bool _over = false;

  PartnerData get _data => _services!.data;
  int get _branch => widget.args.branchId;
  bool get _preparing => _places.any((_Place p) => p.photo == null);

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_services != null) return;
    _services = PartnerScope.of(context);
    _desk = _data.stockPhotos.desk(_branch);
    _desk.photosChanged();
    if (widget.args.sentKey case final String key) _desk.resume(key);
    if (widget.args.picked.isNotEmpty) unawaited(_take(widget.args.picked));
  }

  @override
  void dispose() {
    // On their way they are kept until the answer ([_left])
    if (!_sending) _finish();
    super.dispose();
  }

  void _finish() {
    if (_over) return;
    _over = true;
    unawaited(_services!.photos.tray.drop());
  }

  Future<void> _keep({String? key}) async {
    if (_over) return;
    await _services!.photos.tray.keep(
      PaperPhotos.state(
        _data,
        _branch,
        pages: <PaperPhoto>[for (final _Place p in _places) ?p.photo],
        key: key,
      ),
    );
  }

  Future<void> _add() async {
    final PaperPhotos photos = _services!.photos;
    final (
      photos: List<PickedPhoto> picked,
      :PickTrouble? trouble,
    ) = await photos.pick(
      camera: !photos.noCamera,
      max: StockDesk.photosMax - _places.length,
      before: PaperPhotos.state(
        _data,
        _branch,
        pages: <PaperPhoto>[for (final _Place p in _places) ?p.photo],
      ),
    );
    if (mounted) return _take(picked, trouble: trouble);
    for (final PickedPhoto photo in picked) {
      unawaited(photo.drop());
    }
    unawaited(photos.tray.drop());
  }

  Future<void> _take(List<PickedPhoto> picked, {PickTrouble? trouble}) async {
    final int room = StockDesk.photosMax - _places.length;
    final List<(_Place, PickedPhoto)> mine = <(_Place, PickedPhoto)>[
      for (final PickedPhoto photo in picked.take(room)) (_Place(), photo),
    ];
    for (final PickedPhoto photo in picked.skip(room)) {
      unawaited(photo.drop());
    }
    if (mine.isNotEmpty) _desk.photosChanged();
    setState(() {
      _opening = true;
      _places.addAll(mine.map(((_Place, PickedPhoto) m) => m.$1));
      _problems = <String>[
        if (trouble != null) pickTroubleText(context.tr, trouble),
        if (picked.length > room)
          context.tr.t('stock.photo.tooMany', <String, Object?>{
            'n': StockDesk.photosMax,
          }),
      ];
    });
    // One after another: a large photo takes all the memory a cheap phone has for it
    for (final (_Place place, PickedPhoto photo) in mine) {
      if (!mounted || !_places.contains(place)) {
        await photo.drop();
        continue;
      }
      PaperPhoto? ready;
      try {
        ready = await photo.open();
      } on UnreadablePhoto {
        // Said below
      }
      // Those after it are still to be dropped
      if (!mounted) continue;
      setState(() {
        place.photo = ready;
        if (ready != null) return;
        _places.remove(place);
        _problems = <String>[
          ..._problems,
          pickTroubleText(context.tr, PickTrouble.unreadable),
        ];
      });
      await _keep();
    }
    if (mounted) setState(() => _opening = false);
  }

  void _remove(_Place place) {
    _desk.photosChanged();
    setState(() {
      _places.remove(place);
      _problems = const <String>[];
    });
    unawaited(_keep());
  }

  Future<void> _start({bool anyway = false}) async {
    if (_sending || _preparing || _places.isEmpty) return;
    setState(() {
      _sending = true;
      _problems = const <String>[];
    });
    final AppL10n tr = context.tr;
    final ScaffoldMessengerState messenger = ScaffoldMessenger.of(context);
    final NavigatorState navigator = Navigator.of(context);
    final ({int user, int store})? owner = _data.stockPhotos.owner;
    String? sent;
    StockImport? open;
    try {
      open = await _desk.start(
        <Uint8List>[for (final _Place p in _places) p.photo!.jpeg],
        anyway: anyway,
        onSend: (String key) => _keep(key: sent = key),
      );
    } on PartnerException catch (e) {
      final String problem = photoErrorText(tr, e);
      if (!mounted) {
        if (_data.stockPhotos.owner != owner) return _finish();
        return _left(
          messenger,
          navigator,
          tr,
          problem,
          sent: e.leavesUnsure ? sent : null,
        );
      }
      return setState(() {
        _sending = false;
        _problems = <String>[problem];
      });
    }
    if (!mounted) {
      return open == null
          ? _finish()
          : _left(messenger, navigator, tr, tr.t('stock.photo.otherTitle'));
    }
    if (open == null) return _go();
    final bool? fresh = await _askOther();
    if (!mounted) return _finish();
    setState(() => _sending = false);
    if (fresh == null) return;
    if (fresh) return _start(anyway: true);
    await _desk.openWith(open);
    mounted ? _go() : _finish();
  }

  /// The page was left and the photos did not go through: said wherever the person is, with the way back to them.
  void _left(
    ScaffoldMessengerState messenger,
    NavigatorState navigator,
    AppL10n tr,
    String problem, {
    String? sent,
  }) {
    if (!messenger.mounted) return _finish();
    messenger.hideCurrentSnackBar();
    unawaited(
      messenger
          .showSnackBar(
            SnackBar(
              duration: const Duration(seconds: 12),
              persist: false,
              content: Text('${tr.t('stock.notSent')} $problem'),
              action: SnackBarAction(
                label: tr.t('stock.papers'),
                onPressed: () => unawaited(
                  navigator.pushNamed<Object?>(
                    papersRoute,
                    arguments: PapersArgs(
                      _branch,
                      pages: <PaperPhoto>[
                        for (final _Place p in _places) ?p.photo,
                      ],
                      sentKey: sent,
                    ),
                  ),
                ),
              ),
            ),
          )
          .closed
          .then((SnackBarClosedReason why) {
            if (why != SnackBarClosedReason.action) _finish();
          }),
    );
  }

  /// Photos that are ready are not thrown away by one wrong press.
  Future<void> _askLeave() async {
    final AppL10n tr = context.tr;
    final bool sure = await askSure(
      context,
      title: tr.t('stock.photo.discardTitle'),
      yes: tr.t('stock.photo.discardYes'),
      no: tr.t('stock.photo.discardNo'),
      danger: true,
    );
    if (sure && mounted) Navigator.of(context).pop();
  }

  void _go() {
    _finish();
    unawaited(
      Navigator.of(context).pushReplacementNamed<Object?, Object?>(
        importRoute,
        arguments: ImportArgs(_branch),
      ),
    );
  }

  /// Other photos wait to be checked, and these would throw them away; `null`: neither.
  Future<bool?> _askOther() {
    final AppL10n tr = context.tr;
    return showDialog<bool>(
      context: context,
      builder: (BuildContext context) => AlertDialog(
        title: Text(tr.t('stock.photo.otherTitle')),
        content: Text(tr.t('stock.otherText')),
        scrollable: true,
        actions: <Widget>[
          TextButton(
            key: const Key('other-new'),
            style: TextButton.styleFrom(minimumSize: const Size(64, 48)),
            onPressed: () => Navigator.of(context).pop(true),
            child: Text(tr.t('stock.photo.otherNew')),
          ),
          FilledButton(
            key: const Key('other-open'),
            style: FilledButton.styleFrom(minimumSize: const Size(64, 48)),
            onPressed: () => Navigator.of(context).pop(false),
            child: Text(tr.t('stock.photo.otherOpen')),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final String? where = branchLine(tr, _data, _branch);
    final bool gallery = _services!.photos.noCamera;
    return PopScope<Object?>(
      canPop: _places.isEmpty || _sending,
      onPopInvokedWithResult: (bool didPop, Object? _) {
        if (!didPop) unawaited(_askLeave());
      },
      child: Scaffold(
        appBar: AppBar(title: Text(tr.t('stock.papers'))),
        body: StepFrame(
          problems: <String>[if (gallery) tr.t('stock.noCamera'), ..._problems],
          actions: <Widget>[
            if (_sending)
              Semantics(
                liveRegion: true,
                child: Text(
                  tr.t('stock.sending'),
                  style: RzType.body.copyWith(color: c.fg),
                ),
              ),
            BusyButton(
              key: const Key('papers-read'),
              label: tr.t('stock.photo.read'),
              busy: _sending,
              onPressed: _preparing || _places.isEmpty
                  ? null
                  : () => unawaited(_start()),
            ),
          ],
          children: <Widget>[
            Text(
              <String>[
                tr.t('stock.papersText'),
                if (where != null) '$where.',
              ].join(' '),
              style: RzType.body.copyWith(color: c.fgMuted),
            ),
            const SizedBox(height: 14),
            AbsorbPointer(
              absorbing: _sending,
              child: LayoutBuilder(
                builder: (BuildContext context, BoxConstraints box) {
                  final double width = (box.maxWidth - 12) / 2;
                  return Wrap(
                    spacing: 12,
                    runSpacing: 12,
                    children: <Widget>[
                      for (final (int i, _Place place) in _places.indexed)
                        _Paper(
                          key: ObjectKey(place),
                          n: i + 1,
                          photo: place.photo,
                          width: width,
                          onRemove: () => _remove(place),
                        ),
                      if (_places.length < StockDesk.photosMax)
                        _AddTile(
                          width: width,
                          icon: gallery
                              ? Icons.image_outlined
                              : Icons.photo_camera_outlined,
                          onTap: _opening ? null : () => unawaited(_add()),
                        ),
                    ],
                  );
                },
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _Paper extends StatelessWidget {
  const _Paper({
    super.key,
    required this.n,
    required this.photo,
    required this.width,
    required this.onRemove,
  });

  final int n;
  final PaperPhoto? photo;
  final double width;
  final VoidCallback onRemove;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final Map<String, Object?> which = <String, Object?>{'n': n};
    return SizedBox(
      width: width,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          ClipRRect(
            borderRadius: BorderRadius.circular(RzRadius.card),
            child: SizedBox(
              height: width * 4 / 3,
              child: Stack(
                fit: StackFit.expand,
                children: <Widget>[
                  PaperThumb(
                    jpeg: photo?.jpeg,
                    width: width,
                    label: tr.t('stock.photoAlt', which),
                  ),
                  if (photo == null)
                    Center(
                      child: CircularProgressIndicator(
                        semanticsLabel: tr.t('stock.photo.preparing'),
                      ),
                    ),
                  Align(
                    alignment: AlignmentDirectional.topEnd,
                    child: IconButton(
                      key: Key('paper-remove-$n'),
                      tooltip: tr.t('stock.photo.removePhoto', which),
                      onPressed: onRemove,
                      icon: const DecoratedBox(
                        decoration: BoxDecoration(
                          color: Color(0xCC1F2937),
                          shape: BoxShape.circle,
                        ),
                        child: SizedBox.square(
                          dimension: 34,
                          child: Icon(
                            Icons.close,
                            size: 20,
                            color: Colors.white,
                          ),
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
          if (photo?.isSmall ?? false)
            Padding(
              padding: const EdgeInsets.only(top: 6),
              child: Text(
                tr.t('stock.photo.photoSmall'),
                style: RzType.footnote.copyWith(color: c.warningSoftFg),
              ),
            ),
        ],
      ),
    );
  }
}

class _AddTile extends StatelessWidget {
  const _AddTile({
    required this.width,
    required this.icon,
    required this.onTap,
  });

  final double width;
  final IconData icon;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final bool isOn = onTap != null;
    return Semantics(
      button: true,
      enabled: isOn,
      child: CustomPaint(
        foregroundPainter: _Dashes(c.fgSubtle),
        child: Material(
          type: MaterialType.transparency,
          child: InkWell(
            key: const Key('papers-add'),
            borderRadius: BorderRadius.circular(RzRadius.card),
            onTap: onTap,
            child: ConstrainedBox(
              constraints: BoxConstraints(
                minWidth: width,
                maxWidth: width,
                minHeight: width * 4 / 3,
              ),
              child: Padding(
                padding: const EdgeInsets.all(8),
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: <Widget>[
                    Icon(icon, size: 26, color: isOn ? c.brand : c.fgSubtle),
                    const SizedBox(height: 8),
                    Text(
                      context.tr.t('stock.photo.morePhoto'),
                      textAlign: TextAlign.center,
                      style: RzType.body.copyWith(
                        color: isOn ? c.fg : c.fgSubtle,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _Dashes extends CustomPainter {
  const _Dashes(this.color);

  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    final Paint line = Paint()
      ..color = color
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.5;
    final Path edge = Path()
      ..addRRect(
        RRect.fromRectAndRadius(
          (Offset.zero & size).deflate(1),
          const Radius.circular(RzRadius.card),
        ),
      );
    for (final metric in edge.computeMetrics()) {
      for (double at = 0; at < metric.length; at += 10) {
        canvas.drawPath(metric.extractPath(at, at + 6), line);
      }
    }
  }

  @override
  bool shouldRepaint(_Dashes old) => old.color != color;
}
