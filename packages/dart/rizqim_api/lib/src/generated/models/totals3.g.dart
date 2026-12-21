// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'totals3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Totals3 _$Totals3FromJson(Map<String, dynamic> json) => Totals3(
  operations: (json['operations'] as num).toInt(),
  applied: (json['applied'] as num).toInt(),
  conflict: (json['conflict'] as num).toInt(),
  rejected: (json['rejected'] as num).toInt(),
  duplicate: (json['duplicate'] as num).toInt(),
  skipped: (json['skipped'] as num).toInt(),
  pending: (json['pending'] as num).toInt(),
  renumbered: (json['renumbered'] as num).toInt(),
);

Map<String, dynamic> _$Totals3ToJson(Totals3 instance) => <String, dynamic>{
  'operations': instance.operations,
  'applied': instance.applied,
  'conflict': instance.conflict,
  'rejected': instance.rejected,
  'duplicate': instance.duplicate,
  'skipped': instance.skipped,
  'pending': instance.pending,
  'renumbered': instance.renumbered,
};
