// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'modifiers42.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Modifiers42 _$Modifiers42FromJson(Map<String, dynamic> json) => Modifiers42(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  groupName: json['group_name'] as String?,
  quantity: (json['quantity'] as num).toInt(),
  priceDelta: json['price_delta'] as String,
);

Map<String, dynamic> _$Modifiers42ToJson(Modifiers42 instance) =>
    <String, dynamic>{
      'id': instance.id,
      'name': instance.name,
      'group_name': instance.groupName,
      'quantity': instance.quantity,
      'price_delta': instance.priceDelta,
    };
