// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'opening_check15.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OpeningCheck15 _$OpeningCheck15FromJson(Map<String, dynamic> json) =>
    OpeningCheck15(
      previousClose: json['previous_close'] as String,
      difference: json['difference'] as String,
      reason: json['reason'] as String?,
      note: json['note'] as String?,
    );

Map<String, dynamic> _$OpeningCheck15ToJson(OpeningCheck15 instance) =>
    <String, dynamic>{
      'previous_close': instance.previousClose,
      'difference': instance.difference,
      'reason': instance.reason,
      'note': instance.note,
    };
