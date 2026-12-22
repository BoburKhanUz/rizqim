// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'skipped.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Skipped _$SkippedFromJson(Map<String, dynamic> json) => Skipped(
  target: json['target'] as String,
  id: (json['id'] as num).toInt(),
  reason: json['reason'] as String,
  message: json['message'] as String,
);

Map<String, dynamic> _$SkippedToJson(Skipped instance) => <String, dynamic>{
  'target': instance.target,
  'id': instance.id,
  'reason': instance.reason,
  'message': instance.message,
};
