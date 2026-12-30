// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items50.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items50 _$Items50FromJson(Map<String, dynamic> json) => Items50(
  orderItemId: (json['order_item_id'] as num).toInt(),
  quantity: json['quantity'] as num,
);

Map<String, dynamic> _$Items50ToJson(Items50 instance) => <String, dynamic>{
  'order_item_id': instance.orderItemId,
  'quantity': instance.quantity,
};
