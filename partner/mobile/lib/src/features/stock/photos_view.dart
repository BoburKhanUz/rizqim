import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../orders/order_widgets.dart' show BusyButton;
import 'photos/paper_photos.dart';
import 'photos/photo_shrink.dart';
import 'photos/photo_source.dart';
import 'photos/photo_tray.dart';
import 'stock_widgets.dart';
import 'stock_words.dart';

/// Photo [n] of the open import once more. `false`: it cannot be opened.
Future<bool> sendAgain(StockDesk desk, int n, PickedPhoto picked) async {
  final PaperPhoto photo;
  try {
    photo = await picked.open();
  } on UnreadablePhoto {
    return false;
  }
  await desk.replacePhoto(n, photo.jpeg);
  return true;
}

/// Each photo on a row of its own while they are read. Nobody has to wait here.
class ReadingView extends StatelessWidget {
  const ReadingView({super.key, required this.desk, required this.onDiscard});

  final StockDesk desk;
  final VoidCallback onDiscard;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final PartnerException? e = desk.problem;
    return Retaking(
      desk: desk,
      builder: (BuildContext context, RetakingState retaking) => StepFrame(
        problems: <String>[
          if (e != null)
            e.failure == ApiFailure.network
                ? tr.t('stock.photo.readingLost')
                : photoErrorText(tr, e),
          ...retaking.problems,
        ],
        actions: <Widget>[
          BusyButton(
            key: const Key('reading-back'),
            label: tr.t('stock.back'),
            outlined: true,
            onPressed: () => Navigator.of(context).pop(),
          ),
        ],
        children: <Widget>[
          StepHeading(
            title: tr.t('stock.readingTitle'),
            text: <String>[
              tr.t('stock.readingText'),
              ?_where(context, desk),
            ].join(' '),
          ),
          const SizedBox(height: 16),
          for (final StockPhoto photo in desk.current!.photos)
            _PhotoRow(desk: desk, photo: photo, retaking: retaking),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: QuietButton(
              key: const Key('reading-cancel'),
              inset: 0,
              label: tr.t('stock.photo.cancel'),
              onPressed: onDiscard,
            ),
          ),
        ],
      ),
    );
  }
}

/// A photo gave nothing. What the others gave is kept: it is taken again, or the work goes on without it. Several: each
/// on a row of its own.
class FailedView extends StatelessWidget {
  const FailedView({super.key, required this.desk, required this.onDiscard});

  final StockDesk desk;
  final Future<void> Function() onDiscard;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final List<StockPhoto> photos = desk.current!.photos;
    final List<StockPhoto> failed = <StockPhoto>[
      for (final StockPhoto p in photos)
        if (p.isFailed) p,
    ];
    final List<StockPhoto> done = <StockPhoto>[
      for (final StockPhoto p in photos)
        if (p.status == StockPhotoStatus.done) p,
    ];
    final List<int> numbers = <int>[for (final StockPhoto p in failed) p.n];
    final bool several = failed.length > 1;
    final bool again = failed.every((StockPhoto p) => p.unavailable);
    final int found = done.fold(0, (int sum, StockPhoto p) => sum + p.lines);
    final int? only = done.length == 1 ? done.single.n : null;
    final String title = several
        ? tr.t('stock.photo.failedTitleMany', <String, Object?>{
            'first': <String>[
              for (final int n in numbers.take(numbers.length - 1))
                tr.t('stock.photo.photoNth', <String, Object?>{'n': n}),
            ].join(', '),
            'last': numbers.lastOrNull,
          })
        : tr.t('stock.photo.failedTitle', <String, Object?>{
            'n': numbers.firstOrNull,
          });
    final String text = <String>[
      if (again)
        tr.t('stock.photo.failedUnavailable')
      else if (!several)
        tr.t('stock.failedUnreadable'),
      if (found > 0 && only != null)
        tr.t('stock.failedKept', <String, Object?>{'photo': only, 'n': found})
      else if (found > 0)
        tr.t('stock.failedKeptRest', <String, Object?>{'n': found}),
      ?_where(context, desk),
    ].join(' ');
    return Retaking(
      desk: desk,
      builder: (BuildContext context, RetakingState retaking) => StepFrame(
        problems: retaking.problems,
        actions: <Widget>[
          if (again || !several)
            BusyButton(
              key: const Key('failed-again'),
              label: tr.t(
                again ? 'stock.photo.readAgain' : 'stock.photo.retake',
              ),
              icon: again ? Icons.refresh : Icons.photo_camera_outlined,
              busy: retaking.isBusy,
              onPressed: () => again
                  ? unawaited(desk.readAgain(numbers))
                  : unawaited(retaking.retake(numbers.first)),
            ),
          BusyButton(
            key: const Key('failed-other'),
            label: done.isEmpty
                ? tr.t('stock.photo.otherPhotos')
                : only != null
                ? tr.t('stock.photo.goOnWith', <String, Object?>{'n': only})
                : tr.t('stock.photo.goOnRest'),
            outlined: true,
            onPressed: retaking.isBusy
                ? null
                : () => unawaited(
                    done.isEmpty ? onDiscard() : desk.removePhotos(numbers),
                  ),
          ),
        ],
        children: <Widget>[
          StepHeading(title: title, text: text.isEmpty ? null : text),
          const SizedBox(height: 16),
          if (several)
            for (final StockPhoto photo in failed)
              _PhotoRow(
                desk: desk,
                photo: photo,
                retaking: retaking,
                together: again,
              )
          else if (failed.isNotEmpty)
            // Large, to see what is wrong with it
            ClipRRect(
              borderRadius: BorderRadius.circular(RzRadius.card),
              child: SizedBox(
                height: 320,
                child: PaperImage(
                  desk: desk,
                  n: failed.first.n,
                  builder: (BuildContext context, jpeg) => PaperThumb(
                    jpeg: jpeg,
                    width: MediaQuery.sizeOf(context).width,
                    label: tr.t('stock.photoAlt', <String, Object?>{
                      'n': failed.first.n,
                    }),
                  ),
                ),
              ),
            ),
          if (!again) ...<Widget>[
            const SizedBox(height: 12),
            Text(
              tr.t('stock.photo.failedHint'),
              style: RzType.body.copyWith(color: c.fgMuted),
            ),
          ],
        ],
      ),
    );
  }
}

