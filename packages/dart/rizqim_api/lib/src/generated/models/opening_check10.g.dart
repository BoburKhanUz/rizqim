// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'opening_check10.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OpeningCheck10 _$OpeningCheck10FromJson(Map<String, dynamic> json) =>
    OpeningCheck10(
      previousClose: json['previous_close'] as String,
      difference: json['difference'] as String,
      reason: json['reason'] as String?,
      note: json['note'] as String?,
    );

Map<String, dynamic> _$OpeningCheck10ToJson(OpeningCheck10 instance) =>
    <String, dynamic>{
      'previous_close': instance.previousClose,
      'difference': instance.difference,
      'reason': instance.reason,
      'note': instance.note,
    };
