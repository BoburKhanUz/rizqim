// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'phone_change_prove_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PhoneChangeProveRequest _$PhoneChangeProveRequestFromJson(
  Map<String, dynamic> json,
) => PhoneChangeProveRequest(
  changeToken: json['change_token'] as String,
  code: json['code'] as String?,
);

Map<String, dynamic> _$PhoneChangeProveRequestToJson(
  PhoneChangeProveRequest instance,
) => <String, dynamic>{
  'change_token': instance.changeToken,
  'code': instance.code,
};
