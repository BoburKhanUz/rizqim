// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'modifiers5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Modifiers5 _$Modifiers5FromJson(Map<String, dynamic> json) => Modifiers5(
  modifierId: (json['modifier_id'] as num).toInt(),
  name: json['name'] as String,
  groupId: (json['group_id'] as num).toInt(),
  groupName: json['group_name'] as String,
  priceDelta: json['price_delta'] as String,
  versionNo: (json['version_no'] as num?)?.toInt(),
  statusNow: json['status_now'] as String,
  statusIf: json['status_if'] as String,
  unitCostNow: json['unit_cost_now'] as String?,
  unitCostIf: json['unit_cost_if'] as String?,
  delta: json['delta'] as String?,
  affected: json['affected'] as bool,
);

Map<String, dynamic> _$Modifiers5ToJson(Modifiers5 instance) =>
    <String, dynamic>{
      'modifier_id': instance.modifierId,
      'name': instance.name,
      'group_id': instance.groupId,
      'group_name': instance.groupName,
      'price_delta': instance.priceDelta,
      'version_no': instance.versionNo,
      'status_now': instance.statusNow,
      'status_if': instance.statusIf,
      'unit_cost_now': instance.unitCostNow,
      'unit_cost_if': instance.unitCostIf,
      'delta': instance.delta,
      'affected': instance.affected,
    };
