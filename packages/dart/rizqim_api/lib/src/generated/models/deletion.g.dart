// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'deletion.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Deletion _$DeletionFromJson(Map<String, dynamic> json) => Deletion(
  state: json['state'] as String,
  executeAfter: json['execute_after'] as String?,
  heldReason: json['held_reason'] as String?,
);

Map<String, dynamic> _$DeletionToJson(Deletion instance) => <String, dynamic>{
  'state': instance.state,
  'execute_after': instance.executeAfter,
  'held_reason': instance.heldReason,
};
