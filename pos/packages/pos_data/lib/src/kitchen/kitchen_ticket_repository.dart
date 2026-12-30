import 'package:rizqim_api/rizqim_api.dart' show AuthScope;

import '../http/pos_exceptions.dart';
import '../http/pos_http.dart';
import '../json.dart';
import '../offline/pos_offline.dart';
import 'kitchen_ticket_models.dart';

/// L sharh 2 #1: hech bir kassa o'zi chiqarmagan oshxona markalari (docs/POS_SPEC.md 2.8). Terminalning o'z tokeni
/// bilan: ekrani qulflangan kassa ham chiqaradi. Eski serverda bu yo'l yo'q (404): ro'yxat bo'sh.
class KitchenTicketRepository {
  KitchenTicketRepository(this._http, {this.offline});

  final PosHttp _http;
  final PosOffline? offline;

  static const String _path = '/v1/pos/kitchen-tickets';

  /// `GET /pos/kitchen-tickets`; internetsiz rejimda so'ralmaydi — `null` (ro'yxat noma'lum).
  Future<KitchenTicketInbox?> pending() async {
    if (offline?.active ?? false) return null;
    try {
      return await _http.get(
        _path,
        (Object? data) => KitchenTicketInbox.fromJson(dataObject(data)),
        scope: AuthScope.terminal,
      );
    } on PosNotFound {
      return const KitchenTicketInbox();
    }
  }

  /// `GET /pos/kitchen-tickets/silent` (xodim sessiyasi bilan): filial markalarini 2 daqiqadan beri hech bir kassa
  /// chiqarmayapti ("Oshxona cheki chiqmayapti: kassani tekshiring"). Javob bo'lmasa, internetsiz va eski serverda — `false`.
  Future<bool> silent() async {
    if (offline?.active ?? false) return false;
    try {
      return await _http.get(
        '$_path/silent',
        (Object? data) => dataObject(data).map['silent'] == true,
        reportFailure: false,
      );
    } on PosException {
      return false;
    }
  }

  /// `POST .../claim`: chiqarishdan oldin olinadi; hozirgi tarkibi bilan qaytadi. `null` — chiqarilmaydi (boshqa kassa
  /// oldi, buyurtma bekor bo'ldi, taomlar qolmadi). [takeOver] — kassir "Chiqarish"ni bosdi: olib, bir daqiqadan beri
  /// chiqdi demagan boshqa kassadan ham olinadi. Aloqa xatosi — [PosException].
  Future<KitchenTicketRequest?> claim(
    String requestId, {
    bool takeOver = false,
  }) async {
    try {
      final PosResponse r = await _post(
        requestId,
        'claim',
        takeOver ? const <String, Object?>{'take_over': true} : null,
      );
      final PosJson j = dataObject(r.data);
      return j.map['claimed'] == true && j.has('ticket')
          ? KitchenTicketRequest.tryParse(j.obj('ticket'))
          : null;
    } on PosNotFound {
      return null;
    }
  }

  /// `POST .../printed`: marka qog'ozda. Takrorlasa bo'ladi.
  Future<void> printed(String requestId) => _quiet(requestId, 'printed');

  /// `POST .../dismiss`: chiqarilmaydi, kassir oshxonaga o'zi aytdi.
  Future<void> dismiss(String requestId) => _quiet(requestId, 'dismiss');

  Future<void> _quiet(String requestId, String action) async {
    try {
      await _post(requestId, action);
    } on PosNotFound {
      // Eskirib o'chirilgan: ish tugagan
    }
  }

  Future<PosResponse> _post(
    String requestId,
    String action, [
    Map<String, Object?>? body,
  ]) => _http.raw(
    'POST',
    '$_path/$requestId/$action',
    body: body,
    scope: AuthScope.terminal,
    idempotent: false,
  );
}
