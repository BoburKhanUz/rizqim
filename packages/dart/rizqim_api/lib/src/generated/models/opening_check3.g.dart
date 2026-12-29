// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'opening_check3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OpeningCheck3 _$OpeningCheck3FromJson(Map<String, dynamic> json) =>
    OpeningCheck3(
      previousClose: json['previous_close'] as String,
      difference: json['difference'] as String,
      reason: json['reason'] as String?,
      note: json['note'] as String?,
    );

Map<String, dynamic> _$OpeningCheck3ToJson(OpeningCheck3 instance) =>
    <String, dynamic>{
      'previous_close': instance.previousClose,
      'difference': instance.difference,
      'reason': instance.reason,
      'note': instance.note,
    };
