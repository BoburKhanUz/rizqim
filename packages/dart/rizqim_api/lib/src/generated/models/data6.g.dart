// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data6 _$Data6FromJson(Map<String, dynamic> json) => Data6(
  state: json['state'] as String,
  claimToken: json['claim_token'] as String?,
  openedMonth: json['opened_month'] as String?,
  expiresIn: (json['expires_in'] as num?)?.toInt(),
);

Map<String, dynamic> _$Data6ToJson(Data6 instance) => <String, dynamic>{
  'state': instance.state,
  'claim_token': instance.claimToken,
  'opened_month': instance.openedMonth,
  'expires_in': instance.expiresIn,
};
