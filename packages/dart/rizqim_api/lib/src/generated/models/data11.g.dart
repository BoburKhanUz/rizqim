// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data11.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data11 _$Data11FromJson(Map<String, dynamic> json) => Data11(
  token: json['token'] as String,
  user: User.fromJson(json['user'] as Map<String, dynamic>),
  store: json['store'] == null
      ? null
      : Store.fromJson(json['store'] as Map<String, dynamic>),
  smsVerificationRequired: json['sms_verification_required'] as bool,
  isNewUser: json['is_new_user'] as bool,
  tokenExpiresAt: json['token_expires_at'] as String?,
  refreshToken: json['refresh_token'] as String?,
  refreshTokenExpiresAt: json['refresh_token_expires_at'] as String?,
  device: json['device'] == null
      ? null
      : Device5.fromJson(json['device'] as Map<String, dynamic>),
  deletion: json['deletion'] == null
      ? null
      : Deletion4.fromJson(json['deletion'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data11ToJson(Data11 instance) => <String, dynamic>{
  'token': instance.token,
  'user': instance.user,
  'store': instance.store,
  'sms_verification_required': instance.smsVerificationRequired,
  'is_new_user': instance.isNewUser,
  'token_expires_at': instance.tokenExpiresAt,
  'refresh_token': instance.refreshToken,
  'refresh_token_expires_at': instance.refreshTokenExpiresAt,
  'device': instance.device,
  'deletion': instance.deletion,
};
