// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'modifiers4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Modifiers4 _$Modifiers4FromJson(Map<String, dynamic> json) => Modifiers4(
  modifierId: (json['modifier_id'] as num).toInt(),
  name: json['name'] as String,
  groupId: (json['group_id'] as num).toInt(),
  groupName: json['group_name'] as String,
  priceDelta: json['price_delta'] as String,
  status: json['status'] as String,
  unitCost: json['unit_cost'] as String?,
  margin: json['margin'] as String?,
  missing: (json['missing'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
  versionNo: (json['version_no'] as num?)?.toInt(),
);

Map<String, dynamic> _$Modifiers4ToJson(Modifiers4 instance) =>
    <String, dynamic>{
      'modifier_id': instance.modifierId,
      'name': instance.name,
      'group_id': instance.groupId,
      'group_name': instance.groupName,
      'price_delta': instance.priceDelta,
      'status': instance.status,
      'unit_cost': instance.unitCost,
      'margin': instance.margin,
      'missing': instance.missing,
      'version_no': instance.versionNo,
    };
