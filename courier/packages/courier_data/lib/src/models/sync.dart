import 'delivery.dart';
import 'enums.dart';
import 'json.dart';

/// Where the phone was: always both coordinates (the server refuses one without the other).
class CourierPoint {
  const CourierPoint(this.lat, this.lng, {this.acc});

  final double lat;
  final double lng;

  /// Accuracy, metres.
  final double? acc;

  Json toJson() => <String, Object?>{'lat': lat, 'lng': lng, 'acc': ?acc};
}

/// One op of `POST /courier/sync` as it goes on the wire (fixture `courier.sync`, request body).
class SyncOpWire {
  const SyncOpWire({
    required this.opId,
    required this.seq,
    required this.type,
    required this.deliveryUuid,
    required this.occurredAt,
    required this.offline,
    required this.payload,
  });

  final String opId;
  final int seq;

  /// The op's code as the journal holds it.
  final String type;
  final String deliveryUuid;
  final DateTime occurredAt;
  final bool offline;
  final Json payload;

  Json toJson() => <String, Object?>{
    'op_id': opId,
    'seq': seq,
    'type': type,
    'delivery_uuid': deliveryUuid,
    'occurred_at': isoUtc(occurredAt),
    'offline': offline,
    'payload': payload,
  };
}

/// One entry of `results[]`.
class SyncResult {
  const SyncResult({
    required this.opId,
    required this.status,
    required this.statusCode,
    required this.reason,
    required this.reasonCode,
    required this.data,
    required this.delivery,
  });

  factory SyncResult.fromJson(Json j) => SyncResult(
    opId: stringOf(j['op_id']) ?? '',
    status: SyncStatus.parse(j['status']),
    statusCode: stringOf(j['status']) ?? '',
    reason: j['reason'] == null ? null : SyncRejectReason.parse(j['reason']),
    reasonCode: stringOf(j['reason']),
    data: jsonOf(j['data']),
    delivery: switch (jsonOf(j['delivery'])) {
      final Json d => Delivery.fromJson(d),
      null => null,
    },
  );

  final String opId;
  final SyncStatus status;
  final String statusCode;
  final SyncRejectReason? reason;
  final String? reasonCode;

  /// `wait_s`, `attempts_left`, `due`.
  final Json? data;

  /// The delivery as it is now; `null` when it is no longer this courier's to read and with `retry`.
  final Delivery? delivery;
}

/// `POST /courier/sync` answer (200).
class SyncResponse {
  const SyncResponse({
    required this.results,
    required this.rev,
    required this.serverTime,
  });

  factory SyncResponse.fromJson(Json j) => SyncResponse(
    results: <SyncResult>[
      for (final Json r in jsonListOf(j['results'])) SyncResult.fromJson(r),
    ],
    rev: stringOf(j['rev']),
    serverTime: timeOf(j['server_time']),
  );

  final List<SyncResult> results;
  final String? rev;
  final DateTime? serverTime;
}
