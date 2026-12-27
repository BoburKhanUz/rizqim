import 'package:courier_data/courier_data.dart';
import 'package:flutter/material.dart';

import '../l10n/l10n.dart';
import '../services.dart';
import 'notice.dart';
import 'session_controller.dart';
import 'takeover.dart';
import 'update_page.dart';

/// What the whole app has to say above any screen of the shell: one thing that needs an answer (a required update,
/// the shift on another phone, a right that was taken away), and that there is no connection or no answer. Nothing when
/// all is well.
/// A pushed screen may put it under its title bar too.
class ShellNotices extends StatefulWidget {
  const ShellNotices({super.key});

  @override
  State<ShellNotices> createState() => _ShellNoticesState();
}

class _ShellNoticesState extends State<ShellNotices> {
  bool _busy = false;

  Future<void> _takeOver() async {
    setState(() => _busy = true);
    try {
      await takeOverShift(context);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final SessionController session = CourierScope.of(context).session;
    // The controller passes the store's changes on
    return ListenableBuilder(
      listenable: session,
      builder: (BuildContext context, Widget? _) {
        final CourierStore? store = session.store;
        if (store == null || session.phase != SessionPhase.active) {
          return const SizedBox.shrink();
        }
        final Widget? first = _first(context, session, store);
        final ApiFailure? why = store.unanswered;
        if (first == null && why == null) return const SizedBox.shrink();
        return Padding(
          padding: const EdgeInsets.fromLTRB(12, 8, 12, 0),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              ?first,
              if (first != null && why != null) const SizedBox(height: 8),
              if (why != null) _unanswered(context.tr, store, why),
            ],
          ),
        );
      },
    );
  }

  Widget? _first(
    BuildContext context,
    SessionController session,
    CourierStore store,
  ) {
    final AppL10n tr = context.tr;
    final UpdateInfo? update = session.update;
    if (update != null) {
      return Notice(
        key: const Key('notice-update'),
        tone: NoticeTone.danger,
        text: tr.t('common.update.later'),
        actionKey: const Key('notice-update-open'),
        actionLabel: tr.t('common.update.open'),
        onAction: () => openUpdate(context, update.url),
      );
    }
    if (store.shiftOnOtherDevice) {
      return Notice(
        key: const Key('notice-takeover'),
        tone: NoticeTone.warning,
        text: tr.t('common.takeover.text'),
        actionKey: const Key('notice-takeover-open'),
        actionLabel: tr.t('common.takeover.action'),
        onAction: _busy ? null : _takeOver,
      );
    }
    final CourierApiException? refused =
        store.refreshError?.failure == ApiFailure.refused
        ? store.refreshError
        : (store.senderHalt == SenderHalt.refused
              ? store.sender.haltError
              : null);
    if (refused == null) return null;
    return Notice(
      key: const Key('notice-refused'),
      tone: NoticeTone.danger,
      text: tr.reason(
        refused.reasonCode,
        fallback: refused.message.isEmpty
            ? tr.t('common.serverFailed')
            : refused.message,
      ),
    );
  }

  /// No connection, or a server that does not answer (5xx, 429): the courier looks for the fault in another place. The
  /// steps are kept either way.
  Widget _unanswered(AppL10n tr, CourierStore store, ApiFailure why) {
    final bool offline = why == ApiFailure.network;
    final String text = offline ? 'common.offline' : 'common.silent';
    final int waiting = store.pendingActions.length;
    return Notice(
      key: Key(offline ? 'notice-offline' : 'notice-silent'),
      tone: NoticeTone.warning,
      text: waiting == 0
          ? tr.t(text)
          : tr.t('$text.waiting', <String, Object?>{'count': waiting}),
    );
  }
}
