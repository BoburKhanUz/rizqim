// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data72.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data72 _$Data72FromJson(Map<String, dynamic> json) => Data72(
  state: json['state'] as String,
  executeAfter: json['execute_after'] as String?,
  heldReason: json['held_reason'] as String?,
  keshbekAtStake: json['keshbek_at_stake'] as String?,
);

Map<String, dynamic> _$Data72ToJson(Data72 instance) => <String, dynamic>{
  'state': instance.state,
  'execute_after': instance.executeAfter,
  'held_reason': instance.heldReason,
  'keshbek_at_stake': instance.keshbekAtStake,
};
