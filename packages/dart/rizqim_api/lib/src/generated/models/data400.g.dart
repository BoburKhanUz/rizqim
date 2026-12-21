// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data400.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data400 _$Data400FromJson(Map<String, dynamic> json) => Data400(
  user: User.fromJson(json['user'] as Map<String, dynamic>),
  store: json['store'] == null
      ? null
      : Store.fromJson(json['store'] as Map<String, dynamic>),
  smsVerificationRequired: json['sms_verification_required'] as bool,
);

Map<String, dynamic> _$Data400ToJson(Data400 instance) => <String, dynamic>{
  'user': instance.user,
  'store': instance.store,
  'sms_verification_required': instance.smsVerificationRequired,
};
