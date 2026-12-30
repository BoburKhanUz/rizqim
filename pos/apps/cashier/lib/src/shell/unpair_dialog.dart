import 'package:flutter/material.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../features/settings/zaxira_card.dart';
import 'pos_scope.dart';

/// "Kassani uzish" (faqat menejer va ega: [PosSession.canUnpair]): tasdiqlangach terminal serverda o'zini bekor
/// qiladi (`DELETE /terminal`: tokenlari va xodim sessiyalari to'xtaydi) va qurilmadan unutiladi. Server javob bermasa (tarmoq yo'q), qurilma baribir uziladi va
/// serverdagi yozuvni panelda o'chirish kerakligi aytiladi.
///
/// Internetsiz rejim navbatida serverga yetmagan amal bo'lsa uzilmaydi: uzilganda navbat va nusxalar o'chiriladi
/// (`PosOffline.forget`), ular bilan sotuvlar ham yo'qolardi.
Future<void> confirmUnpair(BuildContext context, PosSession session) async {
  // The messenger outlives this screen: after unpairing the app shows the pairing screen
  final ScaffoldMessengerState? messenger = ScaffoldMessenger.maybeOf(context);
  // M5 S4: operations that are not on the server: the cashier is offered a file first (never blocks: a failure only
  // shows a message and the disconnect goes on as before)
  final SyncExporter? exporter = PosScope.maybeOf(context)?.services.exporter;
  if (exporter != null && exporter.offerBeforeDisconnect != null) {
    await _offerExport(context, exporter);
    if (!context.mounted) return;
  }
  final int unsent =
      PosScope.maybeOf(context)?.data.offline?.store.pendingCount ?? 0;
  if (unsent > 0) {
    await showDialog<void>(
      context: context,
      builder: (BuildContext context) => AlertDialog(
        title: const Text('Kassani uzib bo\'lmaydi'),
        content: Text(
          "$unsent ta yozuv hali serverga yetmagan (internetsiz qilingan sotuvlar). Uzilsa ular yo'qoladi. "
          "Internetni tiklang, hammasi yuborilishini kuting, keyin uzing.",
        ),
        actions: <Widget>[
          RzButton(
            label: 'Tushunarli',
            onPressed: () => Navigator.pop(context),
          ),
        ],
      ),
    );
    return;
  }
  final bool? confirmed = await showDialog<bool>(
    context: context,
    builder: (BuildContext context) => AlertDialog(
      title: const Text('Kassani uzish'),
      content: const Text(
        "Bu kassa restorandan uziladi va serverda ham o'chiriladi. Qayta ulash uchun yangi kod kerak bo'ladi.",
      ),
      actions: <Widget>[
        RzButton(
          label: 'Bekor qilish',
          variant: RzButtonVariant.ghost,
          onPressed: () => Navigator.pop(context, false),
        ),
        RzButton(
          label: 'Uzish',
          variant: RzButtonVariant.danger,
          onPressed: () => Navigator.pop(context, true),
        ),
      ],
    ),
  );
  if (confirmed != true) return;
  final bool revoked = await session.unpair();
  if (!revoked) {
    messenger?.showSnackBar(
      const SnackBar(
        content: Text(
          "Server bilan aloqa bo'lmadi: qurilma bu yerda uzildi. Uni hamkor panelida Sozlamalar → Qurilmalar "
          "ro'yxatidan ham o'chiring.",
        ),
        duration: Duration(seconds: 10),
      ),
    );
  }
}

/// "Yuborilmagan yozuvlarni faylga saqlaysizmi?" before the disconnect: the answer is shown as it is, whatever it is.
Future<void> _offerExport(BuildContext context, SyncExporter exporter) async {
  final bool? save = await showDialog<bool>(
    context: context,
    builder: (BuildContext context) => AlertDialog(
      title: const Text('Yuborilmagan yozuvlarni faylga saqlaysizmi?'),
      content: const Text(
        "Serverga yetmagan sotuvlar bor. Kassa uzilsa ular shu qurilmadan o'chadi. Avval ularni faylga saqlab qo'ying.",
      ),
      actions: <Widget>[
        RzButton(
          label: "Saqlamasdan davom etish",
          variant: RzButtonVariant.ghost,
          onPressed: () => Navigator.pop(context, false),
        ),
        RzButton(
          key: const ValueKey<String>('unpair-export'),
          label: 'Faylga saqlash',
          onPressed: () => Navigator.pop(context, true),
        ),
      ],
    ),
  );
  if (save != true || !context.mounted) return;
  final ExportOutcome out = await runExport(exporter);
  if (!context.mounted) return;
  await showDialog<void>(
    context: context,
    builder: (BuildContext context) => AlertDialog(
      title: Text(out.ok ? 'Saqlandi' : 'Saqlanmadi'),
      content: Text(out.text),
      actions: <Widget>[
        RzButton(label: 'Davom etish', onPressed: () => Navigator.pop(context)),
      ],
    ),
  );
}
