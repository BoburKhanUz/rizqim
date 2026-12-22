// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'modifiers45.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Modifiers45 _$Modifiers45FromJson(Map<String, dynamic> json) => Modifiers45(
  name: json['name'] as String,
  quantity: (json['quantity'] as num).toInt(),
  groupName: json['group_name'] as String?,
  priceDelta: json['price_delta'] as String?,
);

Map<String, dynamic> _$Modifiers45ToJson(Modifiers45 instance) =>
    <String, dynamic>{
      'name': instance.name,
      'group_name': instance.groupName,
      'quantity': instance.quantity,
      'price_delta': instance.priceDelta,
    };
