// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data100.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data100 _$Data100FromJson(Map<String, dynamic> json) => Data100(
  changeToken: json['change_token'] as String,
  method: json['method'] as String,
  expiresIn: (json['expires_in'] as num).toInt(),
  matchCode: json['match_code'] as String?,
);

Map<String, dynamic> _$Data100ToJson(Data100 instance) => <String, dynamic>{
  'change_token': instance.changeToken,
  'method': instance.method,
  'match_code': instance.matchCode,
  'expires_in': instance.expiresIn,
};
