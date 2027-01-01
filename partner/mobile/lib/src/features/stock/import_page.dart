import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/error_text.dart';
import '../../shell/session_builder.dart';
import '../hours/hours_words.dart' show tellUnderScreen;
import '../orders/order_widgets.dart'
    show BusyButton, LoadingPanel, ReadFailedPanel, askSure, closeRoute;
import 'check_view.dart';
import 'photos/paper_photos.dart';
import 'photos/photo_source.dart';
import 'photos_view.dart';
import 'stock_widgets.dart';
import 'stock_words.dart';

class ImportArgs {
  const ImportArgs(this.branchId, {this.retaken});

  final int branchId;

  /// A failed photo that was taken again when Android closed the app.
  final ({int import, int n, PickedPhoto photo})? retaken;
}

/// The photos of a paper on their way into the stock: being read, a photo that gave nothing, the lines to check. Which
/// of them is the server's to say ([StockDesk.step]), so another phone or a restart goes on where the work is. The
/// panel's `PhotoFlow.tsx`.
class ImportPage extends StatefulWidget {
  const ImportPage({super.key, required this.args});

  final ImportArgs args;

  @override
  State<ImportPage> createState() => _ImportPageState();
}

class _ImportPageState extends State<ImportPage> {
  StreamSubscription<void>? _changes;
  late final StockDesk _desk;
  late final void Function() _release;
  Route<Object?>? _route;
  bool _closing = false;
  late ({int import, int n, PickedPhoto photo})? _retaken = widget.args.retaken;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _route = ModalRoute.of(context);
    if (_changes != null) return;
    _desk = PartnerScope.of(context).data.stockPhotos
        .desk(widget.args.branchId);
    _release = _desk.watch(page: true);
    _changes = _desk.changes.listen((void _) {
      if (!mounted) return;
      setState(() {});
      unawaited(_sendRetaken());
    });
    unawaited(_desk.read());
  }

  /// Once the server has said whether the photo is still wanted.
  Future<void> _sendRetaken() async {
    final ({int import, int n, PickedPhoto photo})? retaken = _retaken;
    if (retaken == null || _desk.step == StockStep.loading) return;
    _retaken = null;
    final bool wanted =
        _desk.current?.id == retaken.import &&
        _desk.current!.photos.any(
          (StockPhoto p) => p.n == retaken.n && p.isFailed,
        );
    if (!wanted) return retaken.photo.drop();
    final bool opened = await sendAgain(_desk, retaken.n, retaken.photo);
    if (opened || !mounted) return;
    tellUnderScreen(
      ScaffoldMessenger.of(context),
      pickTroubleText(context.tr, PickTrouble.unreadable),
    );
  }

  @override
  void dispose() {
    unawaited(_retaken?.photo.drop());
    unawaited(_changes?.cancel());
    _release();
    super.dispose();
  }

  /// Nothing is left to do here: back to the section, where the result is said.
  Widget _leave() {
    if (!_closing) {
      _closing = true;
      WidgetsBinding.instance.addPostFrameCallback(
        (Duration _) => closeRoute(_route),
      );
    }
    return const LoadingPanel();
  }

  /// Throws the photos away once the person is sure; [asked]: they were.
  Future<void> _discard({bool asked = false}) async {
    final AppL10n tr = context.tr;
    if (!asked &&
        !await askSure(
          context,
          title: tr.t('stock.photo.discardTitle'),
          text: tr.t('stock.discardText'),
          yes: tr.t('stock.photo.discardYes'),
          no: tr.t('stock.photo.discardNo'),
          danger: true,
        )) {
      return;
    }
    if (!mounted) return;
    final ScaffoldMessengerState messenger = ScaffoldMessenger.of(context);
    try {
      await _desk.discard();
    } on PartnerException catch (e) {
      if (mounted) tellUnderScreen(messenger, errorText(tr, e));
    }
  }

  @override
  Widget build(BuildContext context) => SessionBuilder(
    builder: (BuildContext context, SessionRepository session) {
      final AppL10n tr = context.tr;
      final bool isOff = !PartnerScope.of(context).data.stockPhotos.on;
      final StockStep step = _desk.step;
      final bool checking = step == StockStep.check && !isOff;
      return Typing(
        context: context,
        child: Scaffold(
          appBar: AppBar(
            title: Text(tr.t(checking ? 'stock.checkTitle' : 'stock.papers')),
          ),
          body: isOff
              ? _message(Icons.lock_outline, tr.t('stock.offTitle'), null)
              : _step(context, step),
        ),
      );
    },
  );

  Widget _step(BuildContext context, StockStep step) {
    final AppL10n tr = context.tr;
    if (_desk.done != null) return _leave();
    return switch (step) {
      StockStep.loading =>
        _desk.problem == null
            ? const LoadingPanel()
            : ReadFailedPanel(
                problem: _desk.problem!,
                onRetry: () => unawaited(_desk.look()),
              ),
      StockStep.none => _leave(),
      StockStep.reading => ReadingView(
        desk: _desk,
        onDiscard: () => unawaited(_discard()),
      ),
      StockStep.failed => FailedView(
        desk: _desk,
        onDiscard: () => _discard(asked: true),
      ),
      StockStep.check when _desk.current!.lines.isEmpty => _message(
        Icons.search_off,
        tr.t('stock.noneTitle'),
        tr.t('stock.noneText'),
        action: tr.t('stock.photo.otherPhotos'),
        onAction: () => unawaited(_discard(asked: true)),
      ),
      StockStep.check => CheckView(desk: _desk, onDiscard: _discard),
      StockStep.closed =>
        // Whether it was our own press is being found out
        _desk.settling
            ? const LoadingPanel()
            : _message(
                Icons.inventory_2_outlined,
                tr.t('stock.appliedTitle'),
                tr.t(
                  _desk.differs ? 'stock.appliedOther' : 'stock.appliedText',
                ),
                action: tr.t('stock.back'),
                onAction: () => closeRoute(_route),
              ),
      StockStep.gone => _message(
        Icons.no_photography_outlined,
        tr.t('stock.photo.goneTitle'),
        tr.t('stock.photo.goneText'),
        action: tr.t('stock.photo.startOver'),
        onAction: () => closeRoute(_route),
      ),
    };
  }

  static Widget _message(
    IconData icon,
    String title,
    String? text, {
    String? action,
    VoidCallback? onAction,
  }) => StepFrame(
    actions: <Widget>[
      if (action != null)
        BusyButton(
          key: const Key('import-on'),
          label: action,
          onPressed: onAction,
        ),
    ],
    children: <Widget>[EmptyState(icon: icon, title: title, message: text)],
  );
}
