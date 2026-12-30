import 'package:flutter/material.dart';
import 'package:pos_data/pos_data.dart';

import '../features/billing/billing_page.dart';
import '../features/billing/cashier_ui.dart' show hideChangeMessage;
import '../features/order/order_page.dart';
import 'cashier_shortcuts.dart';
import 'pos_scope.dart';

/// Bo'limlar ustidan ochiladigan sahifalar (buyurtma muharriri, schyot va to'lov).
///
/// Ochilgan sahifa ham [PosScope] ichida bo'ladi (yangi route Navigator'da qobiqdan tashqarida turadi, shuning uchun
/// joriy scope qayta beriladi). Xodim chiqqanda (qulf, harakatsizlik) hamma ochilgan sahifa yopiladi.
///
/// **Kelishuv:** `OrderPage` (P3-21, `features/order/order_page.dart`) — `OrderPage({orderUuid, tableId})`;
/// `BillingPage` (P3-22, `features/billing/billing_page.dart`) — `BillingPage({required orderUuid})`.
abstract final class CashierRoutes {
  /// Mavjud buyurtma ([orderUuid]) yoki joyda yangisi ([tableId]; ikkalasi `null` — stolsiz / olib ketish).
  /// [banquetEvent] — tadbir kuni buyurtmasi: "Schyot" o'rniga "Yakuniy hisob" (faqat yakuniy hisob orqali to'lanadi).
  static Future<T?> openOrder<T>(
    BuildContext context, {
    String? orderUuid,
    int? tableId,
    String? placeTitle,
    PosBanquetEvent? banquetEvent,
  }) => push<T>(
    context,
    OrderPage(
      orderUuid: orderUuid,
      tableId: tableId,
      placeTitle: placeTitle,
      banquetEvent: banquetEvent,
    ),
  );

  /// Buyurtmaning schyoti va to'lovi.
  static Future<T?> openBilling<T>(
    BuildContext context, {
    required String orderUuid,
  }) => push<T>(context, BillingPage(orderUuid: orderUuid));

  /// Istalgan sahifani joriy [PosScope] bilan ochadi.
  static Future<T?> push<T>(BuildContext context, Widget page) {
    final PosScope scope = PosScope.of(context);
    hideChangeMessage();
    return Navigator.of(context).push<T>(
      MaterialPageRoute<T>(
        builder: (BuildContext _) => PosScope(
          services: scope.services,
          realtime: scope.realtime,
          navigate: scope.navigate,
          child: CashierShortcuts(child: page),
        ),
      ),
    );
  }
}
