// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'modifiers49.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Modifiers49 _$Modifiers49FromJson(Map<String, dynamic> json) => Modifiers49(
  name: json['name'] as String,
  quantity: (json['quantity'] as num).toInt(),
  groupName: json['group_name'] as String?,
  priceDelta: json['price_delta'] as String?,
);

Map<String, dynamic> _$Modifiers49ToJson(Modifiers49 instance) =>
    <String, dynamic>{
      'name': instance.name,
      'group_name': instance.groupName,
      'quantity': instance.quantity,
      'price_delta': instance.priceDelta,
    };
