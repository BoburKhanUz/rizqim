// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data69.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data69 _$Data69FromJson(Map<String, dynamic> json) => Data69(
  changeToken: json['change_token'] as String,
  method: json['method'] as String,
  expiresIn: (json['expires_in'] as num).toInt(),
  matchCode: json['match_code'] as String?,
);

Map<String, dynamic> _$Data69ToJson(Data69 instance) => <String, dynamic>{
  'change_token': instance.changeToken,
  'method': instance.method,
  'match_code': instance.matchCode,
  'expires_in': instance.expiresIn,
};
