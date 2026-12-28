// The courier app's lib/src/shell/language_choice.dart: step U moves both copies to rizqim_mobile.
import 'package:flutter/material.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../l10n/l10n.dart';
import '../services.dart';

/// The three languages; a press rewords the whole app at once.
class LanguageChoice extends StatelessWidget {
  const LanguageChoice({super.key});

  @override
  Widget build(BuildContext context) {
    final LanguageController controller = PartnerScope.of(context).language;
    return SegmentedButton<AppLanguage>(
      showSelectedIcon: false,
      style: SegmentedButton.styleFrom(
        minimumSize: const Size(48, 48),
        selectedBackgroundColor: context.rz.brandSoft,
        selectedForegroundColor: context.rz.brandSoftFg,
        padding: const EdgeInsets.symmetric(horizontal: 6),
      ),
      segments: <ButtonSegment<AppLanguage>>[
        for (final AppLanguage language in AppLanguage.values)
          ButtonSegment<AppLanguage>(
            value: language,
            label: Text(
              language.label,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
          ),
      ],
      selected: <AppLanguage>{controller.language},
      onSelectionChanged: (Set<AppLanguage> chosen) =>
          controller.choose(chosen.first),
    );
  }
}
