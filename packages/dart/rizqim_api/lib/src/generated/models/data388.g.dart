// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data388.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data388 _$Data388FromJson(Map<String, dynamic> json) => Data388(
  user: User.fromJson(json['user'] as Map<String, dynamic>),
  store: json['store'] == null
      ? null
      : Store.fromJson(json['store'] as Map<String, dynamic>),
  smsVerificationRequired: json['sms_verification_required'] as bool,
);

Map<String, dynamic> _$Data388ToJson(Data388 instance) => <String, dynamic>{
  'user': instance.user,
  'store': instance.store,
  'sms_verification_required': instance.smsVerificationRequired,
};
