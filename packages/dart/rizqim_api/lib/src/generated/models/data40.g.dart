// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data40.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data40 _$Data40FromJson(Map<String, dynamic> json) => Data40(
  handoverUuid: json['handover_uuid'] as String,
  balance: json['balance'] as String,
  held: json['held'] as String,
);

Map<String, dynamic> _$Data40ToJson(Data40 instance) => <String, dynamic>{
  'handover_uuid': instance.handoverUuid,
  'balance': instance.balance,
  'held': instance.held,
};
