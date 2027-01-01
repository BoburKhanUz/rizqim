import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/notice.dart';
import '../../shell/session_builder.dart';
import '../orders/order_widgets.dart' show BusyButton, LoadingPanel;
import 'import_page.dart';
import 'papers_page.dart';
import 'photos/paper_photos.dart';
import 'photos/photo_source.dart';
import 'photos/photo_tray.dart';
import 'receipts_list.dart';
import 'routes.dart';
import 'stock_widgets.dart';
import 'stock_words.dart';

/// "Ombor": goods into the stock of one branch from photos of their paper, and the latest receipts. A section of the
/// shell, while the store has the feature and the person `stock.manage`.
class StockPage extends StatefulWidget {
  const StockPage({super.key});

  @override
  State<StockPage> createState() => _StockPageState();
}

class _StockPageState extends State<StockPage> {
  PartnerServices? _services;

  /// Waits until nothing stands above the section: an open order or a half-typed text is not closed for it.
  (TrayState, List<PickedPhoto>)? _found;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _services = PartnerScope.of(context);
    if ((ModalRoute.of(context)?.isCurrent ?? true) && _found != null) {
      WidgetsBinding.instance.addPostFrameCallback((Duration _) {
        if (mounted) _goOn();
      });
    }
  }

  @override
  void dispose() {
    _drop();
    super.dispose();
  }

  void _drop() {
    final (TrayState, List<PickedPhoto>)? found = _found;
    if (found == null) return;
    _found = null;
    for (final PickedPhoto photo in found.$2) {
      unawaited(photo.drop());
    }
    unawaited(_services!.photos.drop(found.$1.id));
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((Duration _) {
      if (mounted) unawaited(_recover());
    });
  }

  /// Android closed the app while its camera was open: the photo is there, and the work goes on where it was.
  Future<void> _recover() async {
    final PartnerServices services = _services!;
    final PartnerData data = services.data;
    final ({int user, int store})? owner = data.stockPhotos.owner;
    if (owner == null) return;
    _found = await services.photos.recover(owner: owner, now: data.clock.now());
    mounted ? _goOn() : _drop();
  }

  void _goOn() {
    final (TrayState, List<PickedPhoto>)? found = _found;
    if (found == null || !(ModalRoute.of(context)?.isCurrent ?? true)) return;
    final PartnerServices services = _services!;
    final PartnerData data = services.data;
    final (TrayState was, List<PickedPhoto> lost) = found;
    final List<PartnerBranch> branches =
        data.session.bootstrap?.branches ?? const <PartnerBranch>[];
    if (!branches.any((PartnerBranch b) => b.id == was.branch)) return _drop();
    _found = null;
    if (branches.length > 1) data.session.selectBranch(was.branch);
    services.tab.value = stockRoute;
    final ({int import, int n})? retake = was.retake;
    if (retake != null) {
      unawaited(services.photos.drop(was.id));
      unawaited(
        Navigator.of(context).pushNamed<Object?>(
          importRoute,
          arguments: ImportArgs(
            was.branch,
            retaken: (import: retake.import, n: retake.n, photo: lost.first),
          ),
        ),
      );
      return;
    }
    unawaited(
      Navigator.of(context).pushNamed<Object?>(
        papersRoute,
        arguments: PapersArgs(was, picked: lost),
      ),
    );
  }

  @override
  Widget build(BuildContext context) => SessionBuilder(
    builder: (BuildContext context, SessionRepository session) {
      final Bootstrap? me = session.bootstrap;
      if (me == null) return const LoadingPanel();
      final int? branch =
          session.branchId ??
          (me.branches.length == 1 ? me.branches.single.id : null);
      if (branch != null) {
        return _Branch(key: ValueKey<int>(branch), id: branch);
      }
      return ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
        children: <Widget>[
          Text(
            context.tr.t('stock.which'),
            style: RzType.body.copyWith(color: context.rz.fgMuted),
          ),
          for (final PartnerBranch b in me.branches)
            ListTile(
              key: Key('stock-branch-${b.id}'),
              contentPadding: EdgeInsets.zero,
              minTileHeight: 56,
              title: Text(b.name, style: RzType.headline),
              trailing: const Icon(Icons.chevron_right),
              onTap: () => session.selectBranch(b.id),
            ),
        ],
      );
    },
  );
}

