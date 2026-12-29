// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'post_v1_pos_orders_uuid_items_item_move_response.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PostV1PosOrdersUuidItemsItemMoveResponse
_$PostV1PosOrdersUuidItemsItemMoveResponseFromJson(Map<String, dynamic> json) =>
    PostV1PosOrdersUuidItemsItemMoveResponse(
      success: json['success'] as bool,
      message: json['message'] as String,
      data: Data459.fromJson(json['data'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$PostV1PosOrdersUuidItemsItemMoveResponseToJson(
  PostV1PosOrdersUuidItemsItemMoveResponse instance,
) => <String, dynamic>{
  'success': instance.success,
  'message': instance.message,
  'data': instance.data,
};
