// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'modifiers48.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Modifiers48 _$Modifiers48FromJson(Map<String, dynamic> json) => Modifiers48(
  name: json['name'] as String,
  quantity: (json['quantity'] as num).toInt(),
  groupName: json['group_name'] as String?,
  priceDelta: json['price_delta'] as String?,
);

Map<String, dynamic> _$Modifiers48ToJson(Modifiers48 instance) =>
    <String, dynamic>{
      'name': instance.name,
      'group_name': instance.groupName,
      'quantity': instance.quantity,
      'price_delta': instance.priceDelta,
    };
