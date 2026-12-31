// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_auth_phone_send_code_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1AuthPhoneSendCodeRequestBody _$V1AuthPhoneSendCodeRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1AuthPhoneSendCodeRequestBody(
  phone: json['phone'] as String,
  client: json['client'] == null
      ? null
      : Client.fromJson(json['client'] as String),
  channel: json['channel'] == null
      ? null
      : Channel2.fromJson(json['channel'] as String),
);

Map<String, dynamic> _$V1AuthPhoneSendCodeRequestBodyToJson(
  V1AuthPhoneSendCodeRequestBody instance,
) => <String, dynamic>{
  'phone': instance.phone,
  'client': instance.client,
  'channel': instance.channel,
};
