// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data513.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data513 _$Data513FromJson(Map<String, dynamic> json) => Data513(
  user: User.fromJson(json['user'] as Map<String, dynamic>),
  store: json['store'] == null
      ? null
      : Store.fromJson(json['store'] as Map<String, dynamic>),
  smsVerificationRequired: json['sms_verification_required'] as bool,
  deletion: json['deletion'] == null
      ? null
      : Deletion6.fromJson(json['deletion'] as Map<String, dynamic>),
  accountDeletion: json['account_deletion'] as bool?,
);

Map<String, dynamic> _$Data513ToJson(Data513 instance) => <String, dynamic>{
  'user': instance.user,
  'store': instance.store,
  'sms_verification_required': instance.smsVerificationRequired,
  'deletion': instance.deletion,
  'account_deletion': instance.accountDeletion,
};
