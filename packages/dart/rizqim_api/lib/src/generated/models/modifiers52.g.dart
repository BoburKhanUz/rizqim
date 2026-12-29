// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'modifiers52.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Modifiers52 _$Modifiers52FromJson(Map<String, dynamic> json) => Modifiers52(
  id: (json['id'] as num).toInt(),
  uuid: json['uuid'] as String,
  groupId: (json['group_id'] as num?)?.toInt(),
  groupName: json['group_name'] as String?,
  name: json['name'] as String,
  priceDelta: json['price_delta'] as String,
  quantity: (json['quantity'] as num).toInt(),
  total: json['total'] as String,
);

Map<String, dynamic> _$Modifiers52ToJson(Modifiers52 instance) =>
    <String, dynamic>{
      'id': instance.id,
      'uuid': instance.uuid,
      'group_id': instance.groupId,
      'group_name': instance.groupName,
      'name': instance.name,
      'price_delta': instance.priceDelta,
      'quantity': instance.quantity,
      'total': instance.total,
    };
