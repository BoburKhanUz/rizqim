// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'opening_check2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OpeningCheck2 _$OpeningCheck2FromJson(Map<String, dynamic> json) =>
    OpeningCheck2(
      previousClose: json['previous_close'] as String,
      difference: json['difference'] as String,
      reason: json['reason'] as String?,
      note: json['note'] as String?,
    );

Map<String, dynamic> _$OpeningCheck2ToJson(OpeningCheck2 instance) =>
    <String, dynamic>{
      'previous_close': instance.previousClose,
      'difference': instance.difference,
      'reason': instance.reason,
      'note': instance.note,
    };
