// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'opening_check14.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OpeningCheck14 _$OpeningCheck14FromJson(Map<String, dynamic> json) =>
    OpeningCheck14(
      previousClose: json['previous_close'] as String,
      difference: json['difference'] as String,
      reason: json['reason'] as String?,
      note: json['note'] as String?,
    );

Map<String, dynamic> _$OpeningCheck14ToJson(OpeningCheck14 instance) =>
    <String, dynamic>{
      'previous_close': instance.previousClose,
      'difference': instance.difference,
      'reason': instance.reason,
      'note': instance.note,
    };
