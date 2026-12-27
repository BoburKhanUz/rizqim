import 'dart:async';

import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import '../order_detail/routes.dart';
import 'orders_page.dart';
import 'search_page.dart';

const String ordersRoute = '/orders';
const String ordersSearchRoute = '/orders/search';

/// Routes of the `orders` feature. `/orders` is a section of the shell (no `Scaffold` of its own); the search is a page
/// over it.
const List<PartnerRoute> ordersRoutes = <PartnerRoute>[
  PartnerRoute(ordersRoute, _orders),
  PartnerRoute(ordersSearchRoute, _search),
];

Widget _orders(BuildContext context, PartnerServices services, Object? _) =>
    OrdersPage(
      data: services.data,
      onOpen: (String uuid) => openOrder(context, uuid),
      onSearch: () => unawaited(
        Navigator.of(context).pushNamed<Object?>(ordersSearchRoute),
      ),
    );

Widget _search(BuildContext context, PartnerServices services, Object? _) =>
    SearchPage(
      data: services.data,
      onOpen: (String uuid) => openOrder(context, uuid),
    );
