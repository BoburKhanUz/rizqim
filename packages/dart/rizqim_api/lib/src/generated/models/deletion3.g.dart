// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'deletion3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Deletion3 _$Deletion3FromJson(Map<String, dynamic> json) => Deletion3(
  state: json['state'] as String,
  executeAfter: json['execute_after'] as String?,
  heldReason: json['held_reason'] as String?,
);

Map<String, dynamic> _$Deletion3ToJson(Deletion3 instance) => <String, dynamic>{
  'state': instance.state,
  'execute_after': instance.executeAfter,
  'held_reason': instance.heldReason,
};
