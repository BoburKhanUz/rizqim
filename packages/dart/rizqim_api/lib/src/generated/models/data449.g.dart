// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data449.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data449 _$Data449FromJson(Map<String, dynamic> json) => Data449(
  user: User.fromJson(json['user'] as Map<String, dynamic>),
  store: json['store'] == null
      ? null
      : Store.fromJson(json['store'] as Map<String, dynamic>),
  smsVerificationRequired: json['sms_verification_required'] as bool,
);

Map<String, dynamic> _$Data449ToJson(Data449 instance) => <String, dynamic>{
  'user': instance.user,
  'store': instance.store,
  'sms_verification_required': instance.smsVerificationRequired,
};
