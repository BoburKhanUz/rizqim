// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data42.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data42 _$Data42FromJson(Map<String, dynamic> json) => Data42(
  handoverUuid: json['handover_uuid'] as String,
  balance: json['balance'] as String,
  held: json['held'] as String,
);

Map<String, dynamic> _$Data42ToJson(Data42 instance) => <String, dynamic>{
  'handover_uuid': instance.handoverUuid,
  'balance': instance.balance,
  'held': instance.held,
};
