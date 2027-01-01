import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'import_page.dart';
import 'papers_page.dart';
import 'photos/paper_photos.dart';
import 'stock_page.dart';

const String stockRoute = '/stock';

/// Takes a [Paper].
const String papersRoute = '/stock/photos';

/// Takes an [ImportArgs].
const String importRoute = '/stock/import';

/// Routes of the `stock` feature ("Ombor"). Names start with `/stock`.
const List<PartnerRoute> stockRoutes = <PartnerRoute>[
  PartnerRoute(stockRoute, _tab),
  PartnerRoute(papersRoute, _papers),
  PartnerRoute(importRoute, _import),
];

Widget _tab(BuildContext context, PartnerServices services, Object? _) =>
    const StockPage();

Widget _papers(BuildContext context, PartnerServices services, Object? args) =>
    PapersPage(paper: args! as Paper);

Widget _import(BuildContext context, PartnerServices services, Object? args) =>
    ImportPage(args: args! as ImportArgs);