class _Branch extends StatefulWidget {
  const _Branch({super.key, required this.id});

  final int id;

  @override
  State<_Branch> createState() => _BranchState();
}

class _BranchState extends State<_Branch> {
  final GlobalKey<ReceiptsListState> _receipts = GlobalKey<ReceiptsListState>();
  PartnerServices? _services;
  late StockDesk _desk;
  StreamSubscription<void>? _changes;

  /// Given back when nobody sees this section: photos are asked about only while somebody looks.
  void Function()? _release;
  int _stock = 0;
  PickTrouble? _trouble;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_services == null) {
      _services = PartnerScope.of(context);
      _desk = _services!.data.stockPhotos.desk(widget.id);
      _stock = _desk.stockVersion;
      _changes = _desk.changes.listen((void _) => _changed());
    }
    final bool seen = Visibility.of(context);
    if (seen && _release == null) {
      _release = _desk.watch();
      unawaited(_desk.look());
      unawaited(_receipts.currentState?.reload());
    } else if (!seen && _release != null) {
      _leave();
    }
  }

  void _leave() {
    _release?.call();
    _release = null;
    _desk.told();
  }

  @override
  void dispose() {
    unawaited(_changes?.cancel());
    _leave();
    super.dispose();
  }

  void _changed() {
    if (!mounted) return;
    if (_stock != _desk.stockVersion) {
      _stock = _desk.stockVersion;
      unawaited(_receipts.currentState?.reload());
    }
    setState(() {});
  }

  Future<void> _refresh() async {
    await Future.wait(<Future<void>>[
      _services!.data.refresh(),
      _desk.look(),
      ?_receipts.currentState?.reload(),
    ]);
  }

  Future<void> _add({required bool camera}) async {
    final PaperPhotos photos = _services!.photos;
    final NavigatorState navigator = Navigator.of(context);
    final TrayState paper = PaperPhotos.state(_services!.data, widget.id);
    _desk.told();
    final (
      photos: List<PickedPhoto> picked,
      :PickTrouble? trouble,
    ) = await photos.pick(
      camera: camera,
      max: StockDesk.photosMax,
      before: paper,
    );
    if (picked.isEmpty || !mounted) {
      for (final PickedPhoto photo in picked) {
        unawaited(photo.drop());
      }
      unawaited(photos.drop(paper.id));
      if (mounted) setState(() => _trouble = trouble);
      return;
    }
    _trouble = null;
    await navigator.pushNamed<Object?>(
      papersRoute,
      arguments: PapersArgs(paper, picked: picked),
    );
  }

  void _reopen(TrayState paper) {
    _services!.photos.take(paper.id);
    unawaited(
      Navigator.of(context)
          .pushNamed<Object?>(papersRoute, arguments: PapersArgs(paper)),
    );
  }

  Future<void> _discard(TrayState paper) async {
    final PaperPhotos photos = _services!.photos;
    if (await askDiscard(context)) await photos.drop(paper.id);
  }

  Widget _unsent(BuildContext context) =>
      ValueListenableBuilder<List<TrayState>>(
        valueListenable: _services!.photos.waiting,
        builder: (BuildContext context, List<TrayState> papers, Widget? _) {
          final AppL10n tr = context.tr;
          return Column(
            children: <Widget>[
              for (final TrayState paper in papers)
                if (paper.branch == widget.id)
                  Padding(
                    key: ValueKey<String>(paper.id),
                    padding: const EdgeInsets.only(bottom: 12),
                    child: Notice(
                      tone: NoticeTone.warning,
                      text: unsentText(tr, paper),
                      otherKey: const Key('unsent-drop'),
                      otherLabel: tr.t('stock.photo.discardYes'),
                      onOther: () => unawaited(_discard(paper)),
                      actionKey: const Key('unsent-open'),
                      actionLabel: tr.t('stock.papers'),
                      onAction: () => _reopen(paper),
                    ),
                  ),
            ],
          );
        },
      );

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final StockResult? done = _desk.done;
    final String of = paperOf(
      tr,
      _desk.newsPaper,
      now: _services!.data.clock.now(),
    );
    final String paper = of.isEmpty ? '' : ' ($of)';
    return RefreshIndicator(
      onRefresh: _refresh,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 24),
        physics: const AlwaysScrollableScrollPhysics(),
        children: <Widget>[
          if (done != null) ...<Widget>[
            _Done(result: done),
            const SizedBox(height: 12),
          ],
          _unsent(context),
          if (_desk.news case final StockNews news?) ...<Widget>[
            Notice(
              key: const Key('stock-news'),
              tone: NoticeTone.warning,
              text:
                  '${tr.t('stock.appliedTitle')}$paper. '
                  '${tr.t(switch (news) {
                    StockNews.differs => 'stock.appliedOther',
                    StockNews.unread => 'stock.appliedText',
                  })}',
              actionKey: const Key('stock-news-close'),
              actionLabel: tr.t('common.close'),
              onAction: _desk.newsRead,
            ),
            const SizedBox(height: 12),
          ],
          if (_desk.current case final StockImport open?
              when !open.isClosed) ...<Widget>[
            _OpenLine(
              import: open,
              onTap: () => unawaited(
                Navigator.of(context).pushNamed<Object?>(
                  importRoute,
                  arguments: ImportArgs(widget.id),
                ),
              ),
            ),
            const SizedBox(height: 12),
          ],
          if (_trouble case final PickTrouble trouble?) ...<Widget>[
            Notice(
              key: const Key('stock-no-photo'),
              tone: NoticeTone.warning,
              text: pickTroubleText(tr, trouble),
            ),
            const SizedBox(height: 12),
          ] else if (_services!.photos.noCamera) ...<Widget>[
            Notice(
              key: const Key('stock-no-camera'),
              tone: NoticeTone.warning,
              text: tr.t('stock.noCamera'),
            ),
            const SizedBox(height: 12),
          ],
          BusyButton(
            key: const Key('stock-take'),
            label: tr.t('stock.take'),
            icon: Icons.photo_camera_outlined,
            onPressed: () => unawaited(_add(camera: true)),
          ),
          const SizedBox(height: 8),
          Center(
            child: QuietButton(
              key: const Key('stock-choose'),
              label: tr.t('stock.choose'),
              icon: Icons.image_outlined,
              color: context.rz.fg,
              onPressed: () => unawaited(_add(camera: false)),
            ),
          ),
          ReceiptsList(key: _receipts, branchId: widget.id),
        ],
      ),
    );
  }
}

