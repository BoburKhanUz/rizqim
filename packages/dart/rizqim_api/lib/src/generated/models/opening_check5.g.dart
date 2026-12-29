// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'opening_check5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OpeningCheck5 _$OpeningCheck5FromJson(Map<String, dynamic> json) =>
    OpeningCheck5(
      previousClose: json['previous_close'] as String,
      difference: json['difference'] as String,
      reason: json['reason'] as String?,
      note: json['note'] as String?,
    );

Map<String, dynamic> _$OpeningCheck5ToJson(OpeningCheck5 instance) =>
    <String, dynamic>{
      'previous_close': instance.previousClose,
      'difference': instance.difference,
      'reason': instance.reason,
      'note': instance.note,
    };
