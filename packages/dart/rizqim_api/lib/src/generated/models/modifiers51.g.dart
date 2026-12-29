// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'modifiers51.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Modifiers51 _$Modifiers51FromJson(Map<String, dynamic> json) => Modifiers51(
  name: json['name'] as String,
  quantity: (json['quantity'] as num).toInt(),
  groupName: json['group_name'] as String?,
  priceDelta: json['price_delta'] as String?,
);

Map<String, dynamic> _$Modifiers51ToJson(Modifiers51 instance) =>
    <String, dynamic>{
      'name': instance.name,
      'group_name': instance.groupName,
      'quantity': instance.quantity,
      'price_delta': instance.priceDelta,
    };
