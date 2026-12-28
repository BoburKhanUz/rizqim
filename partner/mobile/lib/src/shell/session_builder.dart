import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:partner_data/partner_data.dart';

import '../services.dart';

/// Rebuilds with every change of the session: the stage, the bootstrap, the branch, the last problem.
class SessionBuilder extends StatefulWidget {
  const SessionBuilder({super.key, required this.builder});

  final Widget Function(BuildContext context, SessionRepository session)
  builder;

  @override
  State<SessionBuilder> createState() => _SessionBuilderState();
}

class _SessionBuilderState extends State<SessionBuilder> {
  SessionRepository? _session;
  StreamSubscription<void>? _changes;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final SessionRepository session = PartnerScope.of(context).data.session;
    if (session == _session) return;
    unawaited(_changes?.cancel());
    _session = session;
    _changes = session.changes.listen((void _) {
      if (mounted) setState(() {});
    });
  }

  @override
  void dispose() {
    unawaited(_changes?.cancel());
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => widget.builder(context, _session!);
}
