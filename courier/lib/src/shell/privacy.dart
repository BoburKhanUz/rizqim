import 'dart:async';

import 'package:flutter/material.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../app_config.dart';
import '../l10n/l10n.dart';
import '../services.dart';

/// Opens the privacy policy in the browser, in Russian for a person who reads the app in Russian (the site has Uzbek and
/// Russian). When nothing opened it, the address is said: the person can type it.
Future<void> openPrivacy(BuildContext context) async {
  final Uri? page = AppConfig.privacyPage(
    russian: context.tr.language == AppLanguage.ru,
  );
  bool opened = false;
  if (page != null) {
    try {
      opened = await CourierScope.of(context).launcher.open(page);
    } on Object {
      // said below
    }
  }
  if (opened || !context.mounted) return;
  ScaffoldMessenger.of(context).showSnackBar(
    SnackBar(
      content: Text(
        context.tr.t('common.privacy.notOpened', <String, Object?>{
          'address': page == null
              ? 'rizqim.uz/maxfiylik'
              : '${page.host}${page.path}',
        }),
      ),
    ),
  );
}

/// Under the button that signs in: what the person agrees to, and the policy itself.
class PrivacyConsent extends StatelessWidget {
  const PrivacyConsent({super.key});

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        Text(
          tr.t('login.privacy'),
          textAlign: TextAlign.center,
          style: RzType.footnote.copyWith(color: context.rz.fgMuted),
        ),
        TextButton(
          key: const Key('login-privacy'),
          style: TextButton.styleFrom(minimumSize: const Size(64, 48)),
          onPressed: () => unawaited(openPrivacy(context)),
          child: Text(tr.t('common.privacy'), textAlign: TextAlign.center),
        ),
      ],
    );
  }
}
