// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_pos_orders_uuid_items_item_move_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1PosOrdersUuidItemsItemMoveRequestBody
_$V1PosOrdersUuidItemsItemMoveRequestBodyFromJson(Map<String, dynamic> json) =>
    V1PosOrdersUuidItemsItemMoveRequestBody(
      version: (json['version'] as num).toInt(),
      quantity: json['quantity'] as num?,
      toOrderUuid: json['to_order_uuid'] as String?,
      toTableId: (json['to_table_id'] as num?)?.toInt(),
      guestsCount: (json['guests_count'] as num?)?.toInt(),
      approvalToken: json['approval_token'] as String?,
      askLost: json['ask_lost'] as bool?,
    );

Map<String, dynamic> _$V1PosOrdersUuidItemsItemMoveRequestBodyToJson(
  V1PosOrdersUuidItemsItemMoveRequestBody instance,
) => <String, dynamic>{
  'version': instance.version,
  'quantity': instance.quantity,
  'to_order_uuid': instance.toOrderUuid,
  'to_table_id': instance.toTableId,
  'guests_count': instance.guestsCount,
  'approval_token': instance.approvalToken,
  'ask_lost': instance.askLost,
};
