import 'package:flutter/material.dart';

import '../l10n/l10n.dart';
import '../services.dart';
import 'message_page.dart';
import 'session_controller.dart' show UpdateInfo;

/// Opens the page of the new version. Only an `https` address is opened; says so when nothing did.
Future<void> openUpdate(BuildContext context, String? address) async {
  final Uri? link = Uri.tryParse(address ?? '');
  bool opened = false;
  if (link != null && link.scheme == 'https' && link.host.isNotEmpty) {
    try {
      opened = await CourierScope.of(context).launcher.open(link);
    } on Object {
      // said below
    }
  }
  if (opened || !context.mounted) return;
  ScaffoldMessenger.of(context).showSnackBar(
    SnackBar(content: Text(context.tr.t('common.update.notOpened'))),
  );
}

/// The update gate: the server no longer takes this build. Shown only when nothing is under way on this phone
/// (`SessionController.updateBlocks`).
class UpdatePage extends StatelessWidget {
  const UpdatePage({
    super.key,
    required this.update,
    required this.onRecheck,
    this.onSignOut,
  });

  final UpdateInfo update;
  final VoidCallback? onRecheck;
  final VoidCallback? onSignOut;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final String? version = update.version;
    return MessagePage(
      icon: Icons.system_update,
      title: tr.t('common.update.title'),
      text: version == null
          ? tr.t('common.update.text')
          : tr.t('common.update.textVersion', <String, Object?>{
              'version': version,
            }),
      primary: MessageAction(
        key: const Key('update-open'),
        label: tr.t('common.update.open'),
        onPressed: () => openUpdate(context, update.url),
      ),
      secondary: MessageAction(
        key: const Key('update-recheck'),
        label: tr.t('common.recheck'),
        onPressed: onRecheck,
      ),
      tertiary: onSignOut == null
          ? null
          : MessageAction(
              key: const Key('update-sign-out'),
              label: tr.t('common.signOut'),
              onPressed: onSignOut,
            ),
    );
  }
}
