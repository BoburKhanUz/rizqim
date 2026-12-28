import 'package:flutter/material.dart';

import '../l10n/l10n.dart';
import '../services.dart';
import 'message_page.dart';

/// Opens the page of the new version. Only an `https` address is opened; says so when nothing did.
Future<void> openUpdate(BuildContext context, String? address) async {
  final Uri? link = Uri.tryParse(address ?? '');
  bool opened = false;
  if (link != null && link.scheme == 'https' && link.host.isNotEmpty) {
    try {
      opened = await PartnerScope.of(context).openLink(link);
    } on Object {
      // said below
    }
  }
  if (opened || !context.mounted) return;
  ScaffoldMessenger.of(context).showSnackBar(
    SnackBar(content: Text(context.tr.t('common.update.notOpened'))),
  );
}

/// This build is too old for the screen it covers. The alarm and the orders are never covered by it ([RouteGate]): only
/// the sign-in (426) and the screens around the orders are.
class UpdatePage extends StatelessWidget {
  const UpdatePage({
    super.key,
    required this.url,
    this.text = 'common.update.text',
    this.recheck,
    this.back,
    this.alarm,
    this.signOut,
  });

  final String? url;

  /// The key of what is said under the title.
  final String text;
  final VoidCallback? recheck;

  /// To the orders, which go on working.
  final VoidCallback? back;

  /// To the settings of the alarm, which goes on ringing.
  final VoidCallback? alarm;
  final VoidCallback? signOut;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    return MessagePage(
      icon: Icons.system_update,
      title: tr.t('common.update.title'),
      text: tr.t(text),
      extra: alarm == null
          ? null
          : TextButton.icon(
              key: const Key('update-alarm'),
              onPressed: alarm,
              style: TextButton.styleFrom(minimumSize: const Size(64, 48)),
              icon: const Icon(Icons.notifications_active_outlined),
              label: Text(tr.t('alertSettings.title')),
            ),
      primary: MessageAction(
        key: const Key('update-open'),
        label: tr.t('common.update.open'),
        onPressed: () => openUpdate(context, url),
      ),
      secondary: back != null
          ? MessageAction(
              key: const Key('update-back'),
              label: tr.t('common.update.back'),
              onPressed: back,
            )
          : MessageAction(
              key: const Key('update-recheck'),
              label: tr.t('common.recheck'),
              onPressed: recheck,
            ),
      tertiary: signOut == null
          ? null
          : MessageAction(
              key: const Key('update-sign-out'),
              label: tr.t('common.signOut'),
              onPressed: signOut,
            ),
    );
  }
}
