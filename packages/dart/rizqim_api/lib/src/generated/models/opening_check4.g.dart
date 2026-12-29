// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'opening_check4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OpeningCheck4 _$OpeningCheck4FromJson(Map<String, dynamic> json) =>
    OpeningCheck4(
      previousClose: json['previous_close'] as String,
      difference: json['difference'] as String,
      reason: json['reason'] as String?,
      note: json['note'] as String?,
    );

Map<String, dynamic> _$OpeningCheck4ToJson(OpeningCheck4 instance) =>
    <String, dynamic>{
      'previous_close': instance.previousClose,
      'difference': instance.difference,
      'reason': instance.reason,
      'note': instance.note,
    };
