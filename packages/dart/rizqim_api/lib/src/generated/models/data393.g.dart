// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data393.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data393 _$Data393FromJson(Map<String, dynamic> json) => Data393(
  user: User.fromJson(json['user'] as Map<String, dynamic>),
  store: json['store'] == null
      ? null
      : Store.fromJson(json['store'] as Map<String, dynamic>),
  smsVerificationRequired: json['sms_verification_required'] as bool,
);

Map<String, dynamic> _$Data393ToJson(Data393 instance) => <String, dynamic>{
  'user': instance.user,
  'store': instance.store,
  'sms_verification_required': instance.smsVerificationRequired,
};
