// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data406.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data406 _$Data406FromJson(Map<String, dynamic> json) => Data406(
  user: User.fromJson(json['user'] as Map<String, dynamic>),
  store: json['store'] == null
      ? null
      : Store.fromJson(json['store'] as Map<String, dynamic>),
  smsVerificationRequired: json['sms_verification_required'] as bool,
);

Map<String, dynamic> _$Data406ToJson(Data406 instance) => <String, dynamic>{
  'user': instance.user,
  'store': instance.store,
  'sms_verification_required': instance.smsVerificationRequired,
};
