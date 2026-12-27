// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data467.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data467 _$Data467FromJson(Map<String, dynamic> json) => Data467(
  user: User.fromJson(json['user'] as Map<String, dynamic>),
  store: json['store'] == null
      ? null
      : Store.fromJson(json['store'] as Map<String, dynamic>),
  smsVerificationRequired: json['sms_verification_required'] as bool,
  deletion: json['deletion'] == null
      ? null
      : Deletion6.fromJson(json['deletion'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data467ToJson(Data467 instance) => <String, dynamic>{
  'user': instance.user,
  'store': instance.store,
  'sms_verification_required': instance.smsVerificationRequired,
  'deletion': instance.deletion,
};
