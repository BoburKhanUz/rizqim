// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'opening_check7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OpeningCheck7 _$OpeningCheck7FromJson(Map<String, dynamic> json) =>
    OpeningCheck7(
      previousClose: json['previous_close'] as String,
      difference: json['difference'] as String,
      reason: json['reason'] as String?,
      note: json['note'] as String?,
    );

Map<String, dynamic> _$OpeningCheck7ToJson(OpeningCheck7 instance) =>
    <String, dynamic>{
      'previous_close': instance.previousClose,
      'difference': instance.difference,
      'reason': instance.reason,
      'note': instance.note,
    };
