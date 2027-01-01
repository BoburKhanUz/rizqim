import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../l10n/l10n.dart';
import '../services.dart';
import 'error_text.dart';
import 'notice.dart';
import 'wait.dart';

/// Something read from the server once, when the screen opens: loading, a failure with "try again" (and the wait of a
/// 429), the content. Pulled down it is read again; a failure then keeps what is shown and says so above it.
class LoadView<T> extends StatefulWidget {
  const LoadView({super.key, required this.load, required this.builder});

  /// Throws [PartnerException].
  final Future<T> Function() load;
  final List<Widget> Function(
    BuildContext context,
    T value,
    LoadViewState<T> view,
  )
  builder;

  @override
  State<LoadView<T>> createState() => LoadViewState<T>();
}

class LoadViewState<T> extends State<LoadView<T>> {
  T? _value;
  PartnerException? _problem;
  DateTime? _until;
  bool _loading = true;

  /// An earlier request may be answered after a later one: of the failures only the last request's counts, of the
  /// values any that is newer than the one shown ([_applied]).
  int _asks = 0;
  int _applied = 0;

  @override
  void initState() {
    super.initState();
    unawaited(reload());
  }

  /// Shows [value], the answer of a change.
  void show(T value) {
    if (mounted) setState(() => _value = value);
  }

  Future<void> reload() async {
    final int ask = ++_asks;
    setState(() => _loading = true);
    try {
      final T value = await widget.load();
      if (!mounted || ask < _applied) return;
      setState(() {
        _applied = ask;
        _value = value;
        if (ask != _asks) return;
        _problem = null;
        _until = null;
      });
    } on PartnerException catch (e) {
      if (!mounted || ask != _asks) return;
      setState(() {
        _problem = e;
        _until = e.failure == ApiFailure.rateLimited
            ? PartnerScope.of(context).data.clock
                  .now()
                  .add(e.retryAfter ?? const Duration(minutes: 1))
            : null;
      });
    } finally {
      if (mounted && ask == _asks) setState(() => _loading = false);
    }
  }

  Duration? _left() {
    final Duration? left = _until?.difference(
      PartnerScope.of(context).data.clock.now(),
    );
    return left != null && left > Duration.zero ? left : null;
  }

  @override
  Widget build(BuildContext context) {
    final T? value = _value;
    final AppL10n tr = context.tr;
    if (value == null && _problem == null) {
      return Center(
        child: CircularProgressIndicator(
          semanticsLabel: tr.t('common.loading'),
        ),
      );
    }
    return RefreshIndicator(
      onRefresh: reload,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
        physics: const AlwaysScrollableScrollPhysics(),
        children: <Widget>[
          if (_problem case final PartnerException e) ...<Widget>[
            WaitBuilder(
              left: _left,
              builder: (BuildContext context, Duration? left) => Notice(
                key: const Key('load-problem'),
                tone: NoticeTone.warning,
                text: e.failure == ApiFailure.rateLimited
                    ? tr.t('common.tooMany')
                    : errorText(tr, e),
                actionKey: const Key('load-retry'),
                actionLabel: left == null
                    ? tr.t('common.retry')
                    : tr.t('common.wait', <String, Object?>{
                        'time': waitLabel(left),
                      }),
                onAction: _loading || left != null
                    ? null
                    : () => unawaited(reload()),
              ),
            ),
            const SizedBox(height: 12),
          ],
          if (value != null) ...widget.builder(context, value, this),
        ],
      ),
    );
  }
}

/// The heading of a part of a settings screen.
class SectionHeading extends StatelessWidget {
  const SectionHeading(this.text, {super.key});

  final String text;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: 20, bottom: 8),
    child: Semantics(
      header: true,
      child: Text(
        text,
        style: RzType.footnote.copyWith(color: context.rz.fgMuted),
      ),
    ),
  );
}
