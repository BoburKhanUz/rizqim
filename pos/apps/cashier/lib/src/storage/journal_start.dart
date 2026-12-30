import 'package:flutter/material.dart';
import 'package:pos_sync/pos_sync.dart';

/// Audit F3: how the offline journal opened at start. [store] `null` with [failed]: the journal could not be read (the
/// disk is full or broken, the folder cannot be opened). The till then starts WITHOUT the offline mode: the journal
/// file is left exactly as it is (nothing is cut, rewritten or sent), sales go on online, and a notice says so
/// ([JournalFailedBanner]). The next start reads the journal again.
class JournalStart {
  const JournalStart(this.store, {this.error});

  final SyncStore? store;
  final Object? error;

  bool get failed => store == null;
}

/// Opens the journal ([storage] builds it: the folder, the mirror copy). Never throws: a failure is [report]ed and
/// the till starts without the offline mode.
Future<JournalStart> openJournal(
  Future<SyncStorage> Function() storage, {
  void Function(Object error, StackTrace stack)? report,
}) async {
  try {
    return JournalStart(await SyncStore.open(await storage()));
  } on Object catch (e, stack) {
    try {
      report?.call(e, stack);
    } on Object {
      // Reporting never stops the start
    }
    return JournalStart(null, error: e);
  }
}

/// The notice above every screen when the journal did not open ([JournalStart.failed]).
class JournalFailedBanner extends StatelessWidget {
  const JournalFailedBanner({super.key, required this.child});

  final Widget child;

  static const String text =
      "Disk to'lgan yoki jurnal o'qilmayapti: internetsiz rejim ishlamaydi. Sotuv faqat internet bilan davom etadi. "
      "Yuborilmagan yozuvlar diskda saqlanib turibdi: diskda joy oching va kassani qayta ishga tushiring.";

  @override
  Widget build(BuildContext context) {
    final ColorScheme colors = Theme.of(context).colorScheme;
    return Column(
      children: <Widget>[
        Material(
          color: colors.errorContainer,
          child: SafeArea(
            bottom: false,
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
              child: Row(
                children: <Widget>[
                  Icon(Icons.sd_card_alert, color: colors.onErrorContainer),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Text(
                      text,
                      style: TextStyle(
                        color: colors.onErrorContainer,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
        Expanded(
          // The notice took the top inset
          child: MediaQuery.removePadding(
            context: context,
            removeTop: true,
            child: child,
          ),
        ),
      ],
    );
  }
}
