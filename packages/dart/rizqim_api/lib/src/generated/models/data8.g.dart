// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data8 _$Data8FromJson(Map<String, dynamic> json) => Data8(
  token: json['token'] as String,
  tokenExpiresAt: json['token_expires_at'] as String,
  refreshToken: json['refresh_token'] as String,
  refreshTokenExpiresAt: json['refresh_token_expires_at'] as String,
  user: User.fromJson(json['user'] as Map<String, dynamic>),
  store: json['store'],
  smsVerificationRequired: json['sms_verification_required'] as bool,
  isNewUser: json['is_new_user'] as bool,
  device: Device2.fromJson(json['device'] as Map<String, dynamic>),
  deletion: json['deletion'] == null
      ? null
      : Deletion2.fromJson(json['deletion'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data8ToJson(Data8 instance) => <String, dynamic>{
  'token': instance.token,
  'token_expires_at': instance.tokenExpiresAt,
  'refresh_token': instance.refreshToken,
  'refresh_token_expires_at': instance.refreshTokenExpiresAt,
  'user': instance.user,
  'store': instance.store,
  'sms_verification_required': instance.smsVerificationRequired,
  'is_new_user': instance.isNewUser,
  'device': instance.device,
  'deletion': instance.deletion,
};
