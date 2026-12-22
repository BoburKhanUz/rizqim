// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'versions4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Versions4 _$Versions4FromJson(Map<String, dynamic> json) => Versions4(
  versionNo: (json['version_no'] as num).toInt(),
  validFrom: json['valid_from'] as String?,
  validTo: json['valid_to'] as String?,
  source: json['source'] as String,
  note: json['note'] as String?,
  author: json['author'] as String?,
  unitCostThen: json['unit_cost_then'] as String?,
  statusThen: json['status_then'] as String,
);

Map<String, dynamic> _$Versions4ToJson(Versions4 instance) => <String, dynamic>{
  'version_no': instance.versionNo,
  'valid_from': instance.validFrom,
  'valid_to': instance.validTo,
  'source': instance.source,
  'note': instance.note,
  'author': instance.author,
  'unit_cost_then': instance.unitCostThen,
  'status_then': instance.statusThen,
};
