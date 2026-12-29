// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'modifiers46.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Modifiers46 _$Modifiers46FromJson(Map<String, dynamic> json) => Modifiers46(
  name: json['name'] as String,
  quantity: (json['quantity'] as num).toInt(),
  groupName: json['group_name'] as String?,
  priceDelta: json['price_delta'] as String?,
);

Map<String, dynamic> _$Modifiers46ToJson(Modifiers46 instance) =>
    <String, dynamic>{
      'name': instance.name,
      'group_name': instance.groupName,
      'quantity': instance.quantity,
      'price_delta': instance.priceDelta,
    };
