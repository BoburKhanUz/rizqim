// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'opening_check6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OpeningCheck6 _$OpeningCheck6FromJson(Map<String, dynamic> json) =>
    OpeningCheck6(
      previousClose: json['previous_close'] as String,
      difference: json['difference'] as String,
      reason: json['reason'] as String?,
      note: json['note'] as String?,
    );

Map<String, dynamic> _$OpeningCheck6ToJson(OpeningCheck6 instance) =>
    <String, dynamic>{
      'previous_close': instance.previousClose,
      'difference': instance.difference,
      'reason': instance.reason,
      'note': instance.note,
    };
