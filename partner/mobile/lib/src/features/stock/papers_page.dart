import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../hours/hours_words.dart' show tellUnderScreen;
import '../orders/order_widgets.dart' show BusyButton, askSure;
import 'import_page.dart';
import 'photos/paper_photos.dart';
import 'photos/photo_shrink.dart';
import 'photos/photo_source.dart';
import 'photos/photo_tray.dart';
import 'routes.dart';
import 'stock_widgets.dart';
import 'stock_words.dart';

class PapersArgs {
  const PapersArgs(this.paper, {this.picked = const <PickedPhoto>[]});

  /// Its place in the tray; with photos already when the work goes on.
  final TrayState paper;
  final List<PickedPhoto> picked;
}

/// Photos that are ready are not thrown away by one wrong press.
Future<bool> askDiscard(BuildContext context) {
  final AppL10n tr = context.tr;
  return askSure(
    context,
    title: tr.t('stock.photo.discardTitle'),
    yes: tr.t('stock.photo.discardYes'),
    no: tr.t('stock.photo.discardNo'),
    danger: true,
  );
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
    for (final PaperPhoto page in _paper.pages) _Place(page),
  ];
  late PaperAttempt _last = PaperAttempt(<Uint8List>[
    for (final PaperPhoto page in _paper.pages) page.jpeg,
  ], key: _paper.key);
  PartnerServices? _services;
  late StockDesk _desk;
  ({int user, int store})? _owner;
  List<String> _problems = const <String>[];
  bool _sending = false;

  /// Photos are being made ready, also one that was removed meanwhile.
  bool _opening = false;

  /// The server has the photos, or the page is left: nothing of them is kept any more.
  bool _over = false;

  PartnerData get _data => _services!.data;
  TrayState get _paper => widget.args.paper;
  int get _branch => _paper.branch;
  bool get _preparing => _places.any((_Place p) => p.photo == null);
  List<Uint8List> get _jpegs => <Uint8List>[
    for (final _Place p in _places) ?p.photo?.jpeg,
  ];

  /// Other photos than those of the last try are another try.
  PaperAttempt get _attempt {
    final List<Uint8List> now = _jpegs;
    return listEquals(now, _last.photos) ? _last : _last = PaperAttempt(now);
  }

  TrayState _state({bool waits = false}) => PaperPhotos.state(
    _data,
    _branch,
    id: _paper.id,
    pages: <PaperPhoto>[for (final _Place p in _places) ?p.photo],
    key: _attempt.key,
    waits: waits,
  );

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_services != null) return;
    _services = PartnerScope.of(context);
    _desk = _data.stockPhotos.desk(_branch);
    _owner = _data.stockPhotos.owner;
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
    unawaited(_services!.photos.drop(_paper.id));
  }

  Future<void> _keep() async {
    // Nothing is kept for somebody who signed out meanwhile
    if (_over || _data.stockPhotos.owner != _owner) return;
    await _services!.photos.tray.keep(_state());
  }

  Future<void> _add() async {
    final PaperPhotos photos = _services!.photos;
    final (
      photos: List<PickedPhoto> picked,
      :PickTrouble? trouble,
    ) = await photos.pick(
      camera: !photos.noCamera,
      max: StockDesk.photosMax - _places.length,
      before: _state(),
    );
    if (mounted) return _take(picked, trouble: trouble);
    for (final PickedPhoto photo in picked) {
      unawaited(photo.drop());
    }
    unawaited(photos.drop(_paper.id));
  }

  Future<void> _take(List<PickedPhoto> picked, {PickTrouble? trouble}) async {
    final int room = StockDesk.photosMax - _places.length;
    final List<(_Place, PickedPhoto)> mine = <(_Place, PickedPhoto)>[
      for (final PickedPhoto photo in picked.take(room)) (_Place(), photo),
    ];
    for (final PickedPhoto photo in picked.skip(room)) {
      unawaited(photo.drop());
    }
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
    StockImport? open;
    try {
      open = await _desk.start(_attempt, anyway: anyway, onSend: _keep);
    } on PartnerException catch (e) {
      final String problem = photoErrorText(tr, e);
      if (!mounted) return _left(messenger, tr, problem);
      return setState(() {
        _sending = false;
        _problems = <String>[problem];
      });
    }
    if (!mounted) {
      return open == null
          ? _finish()
          : _left(messenger, tr, tr.t('stock.photo.otherTitle'));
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

  /// The page was left and the photos did not go through: they wait in the section, and somebody who is in another one is
  /// told.
  void _left(ScaffoldMessengerState messenger, AppL10n tr, String problem) {
    if (_data.stockPhotos.owner != _owner) return _finish();
    final TrayState paper = _state(waits: true);
    unawaited(_services!.photos.wait(paper));
    final bool here =
        _services!.tab.value == stockRoute &&
        (_data.session.branchId ?? _branch) == _branch;
    if (!here && messenger.mounted) {
      tellUnderScreen(messenger, '${unsentText(tr, paper)} $problem');
    }
  }

  Future<void> _askLeave() async {
    if (await askDiscard(context) && mounted) Navigator.of(context).pop();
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
