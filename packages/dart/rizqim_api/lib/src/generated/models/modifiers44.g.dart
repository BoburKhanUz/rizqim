// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'modifiers44.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Modifiers44 _$Modifiers44FromJson(Map<String, dynamic> json) => Modifiers44(
  name: json['name'] as String,
  quantity: (json['quantity'] as num).toInt(),
  groupName: json['group_name'] as String?,
  priceDelta: json['price_delta'] as String?,
);

Map<String, dynamic> _$Modifiers44ToJson(Modifiers44 instance) =>
    <String, dynamic>{
      'name': instance.name,
      'group_name': instance.groupName,
      'quantity': instance.quantity,
      'price_delta': instance.priceDelta,
    };
