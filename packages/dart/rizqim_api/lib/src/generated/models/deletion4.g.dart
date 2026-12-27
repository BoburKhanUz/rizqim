// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'deletion4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Deletion4 _$Deletion4FromJson(Map<String, dynamic> json) => Deletion4(
  state: json['state'] as String,
  executeAfter: json['execute_after'] as String?,
  heldReason: json['held_reason'] as String?,
);

Map<String, dynamic> _$Deletion4ToJson(Deletion4 instance) => <String, dynamic>{
  'state': instance.state,
  'execute_after': instance.executeAfter,
  'held_reason': instance.heldReason,
};
