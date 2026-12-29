// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'modifiers43.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Modifiers43 _$Modifiers43FromJson(Map<String, dynamic> json) => Modifiers43(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  groupName: json['group_name'] as String?,
  quantity: (json['quantity'] as num).toInt(),
  priceDelta: json['price_delta'] as String,
);

Map<String, dynamic> _$Modifiers43ToJson(Modifiers43 instance) =>
    <String, dynamic>{
      'id': instance.id,
      'name': instance.name,
      'group_name': instance.groupName,
      'quantity': instance.quantity,
      'price_delta': instance.priceDelta,
    };
