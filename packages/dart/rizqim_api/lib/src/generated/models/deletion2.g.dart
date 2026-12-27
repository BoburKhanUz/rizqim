// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'deletion2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Deletion2 _$Deletion2FromJson(Map<String, dynamic> json) => Deletion2(
  state: json['state'] as String,
  executeAfter: json['execute_after'] as String?,
  heldReason: json['held_reason'] as String?,
);

Map<String, dynamic> _$Deletion2ToJson(Deletion2 instance) => <String, dynamic>{
  'state': instance.state,
  'execute_after': instance.executeAfter,
  'held_reason': instance.heldReason,
};