String? _where(BuildContext context, StockDesk desk) {
  final String? where = branchLine(
    context.tr,
    PartnerScope.of(context).data,
    desk.branchId,
  );
  return where == null ? null : '$where.';
}

/// Takes photos of the open import again, for the two steps that offer it.
class Retaking extends StatefulWidget {
  const Retaking({super.key, required this.desk, required this.builder});

  final StockDesk desk;
  final Widget Function(BuildContext context, RetakingState retaking) builder;

  @override
  State<Retaking> createState() => RetakingState();
}

class RetakingState extends State<Retaking> {
  bool _preparing = false;
  PickTrouble? _trouble;

  bool get isBusy => _preparing || widget.desk.busy;

  PaperPhotos get _photos => PartnerScope.of(context).photos;

  List<String> get problems {
    final AppL10n tr = context.tr;
    return <String>[
      if (_photos.noCamera) tr.t('stock.noCamera'),
      if (_trouble case final PickTrouble trouble?)
        pickTroubleText(tr, trouble),
      if (widget.desk.photoTrouble case (
        n: int _,
        :final PartnerException error,
      ))
        photoErrorText(tr, error),
    ];
  }

  Future<void> retake(int n) async {
    final PaperPhotos photos = _photos;
    final StockDesk desk = widget.desk;
    final int? id = desk.current?.id;
    if (isBusy || id == null) return;
    setState(() => _trouble = null);
    final TrayState before = PaperPhotos.state(
      PartnerScope.of(context).data,
      desk.branchId,
      retake: (import: id, n: n),
    );
    final (photos: List<PickedPhoto> picked, :PickTrouble? trouble) =
        await photos.pick(camera: !photos.noCamera, max: 1, before: before);
    unawaited(photos.drop(before.id));
    for (final PickedPhoto extra in picked.skip(1)) {
      unawaited(extra.drop());
    }
    if (picked.isEmpty) {
      if (mounted) setState(() => _trouble = trouble);
      return;
    }
    if (!mounted || desk.current?.id != id) return picked.first.drop();
    setState(() => _preparing = true);
    final bool sent = await sendAgain(desk, n, picked.first);
    if (!mounted) return;
    setState(() {
      _preparing = false;
      _trouble = sent ? null : PickTrouble.unreadable;
    });
  }

  @override
  Widget build(BuildContext context) => widget.builder(context, this);
}

class _PhotoRow extends StatelessWidget {
  const _PhotoRow({
    required this.desk,
    required this.photo,
    required this.retaking,
    this.together = false,
  });

  final StockDesk desk;
  final StockPhoto photo;
  final RetakingState retaking;

  /// One button under them all reads them again.
  final bool together;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final String name = tr.t('stock.photo.photoN', <String, Object?>{
      'n': photo.n,
    });
    final (String text, Color color) = switch (photo.status) {
      StockPhotoStatus.reading => (tr.t('stock.photo.photoReading'), c.fgMuted),
      StockPhotoStatus.done => (
        tr.t('stock.photoDone', <String, Object?>{'n': photo.lines}),
        c.successSoftFg,
      ),
      StockPhotoStatus.failed => (
        tr.t(
          photo.unavailable
              ? 'stock.photo.failedUnavailable'
              : 'stock.failedUnreadable',
        ),
        c.dangerSoftFg,
      ),
    };
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: StockCard(
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: Row(
            children: <Widget>[
              ClipRRect(
                borderRadius: BorderRadius.circular(RzRadius.control),
                child: SizedBox(
                  width: 48,
                  height: 64,
                  child: PaperImage(
                    desk: desk,
                    n: photo.n,
                    builder: (BuildContext context, jpeg) =>
                        PaperThumb(jpeg: jpeg, width: 48),
                  ),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Text(
                      name,
                      style: RzType.body.copyWith(
                        color: c.fg,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    Text(text, style: RzType.footnote.copyWith(color: color)),
                    if (photo.isFailed && !together)
                      QuietButton(
                        key: Key('photo-again-${photo.n}'),
                        inset: 0,
                        color: c.brandSoftFg,
                        label: tr.t(
                          photo.unavailable
                              ? 'stock.photo.readAgain'
                              : 'stock.photo.retake',
                        ),
                        onPressed: retaking.isBusy
                            ? null
                            : () => unawaited(
                                photo.unavailable
                                    ? desk.readAgain(<int>[photo.n])
                                    : retaking.retake(photo.n),
                              ),
                      ),
                  ],
                ),
              ),
              if (photo.status == StockPhotoStatus.reading)
                const Padding(
                  padding: EdgeInsets.only(left: 12),
                  child: SizedBox.square(
                    dimension: 22,
                    child: CircularProgressIndicator(strokeWidth: 3),
                  ),
                )
              else if (photo.status == StockPhotoStatus.done)
                Padding(
                  padding: const EdgeInsets.only(left: 12),
                  child: Icon(Icons.check_circle_outline, color: c.success),
                ),
            ],
          ),
        ),
      ),
    );
  }
}
