// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'opening_check9.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OpeningCheck9 _$OpeningCheck9FromJson(Map<String, dynamic> json) =>
    OpeningCheck9(
      previousClose: json['previous_close'] as String,
      difference: json['difference'] as String,
      reason: json['reason'] as String?,
      note: json['note'] as String?,
    );

Map<String, dynamic> _$OpeningCheck9ToJson(OpeningCheck9 instance) =>
    <String, dynamic>{
      'previous_close': instance.previousClose,
      'difference': instance.difference,
      'reason': instance.reason,
      'note': instance.note,
    };
