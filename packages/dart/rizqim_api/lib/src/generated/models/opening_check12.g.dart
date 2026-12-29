// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'opening_check12.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OpeningCheck12 _$OpeningCheck12FromJson(Map<String, dynamic> json) =>
    OpeningCheck12(
      previousClose: json['previous_close'] as String,
      difference: json['difference'] as String,
      reason: json['reason'] as String?,
      note: json['note'] as String?,
    );

Map<String, dynamic> _$OpeningCheck12ToJson(OpeningCheck12 instance) =>
    <String, dynamic>{
      'previous_close': instance.previousClose,
      'difference': instance.difference,
      'reason': instance.reason,
      'note': instance.note,
    };
