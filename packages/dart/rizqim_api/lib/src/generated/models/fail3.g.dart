// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'fail3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Fail3 _$Fail3FromJson(Map<String, dynamic> json) => Fail3(
  reason: FailReason.fromJson(json['reason'] as String),
  note: json['note'] as String?,
  failedAt: json['failed_at'] as String,
  canReturnAt: json['can_return_at'] as String,
);

Map<String, dynamic> _$Fail3ToJson(Fail3 instance) => <String, dynamic>{
  'reason': instance.reason,
  'note': instance.note,
  'failed_at': instance.failedAt,
  'can_return_at': instance.canReturnAt,
};
