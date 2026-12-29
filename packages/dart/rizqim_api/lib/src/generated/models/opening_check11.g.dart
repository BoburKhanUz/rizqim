// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'opening_check11.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OpeningCheck11 _$OpeningCheck11FromJson(Map<String, dynamic> json) =>
    OpeningCheck11(
      previousClose: json['previous_close'] as String,
      difference: json['difference'] as String,
      reason: json['reason'] as String?,
      note: json['note'] as String?,
    );

Map<String, dynamic> _$OpeningCheck11ToJson(OpeningCheck11 instance) =>
    <String, dynamic>{
      'previous_close': instance.previousClose,
      'difference': instance.difference,
      'reason': instance.reason,
      'note': instance.note,
    };
