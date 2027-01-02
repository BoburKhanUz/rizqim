// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data92.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data92 _$Data92FromJson(Map<String, dynamic> json) => Data92(
  state: json['state'] as String,
  executeAfter: json['execute_after'] as String?,
  heldReason: json['held_reason'] as String?,
);

Map<String, dynamic> _$Data92ToJson(Data92 instance) => <String, dynamic>{
  'state': instance.state,
  'execute_after': instance.executeAfter,
  'held_reason': instance.heldReason,
};
