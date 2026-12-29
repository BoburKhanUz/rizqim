// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'queue35.dart';
import 'printed_tickets.dart';
import 'operations.dart';

part 'v1_pos_sync_request_body.g.dart';

@JsonSerializable()
class V1PosSyncRequestBody {
  const V1PosSyncRequestBody({
    required this.operations,
    this.sentAt,
    this.clockOffsetSeconds,
    this.queue,
    this.printedTickets,
  });

  factory V1PosSyncRequestBody.fromJson(Map<String, Object?> json) =>
      _$V1PosSyncRequestBodyFromJson(json);

  @JsonKey(name: 'sent_at')
  final DateTime? sentAt;

  /// Audit F9: what the till added to the tablet's own clock to get `sent_at` (seconds; `sent_at` minus the tablet's clock). A till that goes by the server's time it learned sends it, so the tablet's real clock skew is still known.
  @JsonKey(name: 'clock_offset_seconds')
  final int? clockOffsetSeconds;
  final Queue35? queue;

  /// The hub's word about operations of the batch (LR review C2): it printed their kitchen tickets itself after it had queued them, so no till is asked for them. An entry that says nothing readable is passed over.
  @JsonKey(name: 'printed_tickets')
  final List<PrintedTickets>? printedTickets;
  final List<Operations> operations;

  Map<String, Object?> toJson() => _$V1PosSyncRequestBodyToJson(this);
}
