// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'modifiers47.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Modifiers47 _$Modifiers47FromJson(Map<String, dynamic> json) => Modifiers47(
  name: json['name'] as String,
  quantity: (json['quantity'] as num).toInt(),
  groupName: json['group_name'] as String?,
  priceDelta: json['price_delta'] as String?,
);

Map<String, dynamic> _$Modifiers47ToJson(Modifiers47 instance) =>
    <String, dynamic>{
      'name': instance.name,
      'group_name': instance.groupName,
      'quantity': instance.quantity,
      'price_delta': instance.priceDelta,
    };
