// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'phone_change_finish_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PhoneChangeFinishRequest _$PhoneChangeFinishRequestFromJson(
  Map<String, dynamic> json,
) => PhoneChangeFinishRequest(
  changeToken: json['change_token'] as String,
  code: json['code'] as String,
);

Map<String, dynamic> _$PhoneChangeFinishRequestToJson(
  PhoneChangeFinishRequest instance,
) => <String, dynamic>{
  'change_token': instance.changeToken,
  'code': instance.code,
};
