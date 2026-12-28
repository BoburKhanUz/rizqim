// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data70.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data70 _$Data70FromJson(Map<String, dynamic> json) => Data70(
  changeToken: json['change_token'] as String,
  method: json['method'] as String,
  expiresIn: (json['expires_in'] as num).toInt(),
  matchCode: json['match_code'] as String?,
);

Map<String, dynamic> _$Data70ToJson(Data70 instance) => <String, dynamic>{
  'change_token': instance.changeToken,
  'method': instance.method,
  'match_code': instance.matchCode,
  'expires_in': instance.expiresIn,
};
