// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'opening_check13.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OpeningCheck13 _$OpeningCheck13FromJson(Map<String, dynamic> json) =>
    OpeningCheck13(
      previousClose: json['previous_close'] as String,
      difference: json['difference'] as String,
      reason: json['reason'] as String?,
      note: json['note'] as String?,
    );

Map<String, dynamic> _$OpeningCheck13ToJson(OpeningCheck13 instance) =>
    <String, dynamic>{
      'previous_close': instance.previousClose,
      'difference': instance.difference,
      'reason': instance.reason,
      'note': instance.note,
    };
