/// The customer channel beside a till, for the days with a kazan: its number is a guess, so the till sells on past it,
/// while the Mini App never sells more than it (docs/MENU.md section 4). The seed's Telegram customer asks any store.
library;

import 'package:dio/dio.dart';
import 'package:test/test.dart';

import 'pilot.dart';
import 'stack.dart';

class MiniApp {
  MiniApp(StackConfig config, this.seed)
    : _panel = Panel(
        config.apiUrl,
        StackConfig.fromEnvironment().seed.customerToken,
      );

  final Seed seed;
  final Panel _panel;

  void close() => _panel.close();

  /// Whether the customers see [dish] sold out (what the Mini App reads; the staff's answer names the branch).
  Future<bool> soldOut(String dish) async {
    final Map<String, Object?> data = await _panel.object(
      'GET',
      '/v1/catalog/availability',
      query: <String, Object?>{'store_id': seed.storeId},
    );
    final Map<String, Object?> branch = asList(
      data['branches'],
    ).singleWhere((Map<String, Object?> b) => b['branch_id'] == seed.branchId);
    return (asMap(branch['sold_out'])['variants']! as List<Object?>).contains(
      seed.product(dish).variantId,
    );
  }

  /// A pickup order of [quantity] of the variant [uuid] is refused whole, with [message] in the line's text. The seed's
  /// customer also orders in other days' files and has 10 orders a minute: a 429 waits for the time it names.
  Future<void> refused(
    String uuid,
    int quantity, {
    required String message,
  }) async {
    final Response<Object?> r = await _panel.send(
      'POST',
      '/v1/orders',
      body: <String, Object?>{
        'store_id': seed.storeId,
        'branch_id': seed.branchId,
        'type': 'pickup',
        'payment_method': 'cash',
        'items': <Map<String, Object?>>[
          <String, Object?>{'variant_id': uuid, 'quantity': '$quantity'},
        ],
      },
    );
    if (r.statusCode == 429) {
      final String? wait = r.headers.value('retry-after');
      await Future<void>.delayed(Duration(seconds: int.parse(wait!) + 1));
      return refused(uuid, quantity, message: message);
    }
    expect(r.statusCode, 422, reason: '${r.data}');
    expect('${asMap(asMap(r.data)['errors'])['items']}', contains(message));
  }
}

/// `last_yields` of `GET /owner/batches`: what the last ended kazan of [productId] was written as and what came out of it
/// (the number the next one's window starts with).
({num written, num gave}) lastYield(
  Map<String, Object?> batches,
  int productId,
) {
  final Map<String, Object?> row = asList(batches['last_yields'])
      .singleWhere((Map<String, Object?> y) => y['product_id'] == productId);
  return (
    written: row['quantity_produced']! as num,
    gave: row['actual']! as num,
  );
}
