// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'modifiers15.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Modifiers15 _$Modifiers15FromJson(Map<String, dynamic> json) => Modifiers15(
  name: json['name'] as String,
  quantity: (json['quantity'] as num).toInt(),
  groupName: json['group_name'] as String?,
  priceDelta: json['price_delta'] as String?,
);

Map<String, dynamic> _$Modifiers15ToJson(Modifiers15 instance) =>
    <String, dynamic>{
      'name': instance.name,
      'group_name': instance.groupName,
      'quantity': instance.quantity,
      'price_delta': instance.priceDelta,
    };
