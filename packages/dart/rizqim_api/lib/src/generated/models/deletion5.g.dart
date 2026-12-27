// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'deletion5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Deletion5 _$Deletion5FromJson(Map<String, dynamic> json) => Deletion5(
  state: json['state'] as String,
  executeAfter: json['execute_after'] as String?,
  heldReason: json['held_reason'] as String?,
);

Map<String, dynamic> _$Deletion5ToJson(Deletion5 instance) => <String, dynamic>{
  'state': instance.state,
  'execute_after': instance.executeAfter,
  'held_reason': instance.heldReason,
};
