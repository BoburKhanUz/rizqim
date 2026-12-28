import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'offer_page.dart';

/// The full-screen window of an offer. Pushed by `OfferWatch` with the delivery's uuid; has its own `Scaffold`.
const String offerRoute = '/alerts/offer';

/// Routes of the `alerts` feature (wave K1-A3). Names start with `/alerts`.
const List<CourierRoute> alertsRoutes = <CourierRoute>[
  CourierRoute(offerRoute, _offer),
];

Widget _offer(
  BuildContext context,
  CourierServices services,
  Object? arguments,
) => OfferPage(deliveryUuid: arguments! as String);
