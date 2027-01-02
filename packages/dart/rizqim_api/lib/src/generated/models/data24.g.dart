// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data24.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data24 _$Data24FromJson(Map<String, dynamic> json) => Data24(
  state: json['state'] as String,
  claimToken: json['claim_token'] as String?,
  openedMonth: json['opened_month'] as String?,
  expiresIn: (json['expires_in'] as num?)?.toInt(),
);

Map<String, dynamic> _$Data24ToJson(Data24 instance) => <String, dynamic>{
  'state': instance.state,
  'claim_token': instance.claimToken,
  'opened_month': instance.openedMonth,
  'expires_in': instance.expiresIn,
};
