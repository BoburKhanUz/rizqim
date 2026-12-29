// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'modifiers50.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Modifiers50 _$Modifiers50FromJson(Map<String, dynamic> json) => Modifiers50(
  name: json['name'] as String,
  quantity: (json['quantity'] as num).toInt(),
  groupName: json['group_name'] as String?,
  priceDelta: json['price_delta'] as String?,
);

Map<String, dynamic> _$Modifiers50ToJson(Modifiers50 instance) =>
    <String, dynamic>{
      'name': instance.name,
      'group_name': instance.groupName,
      'quantity': instance.quantity,
      'price_delta': instance.priceDelta,
    };
