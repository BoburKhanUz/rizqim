import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import 'order_list.dart';
import 'order_widgets.dart';
import 'order_words.dart';

/// Finds an order by its number. The server compares from the number's start, with or without `ORD-`; among the open
/// orders the phone already has, any part of the number is found, also without an answer.
class SearchPage extends StatefulWidget {
  const SearchPage({super.key, required this.data, required this.onOpen});

  final PartnerData data;
  final void Function(String uuid) onOpen;

  @override
  State<SearchPage> createState() => _SearchPageState();
}

class _SearchPageState extends State<SearchPage> {
  final TextEditingController _text = TextEditingController();
  late final StreamSubscription<void> _sub;
  Timer? _pause;

  /// The number of the newest question: an answer to an older one is thrown away.
  int _asked = 0;
  String _query = '';
  bool _loading = false;
  bool _more = false;
  PartnerException? _problem;
  final List<PartnerOrder> _found = <PartnerOrder>[];
  String? _cursor;

  static const Duration _typingPause = Duration(milliseconds: 400);

  @override
  void initState() {
    super.initState();
    _sub = widget.data.orders.changes.listen((_) {
      if (mounted) setState(() {});
    });
  }

  @override
  void dispose() {
    _pause?.cancel();
    unawaited(_sub.cancel());
    _text.dispose();
    super.dispose();
  }

  void _typed(String _) {
    _pause?.cancel();
    _pause = Timer(_typingPause, () => unawaited(_search()));
    setState(() {});
  }

  Future<void> _search() async {
    _pause?.cancel();
    final String query = _text.text.trim();
    final int asked = ++_asked;
    setState(() {
      _query = query;
      _found.clear();
      _cursor = null;
      _problem = null;
      _more = false;
      _loading = query.isNotEmpty;
    });
    if (query.isEmpty) return;
    await _page(asked, null);
  }

  Future<void> _page(int asked, String? cursor) async {
    OrderPage? page;
    PartnerException? problem;
    try {
      page = await widget.data.orders.search(_query, cursor: cursor);
    } on PartnerException catch (e) {
      problem = e;
    }
    if (!mounted || asked != _asked) return;
    setState(() {
      _loading = false;
      _more = false;
      _problem = problem;
      if (page != null) {
        _found.addAll(page.orders);
        _cursor = page.nextCursor;
      }
    });
  }

  void _readMore() {
    if (_more || _loading) return;
    setState(() {
      _more = true;
      _problem = null;
    });
    unawaited(_page(_asked, _cursor));
  }

  static String _plain(String code) =>
      code.replaceAll(RegExp('[^A-Za-z0-9]'), '').toUpperCase();

  List<PartnerOrder> get _shown {
    final String wanted = _plain(_query);
    final OrdersRepository orders = widget.data.orders;
    final Map<String, PartnerOrder> rows = <String, PartnerOrder>{
      if (wanted.isNotEmpty)
        for (final PartnerOrder o in orders.active)
          if (_plain(o.shortCode).contains(wanted)) o.uuid: o,
    };
    for (final PartnerOrder o in _found) {
      rows.putIfAbsent(o.uuid, () => orders.find(o.uuid) ?? o);
    }
    return rows.values.toList();
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final PartnerException? problem = _problem;
    final List<PartnerOrder> shown = _shown;
    return Scaffold(
      appBar: AppBar(title: Text(tr.t('orders.search.title'))),
      body: SafeArea(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 8),
              child: TextField(
                key: const Key('orders-search-field'),
                controller: _text,
                autofocus: true,
                autocorrect: false,
                enableSuggestions: false,
                textCapitalization: TextCapitalization.characters,
                textInputAction: TextInputAction.search,
                maxLength: 20,
                decoration: InputDecoration(
                  labelText: tr.t('orders.search.field'),
                  counterText: '',
                  prefixIcon: const Icon(Icons.search),
                  suffixIcon: _text.text.isEmpty
                      ? null
                      : IconButton(
                          key: const Key('orders-search-clear'),
                          tooltip: tr.t('orders.search.clear'),
                          onPressed: () {
                            _text.clear();
                            unawaited(_search());
                          },
                          icon: const Icon(Icons.close),
                        ),
                ),
                onChanged: _typed,
                onSubmitted: (String _) => unawaited(_search()),
              ),
            ),
            if (problem != null && shown.isNotEmpty)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
                child: OrderNotice(
                  key: const Key('orders-search-problem'),
                  tone: NoticeTone.warning,
                  text: readErrorText(tr, problem),
                ),
              ),
            Expanded(child: _results(tr, shown)),
          ],
        ),
      ),
    );
  }

  Widget _results(AppL10n tr, List<PartnerOrder> shown) {
    if (_query.isEmpty) {
      return SingleChildScrollView(
        child: EmptyState(
          icon: Icons.search,
          title: tr.t('orders.search'),
          message: tr.t('orders.search.hint'),
        ),
      );
    }
    if (shown.isEmpty) {
      if (_loading) return const LoadingPanel();
      final PartnerException? problem = _problem;
      if (problem != null) {
        return ReadFailedPanel(
          problem: problem,
          onRetry: () => unawaited(_search()),
        );
      }
      return SingleChildScrollView(
        child: EmptyState(
          icon: Icons.search_off,
          title: tr.t('orders.search.none'),
          message: tr.t('orders.search.none.text'),
        ),
      );
    }
    return OrderList(
      orders: shown,
      data: widget.data,
      onOpen: widget.onOpen,
      onRefresh: _search,
      footer: PageFooter(
        hasMore: _cursor != null,
        loading: _more,
        problem: null,
        onMore: _readMore,
      ),
    );
  }
}
