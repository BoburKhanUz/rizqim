// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'skipped2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Skipped2 _$Skipped2FromJson(Map<String, dynamic> json) => Skipped2(
  line: (json['line'] as num).toInt(),
  opId: json['op_id'] as String?,
  seq: (json['seq'] as num?)?.toInt(),
  device: json['device'] as String?,
  reason: json['reason'] as String,
  message: json['message'] as String,
);

Map<String, dynamic> _$Skipped2ToJson(Skipped2 instance) => <String, dynamic>{
  'line': instance.line,
  'op_id': instance.opId,
  'seq': instance.seq,
  'device': instance.device,
  'reason': instance.reason,
  'message': instance.message,
};
