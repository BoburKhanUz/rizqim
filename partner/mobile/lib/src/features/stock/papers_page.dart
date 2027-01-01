import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../hours/hours_words.dart' show tellUnderScreen;
import '../orders/order_widgets.dart' show BusyButton, closeRoute;
import 'import_page.dart';
import 'photos/paper_photos.dart';
import 'photos/photo_shrink.dart';
import 'routes.dart';
import 'stock_widgets.dart';
import 'stock_words.dart';

/// "Qog'oz rasmlari": the one to four photos of a paper, before they are read. It may be left at any time: the paper
/// stays in the section.
class PapersPage extends StatefulWidget {
  const PapersPage({super.key, required this.paper});

  final Paper paper;

  @override
  State<PapersPage> createState() => _PapersPageState();
}

class _PapersPageState extends State<PapersPage> {
  PartnerServices? _services;
  late final PaperPhotos _photos;
  Route<Object?>? _route;

  Paper get _paper => widget.paper;
  int get _branch => _paper.branch;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _route = ModalRoute.of(context);
    if (_services != null) return;
    _services = PartnerScope.of(context);
    _photos = _services!.photos
      ..watch(_paper, open: true)
      ..addListener(_changed);
  }

  @override
  void dispose() {
    _photos.removeListener(_changed);
    // The section under it is told, and cannot be drawn just now
    scheduleMicrotask(() => _photos.watch(_paper, open: false));
    super.dispose();
  }

  void _changed() {
    if (!mounted) return;
    if (_photos.of(_branch) == _paper) return setState(() {});
    _photos.removeListener(_changed);
    _paper.arrived && (_route?.isCurrent ?? false)
        ? _goOn()
        : closeRoute(_route);
  }

  void _goOn() => unawaited(
    Navigator.of(context).pushReplacementNamed<Object?, Object?>(
      importRoute,
      arguments: ImportArgs(_branch),
    ),
  );

  Future<void> _send({bool anyway = false}) async {
    final AppL10n tr = context.tr;
    final ScaffoldMessengerState messenger = ScaffoldMessenger.of(context);
    await _photos.send(_paper, anyway: anyway);
    if (_photos.of(_branch) != _paper) return;
    if (mounted) {
      if (_paper.other case final StockImport open?) await _askOther(open);
      return;
    }
    // The section says it to whoever sees it
    final PartnerServices services = _services!;
    final SessionRepository session = services.data.session;
    final bool here =
        services.tab.value == stockRoute &&
        (session.branchId == _branch ||
            session.bootstrap?.branches.length == 1);
    if (!here && messenger.mounted) {
      tellUnderScreen(messenger, paperText(tr, _paper));
    }
  }

  /// Other photos wait to be checked, and these would throw them away.
  Future<void> _askOther(StockImport open) async {
    final bool? fresh = await _showOther();
    if (!mounted || fresh == null) return;
    if (fresh) return _send(anyway: true);
    // These stay in the section
    await _services!.data.stockPhotos.desk(_branch).openWith(open);
    if (mounted) _goOn();
  }

  /// `true`: these instead; `null`: neither.
  Future<bool?> _showOther() {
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
    final String? where = branchLine(tr, _services!.data, _branch);
    final bool gallery = _photos.noCamera;
    return Scaffold(
      appBar: AppBar(title: Text(tr.t('stock.papers'))),
      body: StepFrame(
        problems: <String>[
          if (gallery) tr.t('stock.noCamera'),
          ...paperProblems(tr, _paper),
        ],
        actions: <Widget>[
          if (_paper.sending)
            Semantics(
              liveRegion: true,
              child: Text(
                '${tr.t('stock.sending')} ${tr.t('stock.sendingOn')}',
                style: RzType.body.copyWith(color: c.fg),
              ),
            ),
          BusyButton(
            key: const Key('papers-read'),
            label: tr.t('stock.photo.read'),
            busy: _paper.sending,
            onPressed: _paper.isReady ? () => unawaited(_send()) : null,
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
            absorbing: _paper.sending,
            child: LayoutBuilder(
              builder: (BuildContext context, BoxConstraints box) {
                final double width = (box.maxWidth - 12) / 2;
                return Wrap(
                  spacing: 12,
                  runSpacing: 12,
                  children: <Widget>[
                    for (final (int i, PaperPlace place)
                        in _paper.places.indexed)
                      _Paper(
                        key: ObjectKey(place),
                        n: i + 1,
                        photo: place.photo,
                        width: width,
                        onRemove: () => _photos.remove(_paper, place),
                      ),
                    if (_paper.places.length < StockDesk.photosMax)
                      _AddTile(
                        width: width,
                        icon: gallery
                            ? Icons.image_outlined
                            : Icons.photo_camera_outlined,
                        onTap: _paper.opening
                            ? null
                            : () => unawaited(
                                _photos.add(_branch, camera: !gallery),
                              ),
                      ),
                  ],
                );
              },
            ),
          ),
        ],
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