/// "7 ta masalliq omborga kirdi", said once.
class _Done extends StatelessWidget {
  const _Done({required this.result});

  final StockResult result;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final TextStyle style = RzType.body.copyWith(color: c.successSoftFg);
    return Semantics(
      liveRegion: true,
      container: true,
      child: DecoratedBox(
        key: const Key('stock-done'),
        decoration: BoxDecoration(
          color: c.successSoft,
          borderRadius: BorderRadius.circular(RzRadius.card),
        ),
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Row(
            children: <Widget>[
              Icon(Icons.check_circle_outline, color: c.successSoftFg),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Text(
                      tr.t('stock.done', <String, Object?>{'n': result.lines}),
                      style: style.copyWith(fontWeight: FontWeight.w700),
                    ),
                    if (Decimals.isMore(result.total))
                      Text(
                        tr.t('stock.doneTotal', <String, Object?>{
                          'sum': sumText(tr, result.total),
                        }),
                        style: style,
                      ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Leads back to the photos that are being read or wait to be checked.
class _OpenLine extends StatelessWidget {
  const _OpenLine({required this.import, required this.onTap});

  final StockImport import;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final int lines = import.lines.length;
    final bool reading = import.status == StockImportStatus.reading;
    return Semantics(
      button: true,
      child: StockCard(
        key: const Key('stock-open'),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
          child: Row(
            children: <Widget>[
              if (reading)
                const SizedBox.square(
                  dimension: 22,
                  child: CircularProgressIndicator(strokeWidth: 3),
                )
              else
                Icon(Icons.photo_library_outlined, size: 22, color: c.brand),
              const SizedBox(width: 12),
              Expanded(
                child: Text(
                  reading
                      ? tr.t('stock.photo.lineReading')
                      : import.status == StockImportStatus.failed || lines == 0
                      ? tr.t('stock.photo.lineFailed')
                      : tr.t('stock.lineReady', <String, Object?>{'n': lines}),
                  style: RzType.body.copyWith(
                    color: c.fg,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
              Icon(Icons.chevron_right, color: c.fgMuted),
            ],
          ),
        ),
      ),
    );
  }
}
