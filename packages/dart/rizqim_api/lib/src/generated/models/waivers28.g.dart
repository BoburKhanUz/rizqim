// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'waivers28.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Waivers28 _$Waivers28FromJson(Map<String, dynamic> json) => Waivers28(
  charge: json['charge'] as String,
  reason: json['reason'] as String,
  waivedBy: (json['waived_by'] as num?)?.toInt(),
  approvedBy: (json['approved_by'] as num?)?.toInt(),
  waivedAt: json['waived_at'] as String?,
);

Map<String, dynamic> _$Waivers28ToJson(Waivers28 instance) => <String, dynamic>{
  'charge': instance.charge,
  'reason': instance.reason,
  'waived_by': instance.waivedBy,
  'approved_by': instance.approvedBy,
  'waived_at': instance.waivedAt,
};
