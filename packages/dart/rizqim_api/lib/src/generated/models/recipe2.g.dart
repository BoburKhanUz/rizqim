// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'recipe2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Recipe2 _$Recipe2FromJson(Map<String, dynamic> json) => Recipe2(
  id: (json['id'] as num).toInt(),
  uuid: json['uuid'] as String,
  versionNo: (json['version_no'] as num).toInt(),
  validFrom: json['valid_from'] as String,
  validTo: json['valid_to'] as String?,
  yieldQuantity: json['yield_quantity'] as String,
  yieldUnit: json['yield_unit'] as String,
  source: json['source'] as String,
  note: json['note'] as String?,
  unitCost: json['unit_cost'] as String?,
  status: json['status'] as String,
  missing: (json['missing'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines3.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Recipe2ToJson(Recipe2 instance) => <String, dynamic>{
  'id': instance.id,
  'uuid': instance.uuid,
  'version_no': instance.versionNo,
  'valid_from': instance.validFrom,
  'valid_to': instance.validTo,
  'yield_quantity': instance.yieldQuantity,
  'yield_unit': instance.yieldUnit,
  'source': instance.source,
  'note': instance.note,
  'unit_cost': instance.unitCost,
  'status': instance.status,
  'missing': instance.missing,
  'lines': instance.lines,
};
