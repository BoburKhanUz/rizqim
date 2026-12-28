// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data61.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data61 _$Data61FromJson(Map<String, dynamic> json) => Data61(
  state: json['state'] as String,
  executeAfter: json['execute_after'] as String?,
  heldReason: json['held_reason'] as String?,
  keshbekAtStake: json['keshbek_at_stake'] as String?,
);

Map<String, dynamic> _$Data61ToJson(Data61 instance) => <String, dynamic>{
  'state': instance.state,
  'execute_after': instance.executeAfter,
  'held_reason': instance.heldReason,
  'keshbek_at_stake': instance.keshbekAtStake,
};
