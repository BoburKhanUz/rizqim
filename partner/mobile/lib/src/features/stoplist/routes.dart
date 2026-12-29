import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'stoplist_page.dart';

/// Routes of the `stoplist` feature. Names start with `/stoplist`. A section of the shell (`shellTabs`).
const List<PartnerRoute> stoplistRoutes = <PartnerRoute>[
  PartnerRoute('/stoplist', _stoplist),
];

Widget _stoplist(BuildContext context, PartnerServices services, Object? _) =>
    const StoplistPage();
