// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'opening_check.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OpeningCheck _$OpeningCheckFromJson(Map<String, dynamic> json) => OpeningCheck(
  previousClose: json['previous_close'] as String,
  difference: json['difference'] as String,
  reason: json['reason'] as String?,
  note: json['note'] as String?,
);

Map<String, dynamic> _$OpeningCheckToJson(OpeningCheck instance) =>
    <String, dynamic>{
      'previous_close': instance.previousClose,
      'difference': instance.difference,
      'reason': instance.reason,
      'note': instance.note,
    };
