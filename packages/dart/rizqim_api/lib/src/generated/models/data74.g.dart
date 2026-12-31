// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data74.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data74 _$Data74FromJson(Map<String, dynamic> json) => Data74(
  state: json['state'] as String,
  executeAfter: json['execute_after'] as String?,
  heldReason: json['held_reason'] as String?,
);

Map<String, dynamic> _$Data74ToJson(Data74 instance) => <String, dynamic>{
  'state': instance.state,
  'execute_after': instance.executeAfter,
  'held_reason': instance.heldReason,
};
