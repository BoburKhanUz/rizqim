// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data81.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data81 _$Data81FromJson(Map<String, dynamic> json) => Data81(
  changeToken: json['change_token'] as String,
  method: json['method'] as String,
  expiresIn: (json['expires_in'] as num).toInt(),
  matchCode: json['match_code'] as String?,
);

Map<String, dynamic> _$Data81ToJson(Data81 instance) => <String, dynamic>{
  'change_token': instance.changeToken,
  'method': instance.method,
  'match_code': instance.matchCode,
  'expires_in': instance.expiresIn,
};
