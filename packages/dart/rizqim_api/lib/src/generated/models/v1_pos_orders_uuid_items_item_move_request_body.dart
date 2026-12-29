// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_pos_orders_uuid_items_item_move_request_body.g.dart';

@JsonSerializable()
class V1PosOrdersUuidItemsItemMoveRequestBody {
  const V1PosOrdersUuidItemsItemMoveRequestBody({
    required this.version,
    this.quantity,
    this.toOrderUuid,
    this.toTableId,
    this.guestsCount,
    this.approvalToken,
    this.askLost,
  });

  factory V1PosOrdersUuidItemsItemMoveRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1PosOrdersUuidItemsItemMoveRequestBodyFromJson(json);

  final int version;
  final num? quantity;
  @JsonKey(name: 'to_order_uuid')
  final String? toOrderUuid;
  @JsonKey(name: 'to_table_id')
  final int? toTableId;
  @JsonKey(name: 'guests_count')
  final int? guestsCount;
  @JsonKey(name: 'approval_token')
  final String? approvalToken;
  @JsonKey(name: 'ask_lost')
  final bool? askLost;

  Map<String, Object?> toJson() =>
      _$V1PosOrdersUuidItemsItemMoveRequestBodyToJson(this);
}
