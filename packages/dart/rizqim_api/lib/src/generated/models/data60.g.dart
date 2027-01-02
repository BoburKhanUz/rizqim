// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data60.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data60 _$Data60FromJson(Map<String, dynamic> json) => Data60(
  handoverUuid: json['handover_uuid'] as String,
  balance: json['balance'] as String,
  held: json['held'] as String,
);

Map<String, dynamic> _$Data60ToJson(Data60 instance) => <String, dynamic>{
  'handover_uuid': instance.handoverUuid,
  'balance': instance.balance,
  'held': instance.held,
};
